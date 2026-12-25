<?php

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Halaman kembali dari QiosPay / Midtrans / Duitku. Status lunas tetap dari server (webhook / cek status), bukan dari URL. */
new
#[Layout('components.layouts.guest')]
#[Title('Status Pembayaran')]
class extends Component
{
    /** Lewat batas ini tanpa konfirmasi, tampilkan jalur bantuan (WA + Order ID). */
    public const HELP_AFTER_MINUTES = 15;

    #[Locked]
    public string $orderId = '';

    /** Hasil tombol "Saya sudah bayar" terakhir. */
    public string $recheckMessage = '';

    public function mount(PaymentService $service): void
    {
        // Midtrans mengirim ?order_id=, Duitku ?merchantOrderId=
        $this->orderId = \App\Support\Query::text('order_id', \App\Support\Query::text('merchantOrderId'));

        // Duitku melarang cek status berulang: cukup sekali saat kembali, berikutnya menunggu callback
        $payment = Payment::where('order_id', $this->orderId)->firstOrFail();
        if ($payment->gateway === 'duitku') {
            $service->syncStatus($payment);
        }
    }

    /**
     * Pemilik menekan "Saya sudah bayar": tanya status ke gateway sekarang juga.
     * Atas permintaan pengguna (bukan otomatis) dan dibatasi sekali per menit, sesuai aturan Duitku.
     */
    public function recheck(PaymentService $service): void
    {
        $payment = Payment::where('order_id', $this->orderId)->firstOrFail();
        $key = 'payment-recheck:'.$payment->id;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $this->recheckMessage = 'Tunggu '.RateLimiter::availableIn($key).' detik sebelum mengecek lagi.';
            return;
        }
        RateLimiter::hit($key, 60);

        $payment = $service->syncStatus($payment);
        $this->recheckMessage = $payment->status === 'pending'
            ? 'Belum ada konfirmasi dari '.$payment->gatewayName().'. '.($payment->gateway === 'qiospay' ? 'Pastikan nominal yang dibayar sama persis, termasuk kode unik.' : 'Transfer bank kadang butuh beberapa menit.')
            : '';
    }

    public function with(PaymentService $service): array
    {
        // Payment ter-scope ke toko yang sedang login: order milik toko lain tidak bisa diintip
        $payment = Payment::where('order_id', $this->orderId)->firstOrFail();
        $payment = in_array($payment->gateway, ['midtrans', 'qiospay'], true) ? $service->syncStatus($payment) : $payment;

        $wa = preg_replace('/\D+/', '', (string) config('services.support.whatsapp'));
        $wa = $wa !== '' ? preg_replace('/^0/', '62', $wa) : null;
        $needsHelp = $payment->status === 'pending' && $payment->created_at->lte(now()->subMinutes(self::HELP_AFTER_MINUTES));

        return [
            'payment' => $payment,
            'helpUrl' => $needsHelp && $wa ? 'https://wa.me/'.$wa.'?text='.rawurlencode(
                'Halo Tosellba, saya sudah membayar paket tapi belum aktif. Order ID: '.$payment->order_id
                .' · Rp '.number_format($payment->amount, 0, ',', '.')) : null,
            'needsHelp' => $needsHelp,
        ];
    }
};
?>

@push('head')
    @include('partials.font')
@endpush

<div class="min-h-screen flex items-center justify-center bg-bg font-display px-5 py-10" @if($payment->status === 'pending') wire:poll.5s @endif>
    <div class="w-full max-w-md rounded-2xl bg-white border border-forest-900/5 p-6 text-center">
        @if($payment->status === 'paid')
            <div class="mx-auto w-16 h-16 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" class="w-7 h-7"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <h1 class="mt-4 text-[20px] font-bold">Pembayaran berhasil</h1>
            <p class="mt-1 text-sm text-muted">Paket aktif sampai {{ $payment->tenant->subscription_ends_at?->translatedFormat('j F Y') }}.</p>
        @elseif(in_array($payment->status, ['failed', 'cancelled'], true))
            <h1 class="text-[20px] font-bold">{{ $payment->status === 'cancelled' ? 'Order ini sudah diganti' : 'Pembayaran gagal / kedaluwarsa' }}</h1>
            <p class="mt-1 text-sm text-muted">
                @if($payment->status === 'cancelled')
                    Kalau ternyata order ini tetap terbayar, paket aktif otomatis setelah pembayarannya kami terima.
                @else
                    Tidak ada uang yang ditagih. Silakan coba lagi.
                @endif
            </p>
            <a href="{{ route('more.plan') }}" class="tap mt-5 inline-flex h-11 px-5 rounded-lg bg-forest-900 text-white font-semibold items-center">Coba lagi</a>
        @else
            <div class="mx-auto w-10 h-10 rounded-full border-4 border-forest-900/10 border-t-forest-900 animate-spin"></div>
            <h1 class="mt-4 text-[20px] font-bold">Menunggu pembayaran</h1>
            <p class="mt-1 text-sm text-muted">Paket aktif otomatis begitu pembayaran diterima. Kalau belum bayar, selesaikan di halaman pembayaran.</p>
            <div class="mt-5 flex flex-wrap justify-center gap-2">
                <button type="button" wire:click="recheck" wire:loading.attr="disabled"
                        class="tap inline-flex h-11 px-5 rounded-lg bg-forest-900 text-white font-semibold items-center">
                    <span wire:loading.remove wire:target="recheck">Saya sudah bayar, cek sekarang</span>
                    <span wire:loading wire:target="recheck">Mengecek…</span>
                </button>
                @if($payment->redirect_url)
                    <a href="{{ $payment->redirect_url }}" class="tap inline-flex h-11 px-5 rounded-lg border border-forest-900/15 font-semibold items-center">Buka halaman bayar</a>
                @endif
            </div>
            @if($recheckMessage)
                <p class="mt-3 text-[13px] text-amber-800" role="status">{{ $recheckMessage }}</p>
            @endif
            @if($needsHelp)
                <div class="mt-5 rounded-2xl bg-canvas p-4 text-left text-[13px] text-forest-900/70">
                    <div class="font-semibold text-forest-900">Sudah bayar tapi belum aktif?</div>
                    <p class="mt-1">Simpan Order ID di bawah. Kami cek manual dan mengaktifkan paket Anda. Uang yang sudah masuk tidak hilang.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if($helpUrl)
                            <a href="{{ $helpUrl }}" target="_blank" rel="noopener" class="tap inline-flex h-10 px-4 rounded-lg bg-zest text-forest-900 font-semibold items-center">Chat tim Tosellba di WhatsApp</a>
                        @endif
                        <a href="{{ route('support', ['dari' => '/billing/selesai?order='.$payment->order_id]) }}" class="tap inline-flex h-10 px-4 rounded-lg border border-forest-900/15 font-semibold items-center">Laporkan di aplikasi</a>
                    </div>
                </div>
            @endif
        @endif
        <div class="mt-5 text-xs text-muted">Order ID: <span class="font-mono select-all">{{ $payment->order_id }}</span> · Rp {{ number_format($payment->amount, 0, ',', '.') }}</div>
        @if($payment->status === 'paid')
            <a href="{{ route('dashboard') }}" class="tap mt-5 inline-flex h-11 px-5 rounded-lg bg-forest-900 text-white font-semibold items-center">Ke beranda</a>
        @endif
    </div>
</div>
