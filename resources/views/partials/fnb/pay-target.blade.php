{{-- Tujuan bayar non-tunai yang ditunjukkan ke pembeli. $method: qris | transfer | kartu --}}
@php $payTenant = \App\Support\TenantContext::current(); @endphp
@if($method === 'qris')
    @if($url = \App\Support\PaymentMethods::qrisUrl($payTenant))
        <img src="{{ $url }}" alt="QRIS" class="mx-auto w-full max-w-[240px] aspect-square object-contain rounded-2xl border border-forest-900/10 bg-white">
    @else
        <div class="rounded-2xl bg-canvas px-4 py-5 text-[13px] text-forest-900/60">Belum ada gambar QRIS. Pemilik atau admin bisa mengunggahnya di <b>Lainnya › Metode Pembayaran</b>.</div>
    @endif
    <p class="mt-2 text-[12px] text-forest-900/50">Pastikan notifikasi pembayaran sudah masuk. Jangan percaya screenshot saja.</p>
@elseif($method === 'transfer')
    <ul class="space-y-2 text-left">
        @forelse(\App\Support\PaymentMethods::accounts($payTenant) as $acc)
            <li class="rounded-xl bg-canvas px-3.5 py-2.5">
                <span class="block text-[12px] font-semibold text-forest-900/50">{{ $acc['bank'] }} · {{ $acc['name'] }}</span>
                <span class="block text-[17px] font-bold tracking-wide">{{ $acc['number'] }}</span>
            </li>
        @empty
            <li class="rounded-xl bg-canvas px-3.5 py-2.5 text-[13px] text-forest-900/60">Belum ada rekening. Tambahkan di <b>Lainnya › Metode Pembayaran</b>.</li>
        @endforelse
    </ul>
    <p class="mt-2 text-[12px] text-forest-900/50">Cek mutasi rekening dulu. Jangan percaya screenshot saja.</p>
@else
    <p class="rounded-2xl bg-canvas px-4 py-4 text-[13px] text-forest-900/60">Masukkan nominal di mesin EDC, minta pembeli tap atau gesek kartu, lalu tunggu struk EDC keluar.</p>
@endif
