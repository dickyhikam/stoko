<?php

use App\Models\AdminActivityLog;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Support\Announcement;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Laporan masalah dari semua toko + pengumuman gangguan untuk semua toko. */
new
#[Layout('components.layouts.admin')]
#[Title('Bantuan')]
class extends Component
{
    use WithPagination;

    public string $status = 'open';     // open | answered | closed | all
    public ?int $selectedId = null;
    public string $reply = '';

    public string $announcementText = '';
    public string $announcementLevel = 'warning';
    public string $announcementFor = '3h';

    public function mount(): void
    {
        $a = Announcement::current();
        $this->announcementText = (string) ($a['text'] ?? '');
        $this->announcementLevel = (string) ($a['level'] ?? 'warning');
        // Yang sedang tampil biasanya hanya diperbaiki tulisannya: lama tampilnya jangan ikut berubah
        $this->announcementFor = $a ? Announcement::KEEP : '3h';
    }

    /** Pilihan lama tampil; "tetap" hanya ada selagi ada pengumuman yang tampil. */
    private function durations(): array
    {
        if (! $a = Announcement::current()) {
            return Announcement::DURATIONS;
        }
        $until = $a['until'] ? \Illuminate\Support\Carbon::parse($a['until'])->timezone(config('app.timezone'))->translatedFormat('j M, H:i') : 'dihapus';

        return [Announcement::KEEP => 'Tetap sampai '.$until] + Announcement::DURATIONS;
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function select(int $id): void
    {
        $this->selectedId = $id;
        $this->reply = '';
        $this->resetValidation();
    }

    private function ticket(): SupportTicket
    {
        // Panel admin tidak punya TenantContext: lintas toko
        return SupportTicket::withoutGlobalScope('tenant')->findOrFail($this->selectedId);
    }

    public function sendReply(): void
    {
        $this->validate(['reply' => ['required', 'string', 'min:2', 'max:2000']], [], ['reply' => 'Balasan']);
        $ticket = $this->ticket();
        $ticket->messages()->create(['admin_id' => auth('admin')->id(), 'body' => trim($this->reply)]);
        $ticket->forceFill(['status' => 'answered', 'last_admin_reply_at' => now()])->save();
        AdminActivityLog::record('support.reply', $ticket->subject, null, $ticket->tenant);

        $this->reply = '';
        $this->dispatch('toast', message: 'Balasan terkirim');
    }

    public function close(): void
    {
        $ticket = $this->ticket();
        $ticket->forceFill(['status' => 'closed'])->save();
        AdminActivityLog::record('support.close', $ticket->subject, null, $ticket->tenant);
        $this->dispatch('toast', message: 'Laporan ditandai selesai');
    }

    public function saveAnnouncement(): void
    {
        // Pengumumannya sudah habis waktunya sejak halaman dibuka: tidak ada lagi yang bisa dipertahankan
        if ($this->announcementFor === Announcement::KEEP && ! Announcement::current()) {
            $this->announcementFor = '3h';
        }
        $this->validate([
            'announcementText'  => ['required', 'string', 'min:5', 'max:200'],
            'announcementLevel' => ['required', 'in:'.implode(',', array_keys(Announcement::LEVELS))],
            'announcementFor'   => ['required', 'in:'.implode(',', array_keys($this->durations()))],
        ], [], ['announcementText' => 'Isi pengumuman']);

        Announcement::set($this->announcementText, $this->announcementLevel, $this->announcementFor, auth('admin')->id());
        AdminActivityLog::record('announcement.set', $this->announcementText);
        $this->announcementFor = Announcement::KEEP;
        $this->dispatch('toast', message: 'Pengumuman tampil di semua toko');
    }

    public function clearAnnouncement(): void
    {
        Announcement::clear(auth('admin')->id());
        AdminActivityLog::record('announcement.clear', $this->announcementText);
        $this->announcementText = '';
        $this->announcementFor = '3h';
        $this->dispatch('toast', message: 'Pengumuman dihapus');
    }

    public function with(): array
    {
        $q = SupportTicket::withoutGlobalScope('tenant')->with('tenant:id,name');
        if ($this->status !== 'all') {
            $q->where('status', $this->status);
        }
        if ($this->status === 'open') {
            // Paling lama menunggu di atas: dihitung dari pesan pertama yang belum dibalas, bukan pesan susulannya
            $q->addSelect(['waiting_since' => SupportMessage::selectRaw('min(created_at)')->whereNull('admin_id')
                ->whereColumn('support_ticket_id', 'support_tickets.id')
                ->where(fn ($w) => $w->whereNull('support_tickets.last_admin_reply_at')->orWhereColumn('support_messages.created_at', '>=', 'support_tickets.last_admin_reply_at')),
            ])->withCasts(['waiting_since' => 'datetime'])->orderBy('waiting_since')->orderBy('id');
        } else {
            $q->latest('updated_at')->latest('id');
        }

        return [
            'tickets'  => $q->paginate(30),
            'selected' => $this->selectedId
                ? SupportTicket::withoutGlobalScope('tenant')->with(['messages.user:id,name', 'messages.admin:id,name', 'user:id,name,email,phone', 'tenant:id,name'])->find($this->selectedId)
                : null,
            'counts'   => SupportTicket::withoutGlobalScope('tenant')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'current'  => Announcement::current(),
            'durations' => $this->durations(),
        ];
    }
};
?>

<div class="space-y-4">
    <x-admin.ui.page-header icon="message" title="Bantuan" subtitle="Laporan masalah dari toko, dan pengumuman gangguan." />

    {{-- Pengumuman gangguan --}}
    <form novalidate wire:submit="saveAnnouncement" class="rounded-2xl bg-white border border-forest-900/5 p-4 space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div class="font-semibold">Pengumuman untuk semua toko</div>
            @if($current)
                <span class="text-[12px] text-forest-900/55">Tampil{{ $current['until'] ? ' sampai '.\Illuminate\Support\Carbon::parse($current['until'])->timezone(config('app.timezone'))->translatedFormat('j M, H:i') : ' sampai dihapus' }}</span>
            @endif
        </div>
        <input aria-label="Teks pengumuman" type="text" wire:model="announcementText" maxlength="200" placeholder="Contoh: QRIS sedang gangguan dari bank, pakai tunai dulu ya."
               class="block w-full h-11 rounded-md border-forest-900/10 text-sm focus:border-forest-700 focus:ring-zest/50">
        @error('announcementText')<span data-error="announcementText" class="text-danger text-xs">{{ $message }}</span>@enderror
        <div class="grid sm:grid-cols-[1fr_1fr_auto_auto] gap-2">
            <x-ui.select wire:model="announcementLevel" :options="\App\Support\Announcement::LEVELS" ariaLabel="Jenis pengumuman" class="h-11 text-sm" />
            {{-- Daftar pilihan disimpan Alpine saat pertama digambar: ganti kuncinya supaya "Tetap sampai …" ikut berubah --}}
            <div class="min-w-0" wire:key="ann-for-{{ $current['until'] ?? ($current ? 'terus' : 'kosong') }}">
                <x-ui.select wire:model="announcementFor" :options="$durations" ariaLabel="Lama tampil" class="h-11 text-sm" />
            </div>
            <button type="submit" class="tap h-11 px-4 rounded-md bg-forest-900 text-white text-sm font-semibold">Tampilkan</button>
            @if($current)
                <button type="button" wire:click="clearAnnouncement" wire:confirm="Hapus pengumuman ini dari semua toko?" class="tap h-11 px-4 rounded-md bg-canvas text-sm font-medium">Hapus</button>
            @endif
        </div>
    </form>

    <div class="flex gap-2 overflow-x-auto pb-1">
        @foreach(['open' => 'Belum dibalas', 'answered' => 'Dibalas', 'closed' => 'Selesai', 'all' => 'Semua'] as $k => $l)
            <button type="button" wire:click="$set('status', '{{ $k }}')"
                    class="tap shrink-0 h-9 px-4 rounded-lg text-[13px] font-semibold {{ $status === $k ? 'bg-forest-900 text-white' : 'bg-white border border-forest-900/10' }}">
                {{ $l }}@if($k !== 'all') ({{ $counts[$k] ?? 0 }})@endif
            </button>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] gap-4 items-start">
        <div class="space-y-3 min-w-0">
        <ul class="rounded-2xl bg-white border border-forest-900/5 divide-y divide-forest-900/5 overflow-hidden">
            @forelse($tickets as $t)
                <li wire:key="t-{{ $t->id }}">
                    <button type="button" wire:click="select({{ $t->id }})" class="w-full text-left px-4 py-3 hover:bg-canvas {{ $selectedId === $t->id ? 'bg-zest-soft' : '' }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-[14px] truncate">{{ $t->tenant?->name }}</span>
                            <span class="shrink-0 text-[11px] text-forest-900/45">{{ $status === 'open' ? 'menunggu '.($t->waiting_since ?? $t->updated_at)->diffForHumans(syntax: true) : $t->updated_at->diffForHumans() }}</span>
                        </div>
                        <div class="text-[12px] text-forest-900/55">{{ \App\Models\SupportTicket::CATEGORIES[$t->category] ?? $t->category }}</div>
                        <div class="text-[13px] truncate">{{ $t->subject }}</div>
                    </button>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-sm text-forest-900/50">Tidak ada laporan.</li>
            @endforelse
        </ul>
        @if($tickets->hasPages())<div>{{ $tickets->links() }}</div>@endif
        </div>

        @if($selected)
            <div class="rounded-2xl bg-white border border-forest-900/5 p-4 space-y-3">
                <div>
                    <div class="font-semibold">{{ $selected->tenant?->name }} · {{ \App\Models\SupportTicket::CATEGORIES[$selected->category] ?? $selected->category }}</div>
                    <div class="text-[12px] text-forest-900/55">{{ $selected->user?->name }} · {{ $selected->user?->email }}{{ $selected->user?->phone ? ' · '.$selected->user->phone : '' }}</div>
                </div>
                <dl class="grid grid-cols-2 gap-x-3 gap-y-1 rounded-xl bg-canvas p-3 text-[12px]">
                    @foreach(['page' => 'Halaman', 'role' => 'Peran', 'plan' => 'Paket', 'business_type' => 'Jenis usaha', 'device' => 'Perangkat'] as $k => $l)
                        @if(!empty($selected->context[$k]))
                            <dt class="text-forest-900/50">{{ $l }}</dt><dd class="break-all">{{ $selected->context[$k] }}</dd>
                        @endif
                    @endforeach
                </dl>
                <div class="space-y-2">
                    @foreach($selected->messages as $m)
                        <div @class(['rounded-2xl px-3.5 py-2.5 text-[14px] whitespace-pre-line break-words', 'bg-zest-soft ml-6' => $m->fromTeam(), 'bg-canvas mr-6' => ! $m->fromTeam()])>
                            <div class="text-[11px] font-semibold text-forest-900/50 mb-0.5">{{ $m->fromTeam() ? ($m->admin?->name ?? 'Tim') : ($m->user?->name ?? 'Pengguna') }} · {{ $m->created_at->translatedFormat('j M, H:i') }}</div>
                            {{ $m->body }}
                        </div>
                    @endforeach
                </div>
                <form novalidate wire:submit="sendReply" class="space-y-2">
                    <textarea aria-label="Balasan untuk toko ini" wire:model="reply" rows="3" placeholder="Tulis balasan untuk toko ini…" class="block w-full rounded-md border-forest-900/10 text-sm focus:border-forest-700 focus:ring-zest/50"></textarea>
                    @error('reply')<span data-error="reply" class="text-danger text-xs">{{ $message }}</span>@enderror
                    <div class="flex gap-2">
                        <button type="submit" class="tap flex-1 h-11 rounded-md bg-forest-900 text-white text-sm font-semibold">Kirim balasan</button>
                        @if($selected->status !== 'closed')
                            <button type="button" wire:click="close" class="tap h-11 px-4 rounded-md bg-canvas text-sm font-medium">Tandai selesai</button>
                        @endif
                    </div>
                </form>
            </div>
        @else
            <div class="hidden lg:block rounded-2xl border border-dashed border-forest-900/15 p-8 text-center text-sm text-forest-900/50">Pilih laporan untuk membaca dan membalas.</div>
        @endif
    </div>
</div>
