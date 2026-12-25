<?php

use App\Models\AdminActivityLog;
use App\Models\Tenant;
use App\Models\Testimonial;
use App\Support\ReviewPrompt;
use App\Support\Site;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.admin')]
#[Title('Testimoni')]
class extends Component
{
    use WithPagination;

    public string $filter = 'review'; // review | approved | waiting | read | rejected

    // Form tulis/ubah
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $business = '';
    public string $quote = '';
    public int $rating = 5;
    public string $using_since = '';

    // Pengingat penilaian di aplikasi (lihat ReviewPrompt)
    public array $prompt = [];

    // Undangan
    public bool $showInvite = false;
    public ?int $inviteTenantId = null;
    public string $tenantSearch = '';
    public ?string $inviteUrl = null;

    public function mount(): void
    {
        $this->prompt = ReviewPrompt::settings();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function savePrompt(): void
    {
        $data = $this->validate([
            'prompt.enabled'          => ['boolean'],
            'prompt.first_after_days' => ['required', 'integer', 'min:0', 'max:365'],
            'prompt.repeat_days'      => ['required', 'integer', 'min:1', 'max:90'],
        ], [], ['prompt.first_after_days' => 'Muncul pertama', 'prompt.repeat_days' => 'Muncul lagi'])['prompt'];

        Site::put('review_prompt', [
            'enabled'          => (bool) $data['enabled'],
            'first_after_days' => (int) $data['first_after_days'],
            'repeat_days'      => (int) $data['repeat_days'],
        ], 'review_prompt.update');
        $this->dispatch('toast', message: 'Pengingat penilaian disimpan');
    }

    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $t = $id ? Testimonial::findOrFail($id) : null;
        $this->editingId = $t?->id;
        $this->name = (string) $t?->name;
        $this->business = (string) $t?->business;
        $this->quote = (string) $t?->quote;
        $this->rating = $t?->rating ?? 5;
        $this->using_since = (string) $t?->using_since;
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'        => ['required', 'string', 'max:80'],
            'business'    => ['required', 'string', 'max:120'],
            'quote'       => ['required', 'string', 'min:20', 'max:500'],
            'rating'      => ['required', 'integer', 'between:1,5'],
            'using_since' => ['nullable', 'string', 'max:40'],
        ], [], ['name' => 'Nama', 'business' => 'Usaha & kota', 'quote' => 'Isi testimoni']);

        if ($this->editingId) {
            $t = Testimonial::findOrFail($this->editingId);
            $t->update($data);
            AdminActivityLog::record('testimonial.update', $t->name);
        } else {
            // Ditulis admin: langsung disetujui (pastikan sudah ada izin dari pelanggan)
            $t = Testimonial::create($data + ['status' => Testimonial::APPROVED, 'is_active' => true]);
            AdminActivityLog::record('testimonial.create', $t->name);
        }

        $this->showForm = false;
        $this->dispatch('toast', message: 'Testimoni disimpan');
    }

    /** Selalu mulai kosong: pilihan toko dari undangan sebelumnya tidak boleh terbawa ke undangan berikutnya. */
    public function openInvite(): void
    {
        $this->reset(['inviteTenantId', 'tenantSearch', 'inviteUrl']);
        $this->showInvite = true;
    }

    public function createInvite(): void
    {
        $tenant = $this->inviteTenantId ? Tenant::find($this->inviteTenantId) : null;
        $t = Testimonial::invite($tenant);
        $this->inviteUrl = Site::url('testimonial.submit', $t->invite_token);
        AdminActivityLog::record('testimonial.invite', $tenant?->name ?? 'Tanpa toko');
    }

    public function approve(int $id): void
    {
        $t = Testimonial::findOrFail($id);
        abort_if(! $t->quote, 422);
        // Pemilik tidak mengizinkan tampil: hanya jadi masukan untuk tim
        abort_unless($t->publishable, 422, 'Pemilik tidak mengizinkan penilaian ini ditampilkan.');
        $t->update(['status' => Testimonial::APPROVED, 'is_active' => true]);
        AdminActivityLog::record('testimonial.approve', $t->name);
        $this->dispatch('toast', message: 'Testimoni tampil di landing');
    }

    public function reject(int $id): void
    {
        $t = Testimonial::findOrFail($id);
        $t->update(['status' => Testimonial::REJECTED, 'is_active' => false]);
        AdminActivityLog::record('testimonial.reject', $t->name);
    }

    /** Masukan yang tidak boleh tampil: dibaca, bukan ditolak. */
    public function markRead(int $id): void
    {
        $t = Testimonial::where('publishable', false)->findOrFail($id);
        $t->update(['status' => Testimonial::READ, 'is_active' => false]);
        AdminActivityLog::record('testimonial.read', $t->name);
        $this->dispatch('toast', message: 'Masukan ditandai sudah dibaca');
    }

    public function toggle(int $id): void
    {
        $t = Testimonial::findOrFail($id);
        $t->update(['is_active' => ! $t->is_active]);
        AdminActivityLog::record($t->is_active ? 'testimonial.show' : 'testimonial.hide', $t->name);
    }

    public function delete(int $id): void
    {
        $t = Testimonial::findOrFail($id);
        AdminActivityLog::record('testimonial.delete', $t->name ?? 'Undangan', $t->only(['name', 'business', 'quote']));
        $t->delete();
        $this->showForm = false;
    }

    protected function tab(string $tab): Builder
    {
        $q = Testimonial::query();

        // Dulu "Tandai sudah dibaca" menyimpan status rejected. Tolak sendiri hanya untuk testimoni yang boleh tampil,
        // jadi yang tidak boleh tampil dan berstatus rejected pasti masukan yang sudah dibaca
        return match ($tab) {
            'approved' => $q->where('status', Testimonial::APPROVED),
            'rejected' => $q->where('status', Testimonial::REJECTED)->where('publishable', true),
            'read'     => $q->where('publishable', false)->whereIn('status', [Testimonial::READ, Testimonial::REJECTED]),
            'waiting'  => $q->where('status', Testimonial::PENDING)->whereNull('submitted_at'),
            default    => $q->where('status', Testimonial::PENDING)->whereNotNull('submitted_at'),
        };
    }

    public function with(): array
    {
        $q = $this->tab($this->filter)->with('tenant:id,name')->latest('id');
        $rows = $q->paginate(20);
        if ($rows->isEmpty() && $rows->currentPage() > 1) {
            $this->resetPage();
            $rows = $q->paginate(20);
        }

        $fromApp = Testimonial::where('source', 'app')->whereNotNull('submitted_at');

        return [
            'appStats' => ['count' => (clone $fromApp)->count(), 'avg' => (float) (clone $fromApp)->avg('rating')],
            'rows'   => $rows,
            'counts' => collect(['review', 'approved', 'waiting', 'read', 'rejected'])->mapWithKeys(fn ($k) => [$k => $this->tab($k)->count()]),
            'inviteTenant' => $this->inviteTenantId ? Tenant::find($this->inviteTenantId, ['id', 'name']) : null,
            'tenants' => $this->showInvite
                ? Tenant::query()->when($this->tenantSearch !== '', fn ($t) => $t->where('name', 'like', '%'.$this->tenantSearch.'%'))->orderBy('name')->limit(8)->get(['id', 'name'])
                : collect(),
        ];
    }
};
?>

<div class="space-y-4">
    <x-admin.ui.page-header icon="message" title="Testimoni" subtitle="Testimoni asli dari pemilik toko/warung. Undang lewat link, tinjau, lalu tampilkan.">
        <button type="button" wire:click="openInvite" class="tap h-10 px-4 rounded-lg bg-forest-900 text-white text-[13px] font-semibold">Buat link undangan</button>
        <button type="button" wire:click="open" class="tap h-10 px-4 rounded-lg bg-white border border-forest-900/5 text-[13px] font-semibold">Tulis manual</button>
    </x-admin.ui.page-header>

    {{-- Pengingat penilaian untuk pemilik di dalam aplikasi --}}
    <form novalidate wire:submit="savePrompt" class="rounded-2xl bg-white border border-forest-900/5 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                <span class="w-10 h-10 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="message" class="w-5 h-5" /></span>
                <div class="min-w-0">
                    <div class="font-semibold">Minta penilaian di aplikasi</div>
                    <p class="text-[12.5px] text-forest-900/55">Muncul di Beranda pemilik usaha sampai mereka benar-benar menilai. "Nanti saja" menunda sampai jeda berikutnya.</p>
                </div>
            </div>
            <div class="flex items-center gap-2 text-[12.5px]">
                <span class="h-8 px-3 rounded-lg bg-canvas inline-flex items-center gap-1.5 font-semibold">
                    {{ $appStats['count'] }} penilaian
                    @if($appStats['count'])<span class="text-amber-500">★ {{ number_format($appStats['avg'], 1, ',', '.') }}</span>@endif
                </span>
            </div>
        </div>
        <div class="mt-4 grid sm:grid-cols-[auto_1fr_1fr_auto] gap-3 sm:items-end">
            <label class="h-11 px-4 rounded-2xl bg-canvas inline-flex items-center gap-2.5 text-[13px] font-semibold cursor-pointer">
                <input type="checkbox" wire:model="prompt.enabled" class="rounded border-forest-900/20 text-forest-900 focus:ring-zest"> Aktif
            </label>
            <label class="block"><span class="text-[12.5px] font-semibold">Muncul pertama setelah<x-ui.req /></span>
                <span class="mt-1 flex items-center rounded-2xl border border-forest-900/10 bg-white focus-within:border-forest-700 focus-within:ring-4 focus-within:ring-zest/40">
                    <input type="number" min="0" max="365" wire:model="prompt.first_after_days" class="min-w-0 flex-1 h-11 border-0 bg-transparent rounded-2xl text-[14px] focus:ring-0">
                    <span class="pr-4 text-[12.5px] text-forest-900/50 whitespace-nowrap">hari pemakaian</span>
                </span>
                @error('prompt.first_after_days')<span data-error="prompt.first_after_days" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
            <label class="block"><span class="text-[12.5px] font-semibold">Kalau ditunda, muncul lagi tiap<x-ui.req /></span>
                <span class="mt-1 flex items-center rounded-2xl border border-forest-900/10 bg-white focus-within:border-forest-700 focus-within:ring-4 focus-within:ring-zest/40">
                    <input type="number" min="1" max="90" wire:model="prompt.repeat_days" class="min-w-0 flex-1 h-11 border-0 bg-transparent rounded-2xl text-[14px] focus:ring-0">
                    <span class="pr-4 text-[12.5px] text-forest-900/50">hari</span>
                </span>
                @error('prompt.repeat_days')<span data-error="prompt.repeat_days" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
            <button type="submit" wire:loading.attr="disabled" wire:target="savePrompt" class="tap h-11 px-5 rounded-lg bg-forest-900 text-white text-[13px] font-semibold disabled:opacity-60">Simpan</button>
        </div>
    </form>

    <div class="flex gap-1 overflow-x-auto p-1 rounded-2xl bg-white border border-forest-900/5 text-sm">
        @foreach(['review' => 'Perlu ditinjau', 'approved' => 'Disetujui', 'waiting' => 'Menunggu diisi', 'read' => 'Sudah dibaca', 'rejected' => 'Ditolak'] as $k => $l)
            <button type="button" wire:click="$set('filter', '{{ $k }}')"
                    class="shrink-0 h-9 px-4 rounded-md font-medium flex items-center gap-1.5 {{ $filter === $k ? 'bg-forest-900 text-white' : 'text-forest-900/50 hover:text-ink' }}">
                {{ $l }}
                @if($counts[$k])<span class="text-[10px] px-1.5 rounded-lg {{ $filter === $k ? 'bg-white/20' : 'bg-canvas' }}">{{ $counts[$k] }}</span>@endif
            </button>
        @endforeach
    </div>

    <div class="space-y-2">
        @forelse($rows as $t)
            <div wire:key="t-{{ $t->id }}" class="rounded-2xl bg-white border border-forest-900/5 p-4 {{ $t->status === 'approved' && ! $t->is_active ? 'opacity-60' : '' }}">
                @if($t->isAwaitingSubmission())
                    <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <div class="min-w-0">
                            <div class="font-medium">Undangan {{ $t->tenant?->name ? 'untuk '.$t->tenant->name : '' }}</div>
                            <div class="text-xs text-forest-900/50 truncate">{{ Site::url('testimonial.submit', $t->invite_token) }}</div>
                            <div class="text-xs {{ $t->inviteEndsAt()->isPast() ? 'text-amber-800 font-semibold' : 'text-forest-900/50' }}">{{ $t->inviteEndsAt()->isPast() ? 'Sudah lewat '.Testimonial::INVITE_DAYS.' hari, buat link baru' : 'Berlaku sampai '.$t->inviteEndsAt()->translatedFormat('j M Y') }}</div>
                        </div>
                        <div class="flex gap-2" x-data="{ copied: false }">
                            @if($t->inviteEndsAt()->isFuture())
                                <button type="button" @click="navigator.clipboard.writeText(@js(Site::url('testimonial.submit', $t->invite_token))); copied = true; setTimeout(() => copied = false, 1500)"
                                        class="h-8 px-3 rounded-md bg-canvas text-xs font-semibold" x-text="copied ? 'Tersalin ✓' : 'Salin link'"></button>
                            @endif
                            <button type="button" wire:click="delete({{ $t->id }})" wire:confirm="Batalkan undangan ini? Link tidak bisa dipakai lagi." class="h-8 px-3 rounded-md text-danger text-xs font-semibold">Batalkan</button>
                        </div>
                    </div>
                @else
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $t->name }} <span class="text-warning text-xs">{{ str_repeat('★', $t->rating) }}</span></div>
                            <div class="text-xs text-forest-900/50">{{ $t->business }}{{ $t->using_since ? ' · '.$t->using_since : '' }}
                                @if($t->submitted_at) · {{ $t->source === 'app' ? 'dari aplikasi' : 'diisi sendiri' }} {{ $t->submitted_at->translatedFormat('d M Y') }} @else · ditulis admin @endif</div>
                            @unless($t->publishable)
                                <span class="mt-1 inline-flex text-[11px] font-semibold px-2 py-0.5 rounded-lg bg-canvas text-forest-900/60">Masukan saja · tidak boleh tampil di situs</span>
                            @endunless
                        </div>
                        <div class="flex gap-1.5 shrink-0">
                            @if($t->status === 'pending' && $t->publishable)
                                <button type="button" wire:click="approve({{ $t->id }})" class="h-8 px-3 rounded-md bg-forest-900 text-white text-xs font-semibold">Setujui</button>
                                <button type="button" wire:click="reject({{ $t->id }})" class="h-8 px-3 rounded-md bg-canvas text-xs font-semibold">Tolak</button>
                            @elseif($t->status === 'pending')
                                <button type="button" wire:click="markRead({{ $t->id }})" class="h-8 px-3 rounded-md bg-canvas text-xs font-semibold">Tandai sudah dibaca</button>
                            @elseif($t->status === 'approved')
                                <button type="button" wire:click="toggle({{ $t->id }})" class="h-8 px-3 rounded-md text-xs font-semibold {{ $t->is_active ? 'bg-zest-soft text-forest-800' : 'bg-canvas text-forest-900/50' }}">{{ $t->is_active ? 'Tampil' : 'Sembunyi' }}</button>
                            @endif
                            <button type="button" wire:click="open({{ $t->id }})" class="h-8 px-3 rounded-md bg-canvas text-xs font-semibold">Ubah</button>
                        </div>
                    </div>
                    <p class="mt-2 text-sm leading-relaxed">“{{ $t->quote }}”</p>
                @endif
            </div>
        @empty
            <div class="rounded-2xl bg-white border border-dashed border-forest-900/15 p-6 text-center text-sm text-forest-900/50">Tidak ada testimoni di sini.</div>
        @endforelse
    </div>
    @if($rows->hasPages())<div>{{ $rows->links() }}</div>@endif

    {{-- Modal tulis/ubah --}}
    <div x-data x-show="$wire.showForm" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/40">
        <form novalidate wire:submit="save" @click.outside="$wire.showForm = false" class="w-full sm:max-w-lg bg-surface rounded-t-xl sm:rounded-xl p-5 space-y-3">
            <div class="font-semibold text-lg">{{ $editingId ? 'Ubah testimoni' : 'Tulis testimoni' }}</div>
            @unless($editingId)
                <p class="text-xs text-forest-900/50">Hanya untuk testimoni asli yang sudah disetujui pemiliknya untuk ditampilkan.</p>
            @endunless
            <div class="grid sm:grid-cols-2 gap-3">
                <label class="block"><span class="text-sm font-medium">Nama<x-ui.req /></span>
                    <input type="text" wire:model="name" class="mt-1 block w-full h-11 rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm" placeholder="Bu Sri">
                    @error('name')<span data-error="name" class="text-danger text-xs">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="text-sm font-medium">Usaha & kota<x-ui.req /></span>
                    <input type="text" wire:model="business" class="mt-1 block w-full h-11 rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm" placeholder="Warung Seblak, Bandung">
                    @error('business')<span data-error="business" class="text-danger text-xs">{{ $message }}</span>@enderror</label>
            </div>
            <label class="block"><span class="text-sm font-medium">Isi testimoni<x-ui.req /></span>
                <textarea wire:model="quote" rows="4" maxlength="500" class="mt-1 block w-full rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm"></textarea>
                @error('quote')<span data-error="quote" class="text-danger text-xs">{{ $message }}</span>@enderror</label>
            <div class="grid grid-cols-2 gap-3">
                <label class="block"><span class="text-sm font-medium">Bintang<x-ui.req /></span>
                    <x-ui.select wire:model="rating" wrapper="mt-1" class="h-11 text-sm"
                                 :options="collect(range(5, 1))->mapWithKeys(fn ($r) => [$r => $r.' ★'])->all()" /></label>
                <label class="block"><span class="text-sm font-medium">Lama pakai</span>
                    <input type="text" wire:model="using_since" class="mt-1 block w-full h-11 rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm" placeholder="3 bulan pakai"></label>
            </div>
            <div class="flex gap-2 pt-1">
                @if($editingId)
                    <button type="button" wire:click="delete({{ $editingId }})" wire:confirm="Hapus testimoni ini?" class="tap h-11 px-4 rounded-md border border-danger/30 text-danger text-sm font-medium">Hapus</button>
                @endif
                <button type="button" wire:click="$set('showForm', false)" class="tap h-11 px-4 rounded-md bg-canvas text-sm font-medium">Batal</button>
                <button type="submit" class="tap flex-1 h-11 rounded-md bg-forest-900 text-white text-sm font-semibold">Simpan</button>
            </div>
        </form>
    </div>

    {{-- Modal undangan --}}
    <div x-data x-show="$wire.showInvite" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/40">
        <div @click.outside="$wire.showInvite = false" class="w-full sm:max-w-md bg-surface rounded-t-xl sm:rounded-xl p-5 space-y-3">
            <div class="font-semibold text-lg">Link undangan testimoni</div>
            @if(! $inviteUrl)
                <p class="text-sm text-forest-900/50">Pelanggan mengisi sendiri lewat link ini (tanpa login). Hasilnya masuk ke "Perlu ditinjau" sebelum tampil. Link berlaku {{ Testimonial::INVITE_DAYS }} hari.</p>
                @if($inviteTenant)
                    <div>
                        <span class="text-sm font-medium">Untuk toko (opsional)</span>
                        <div class="mt-1 flex items-center justify-between gap-3 rounded-md bg-zest-soft px-3 h-11 text-sm">
                            <span class="min-w-0 truncate font-semibold text-forest-800">{{ $inviteTenant->name }}</span>
                            <button type="button" wire:click="$set('inviteTenantId', null)" class="tap shrink-0 h-11 font-semibold underline underline-offset-4">Kosongkan</button>
                        </div>
                    </div>
                @else
                    <label class="block"><span class="text-sm font-medium">Untuk toko (opsional)</span>
                        <input type="text" wire:model.live.debounce.300ms="tenantSearch" placeholder="Cari nama toko…" class="mt-1 block w-full h-11 rounded-md border-forest-900/10 bg-surface text-sm"></label>
                    <div class="max-h-40 overflow-y-auto space-y-1">
                        @foreach($tenants as $tn)
                            <button type="button" wire:key="inv-{{ $tn->id }}" wire:click="$set('inviteTenantId', {{ $tn->id }})"
                                    class="w-full text-left px-3 py-2 rounded-md text-sm hover:bg-canvas">{{ $tn->name }}</button>
                        @endforeach
                    </div>
                @endif
                <button type="button" wire:click="createInvite" class="tap w-full h-11 rounded-md bg-forest-900 text-white text-sm font-semibold">Buat link</button>
            @else
                <div class="rounded-md bg-canvas p-3 text-sm break-all">{{ $inviteUrl }}</div>
                <div class="grid grid-cols-2 gap-2" x-data="{ copied: false }">
                    <button type="button" @click="navigator.clipboard.writeText(@js($inviteUrl)); copied = true" class="h-11 rounded-md bg-forest-900 text-white text-sm font-semibold" x-text="copied ? 'Tersalin ✓' : 'Salin link'"></button>
                    <a href="https://wa.me/?text={{ rawurlencode("Halo! Boleh minta waktu 1 menit untuk menulis pengalaman memakai Tosellba? Isi di sini (berlaku ".Testimonial::INVITE_DAYS." hari): ".$inviteUrl) }}" target="_blank" rel="noopener"
                       class="h-11 rounded-md border border-forest-900/10 text-sm font-semibold flex items-center justify-center">Kirim via WA</a>
                </div>
                <button type="button" wire:click="$set('showInvite', false)" class="w-full h-10 rounded-md text-sm text-forest-900/50">Tutup</button>
            @endif
        </div>
    </div>
</div>
