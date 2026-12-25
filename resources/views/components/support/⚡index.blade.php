<?php

use App\Models\SupportTicket;
use App\Support\TenantContext;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Bantuan & laporkan masalah. Semua peran, juga saat paket habis.
 * Konteks (halaman asal, peran, paket, jenis usaha, perangkat) diisi otomatis.
 */
new
#[Layout('components.layouts.app')]
#[Title('Bantuan')]
class extends Component
{
    /** Balasan per akun per jam. Laporan baru punya batasnya sendiri (5 per jam). */
    private const REPLIES_PER_HOUR = 20;

    public string $category = '';
    public string $message = '';

    /** Balasan per laporan: [ticketId => teks]. */
    public array $replies = [];

    /** Halaman tempat masalah terjadi (?dari=/kasir), dibaca sekali saat dibuka. */
    #[Locked]
    public string $from = '';

    public function mount(): void
    {
        $dari = \App\Support\Query::text('dari');
        if ($dari === '' && ($ref = request()->headers->get('referer'))) {
            $dari = (string) parse_url($ref, PHP_URL_PATH);
        }
        $this->from = str_starts_with($dari, '/') ? mb_substr($dari, 0, 200) : '';

        // Balasan tim sudah dilihat: hapus penanda di menu. Hanya laporan sendiri: penanda karyawan tetap menunggu mereka.
        // Lewat toBase() supaya updated_at tidak ikut maju: kotak masuk tim diurutkan dari updated_at,
        // dan sekadar membuka halaman ini bukan kabar baru untuk mereka.
        SupportTicket::visibleTo(auth()->user(), TenantContext::current())->where('user_id', auth()->id())
            ->whereNotNull('last_admin_reply_at')
            ->where(fn ($q) => $q->whereNull('seen_at')->orWhereColumn('seen_at', '<', 'last_admin_reply_at'))
            ->toBase()->update(['seen_at' => now()]);
    }

    public function send(): void
    {
        $this->validate([
            'category' => ['required', 'in:'.implode(',', array_keys(SupportTicket::CATEGORIES))],
            'message'  => ['required', 'string', 'min:10', 'max:2000'],
        ], ['message.min' => 'Ceritakan sedikit lebih lengkap (minimal 10 huruf).'], ['category' => 'Jenis masalah', 'message' => 'Cerita masalah']);

        $key = 'support:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['message' => 'Sudah 5 laporan dalam satu jam. Tim kami sedang membaca laporan Anda.']);
        }
        RateLimiter::hit($key, 3600);

        $tenant = TenantContext::current();
        SupportTicket::open($tenant, auth()->user(), $this->category, trim($this->message), [
            'page'          => $this->from ?: null,
            'role'          => TenantContext::role(),
            'plan'          => $tenant->subscription_plan,
            'business_type' => $tenant->business_type,
            'device'        => mb_substr((string) request()->userAgent(), 0, 200),
        ]);

        $this->reset('category', 'message');
        $this->dispatch('toast', message: 'Laporan terkirim. Kami kabari di halaman ini.');
    }

    public function replyTo(int $ticketId, ?string $body = null): void
    {
        $body = trim($body ?? ($this->replies[$ticketId] ?? ''));
        if (mb_strlen($body) < 2 || mb_strlen($body) > 2000) {
            $this->addError('replies.'.$ticketId, 'Tulis balasan (maksimal 2.000 huruf).');
            return;
        }
        $ticket = SupportTicket::visibleTo(auth()->user(), TenantContext::current())->findOrFail($ticketId);
        if ($ticket->status === 'closed') {
            $this->addError('replies.'.$ticketId, 'Laporan ini sudah selesai. Kalau masalahnya muncul lagi, kirim laporan baru di atas.');
            return;
        }
        $key = 'support-reply:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::REPLIES_PER_HOUR)) {
            $this->addError('replies.'.$ticketId, 'Sudah '.self::REPLIES_PER_HOUR.' balasan dalam satu jam. Tim kami sedang membacanya, coba lagi nanti.');
            return;
        }
        RateLimiter::hit($key, 3600);

        $ticket->messages()->create(['user_id' => auth()->id(), 'body' => $body]);
        $ticket->update(['status' => 'open', 'seen_at' => now()]);   // dibuka lagi supaya tim membaca

        unset($this->replies[$ticketId]);
    }

    public function with(): array
    {
        return [
            'tickets' => SupportTicket::visibleTo(auth()->user(), TenantContext::current())
                ->with(['messages.user:id,name', 'user:id,name'])->latest('updated_at')->limit(30)->get(),
            'promise' => config('services.support.response_promise'),
        ];
    }
};
?>

<div class="space-y-4">
    <div>
        <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Bantuan</h1>
        <p class="text-[13px] text-forest-900/55">Ceritakan masalahnya di sini. Tim Tosellba yang membalas, bukan sales.</p>
    </div>

    <form novalidate wire:submit="send" class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-4 sm:p-5 space-y-3">
        <div class="font-semibold">Laporkan masalah</div>
        <label class="block">
            <span class="text-[13px] font-semibold text-forest-900/80">Jenis masalah<x-ui.req /></span>
            <div class="mt-1.5"><x-ui.select wire:model="category" placeholder="Pilih jenis masalah" :options="\App\Models\SupportTicket::CATEGORIES" /></div>
            @error('category') <span data-error="category" class="text-rose-600 text-[13px] mt-1 block">{{ $message }}</span> @enderror
        </label>
        <label class="block">
            <span class="text-[13px] font-semibold text-forest-900/80">Apa yang terjadi?<x-ui.req /></span>
            <textarea wire:model="message" rows="4" maxlength="2000" placeholder="Contoh: Struk tidak keluar di printer bluetooth sejak pagi, padahal kemarin lancar."
                      class="mt-1.5 block w-full rounded-xl border-forest-900/10 bg-white text-[15px] focus:border-forest-900 focus:ring-4 focus:ring-zest/50"></textarea>
            @error('message') <span data-error="message" class="text-rose-600 text-[13px] mt-1 block">{{ $message }}</span> @enderror
        </label>
        <p class="text-[12px] text-forest-900/45">Halaman, peran, paket, dan jenis HP ikut terkirim otomatis supaya kami tidak perlu bertanya ulang.</p>
        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" wire:loading.attr="disabled" class="tap h-11 px-5 rounded-lg bg-forest-900 text-white font-semibold">Kirim laporan</button>
            @if($promise)<span class="text-[13px] text-forest-900/60">{{ $promise }}</span>@endif
        </div>
    </form>

    <div>
        <h2 class="font-semibold mb-2">Laporan {{ in_array(\App\Support\TenantContext::role(), ['owner', 'admin'], true) ? 'usaha ini' : 'saya' }}</h2>
        <div class="space-y-3">
            @forelse($tickets as $t)
                <div wire:key="ticket-{{ $t->id }}" class="rounded-2xl bg-white border border-forest-900/5 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-semibold text-[14px]">{{ \App\Models\SupportTicket::CATEGORIES[$t->category] ?? $t->category }}</div>
                            <div class="text-[12px] text-forest-900/45">{{ $t->user?->name }} · {{ $t->created_at->translatedFormat('j M Y, H:i') }}</div>
                        </div>
                        <span @class([
                            'shrink-0 h-7 px-3 rounded-full text-[12px] font-bold inline-flex items-center',
                            'bg-amber-100 text-amber-800' => $t->status === 'open',
                            'bg-zest text-forest-900' => $t->status === 'answered',
                            'bg-canvas text-forest-900/55' => $t->status === 'closed',
                        ])>{{ \App\Models\SupportTicket::STATUSES[$t->status] ?? $t->status }}</span>
                    </div>

                    <div class="mt-3 space-y-2">
                        @foreach($t->messages as $m)
                            <div @class(['rounded-2xl px-3.5 py-2.5 text-[14px] whitespace-pre-line break-words', 'bg-zest-soft ml-6' => $m->fromTeam(), 'bg-canvas mr-6' => ! $m->fromTeam()])>
                                <div class="text-[11px] font-semibold text-forest-900/50 mb-0.5">{{ $m->fromTeam() ? 'Tim Tosellba' : ($m->user?->name ?? 'Anda') }} · {{ $m->created_at->translatedFormat('j M, H:i') }}</div>
                                {{ $m->body }}
                            </div>
                        @endforeach
                    </div>

                    @if($t->status !== 'closed')
                        <div class="mt-3 flex gap-2">
                            <input aria-label="Balasan" type="text" wire:model="replies.{{ $t->id }}" wire:keydown.enter.prevent="replyTo({{ $t->id }})" placeholder="Tulis balasan…"
                                   class="flex-1 min-w-0 h-11 rounded-lg border-forest-900/10 px-4 text-[14px] focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                            <button type="button" wire:click="replyTo({{ $t->id }})" class="tap h-11 px-4 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Balas</button>
                        </div>
                    @endif
                    {{-- Di luar @if: penolakan balasan ke laporan Selesai juga harus terlihat --}}
                    @error('replies.'.$t->id) <span data-error="{{ 'replies.'.$t->id }}" class="text-rose-600 text-[13px] mt-1 block">{{ $message }}</span> @enderror
                </div>
            @empty
                <div class="rounded-2xl bg-white border border-dashed border-forest-900/15 p-6 text-center text-[14px] text-forest-900/50">Belum ada laporan.</div>
            @endforelse
        </div>
    </div>
</div>
