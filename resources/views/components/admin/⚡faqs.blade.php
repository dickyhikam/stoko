<?php

use App\Models\AdminActivityLog;
use App\Models\Faq;
use App\Support\Site;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.admin')]
#[Title('FAQ Landing')]
class extends Component
{
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $question = '';
    public string $answer = '';
    public bool $is_active = true;

    /** Salin FAQ bawaan landing ke database supaya bisa diedit satu per satu. */
    public function importDefaults(): void
    {
        abort_if(Faq::exists(), 422);
        foreach (Site::defaultFaqs() as $i => [$q, $a]) {
            Faq::create(['question' => $q, 'answer' => $a, 'sort_order' => $i]);
        }
        AdminActivityLog::record('faq.import', 'FAQ bawaan');
        $this->dispatch('toast', message: 'FAQ bawaan disalin, silakan diedit');
    }

    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $f = $id ? Faq::findOrFail($id) : null;
        $this->editingId = $f?->id;
        $this->question = (string) $f?->question;
        $this->answer = (string) $f?->answer;
        $this->is_active = $f?->is_active ?? true;
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'question'  => ['required', 'string', 'min:5', 'max:200'],
            'answer'    => ['required', 'string', 'min:5', 'max:2000'],
            'is_active' => ['boolean'],
        ], [], ['question' => 'Pertanyaan', 'answer' => 'Jawaban']);

        if ($this->editingId) {
            $faq = Faq::findOrFail($this->editingId);
            $before = $faq->only(['question', 'answer', 'is_active']);
            $faq->update($data);
            AdminActivityLog::record('faq.update', $faq->question, ['sebelum' => $before, 'sesudah' => $data]);
        } else {
            $faq = Faq::create($data + ['sort_order' => (int) Faq::max('sort_order') + 1]);
            AdminActivityLog::record('faq.create', $faq->question);
        }

        $this->showForm = false;
        $this->dispatch('toast', message: 'FAQ disimpan');
    }

    public function toggle(int $id): void
    {
        $faq = Faq::findOrFail($id);
        $faq->update(['is_active' => ! $faq->is_active]);
        AdminActivityLog::record($faq->is_active ? 'faq.show' : 'faq.hide', $faq->question);
    }

    public function move(int $id, int $dir): void
    {
        DB::transaction(function () use ($id, $dir) {
            $rows = Faq::orderBy('sort_order')->orderBy('id')->get()->values();
            $i = $rows->search(fn ($f) => $f->id === $id);
            $j = $i + $dir;
            if ($i === false || $j < 0 || $j >= $rows->count()) return;
            // Susun ulang 0..n supaya urutan selalu rapi
            $ids = $rows->pluck('id')->all();
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $order => $fid) {
                Faq::whereKey($fid)->update(['sort_order' => $order]);
            }
        });
    }

    public function delete(int $id): void
    {
        $faq = Faq::findOrFail($id);
        AdminActivityLog::record('faq.delete', $faq->question, $faq->only(['question', 'answer']));
        $faq->delete();
        $this->showForm = false;
        $this->dispatch('toast', message: 'FAQ dihapus');
    }

    public function with(): array
    {
        return ['faqs' => Faq::orderBy('sort_order')->orderBy('id')->get()];
    }
};
?>

<div class="space-y-4">
    <x-admin.ui.page-header icon="help" title="FAQ Landing" subtitle="Bagian Tanya Jawab di halaman depan.">
        <button type="button" wire:click="open" class="tap h-10 px-4 rounded-lg bg-forest-900 text-white text-[13px] font-semibold">+ Pertanyaan</button>
    </x-admin.ui.page-header>

    @if($faqs->isEmpty())
        <div class="rounded-2xl bg-white border border-dashed border-forest-900/15 p-6 text-center">
            <div class="font-medium">Belum ada FAQ di database</div>
            <p class="text-sm text-forest-900/50 mt-1">Landing sedang memakai {{ count(\App\Support\Site::defaultFaqs()) }} FAQ bawaan.</p>
            <button type="button" wire:click="importDefaults" class="tap mt-3 h-10 px-4 rounded-md bg-forest-900 text-white text-sm font-semibold">Salin FAQ bawaan untuk diedit</button>
        </div>
    @else
        @if($faqs->where('is_active', true)->isEmpty())
            <p class="rounded-2xl bg-amber-50 border border-amber-200 px-4 py-3 text-[13px] text-amber-900">Semua pertanyaan disembunyikan, jadi bagian Tanya Jawab tidak tampil di halaman depan.</p>
        @endif
        <ul class="rounded-2xl bg-white border border-forest-900/5 divide-y divide-forest-900/5 overflow-hidden">
            @foreach($faqs as $f)
                <li wire:key="faq-{{ $f->id }}" class="flex items-start gap-3 px-4 py-3 {{ $f->is_active ? '' : 'opacity-50' }}">
                    <div class="flex flex-col gap-1 shrink-0 pt-0.5">
                        <button type="button" wire:click="move({{ $f->id }}, -1)" @disabled($loop->first) class="w-7 h-7 rounded bg-canvas disabled:opacity-30" aria-label="Naik">↑</button>
                        <button type="button" wire:click="move({{ $f->id }}, 1)" @disabled($loop->last) class="w-7 h-7 rounded bg-canvas disabled:opacity-30" aria-label="Turun">↓</button>
                    </div>
                    <button type="button" wire:click="open({{ $f->id }})" class="flex-1 min-w-0 text-left">
                        <div class="font-medium">{{ $f->question }}</div>
                        <div class="text-sm text-forest-900/50 line-clamp-2 mt-0.5">{{ $f->answer }}</div>
                    </button>
                    <button type="button" wire:click="toggle({{ $f->id }})" class="shrink-0 h-8 px-3 rounded-lg text-xs font-semibold {{ $f->is_active ? 'bg-zest-soft text-forest-800' : 'bg-canvas text-forest-900/50' }}">
                        {{ $f->is_active ? 'Tampil' : 'Sembunyi' }}
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    <div x-data x-show="$wire.showForm" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/40">
        <form novalidate wire:submit="save" @click.outside="$wire.showForm = false" class="w-full sm:max-w-lg bg-surface rounded-t-xl sm:rounded-xl p-5 space-y-3">
            <div class="font-semibold text-lg">{{ $editingId ? 'Ubah FAQ' : 'FAQ baru' }}</div>
            <label class="block"><span class="text-sm font-medium">Pertanyaan<x-ui.req /></span>
                <input type="text" wire:model="question" class="mt-1 block w-full h-11 rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm">
                @error('question')<span data-error="question" class="text-danger text-xs">{{ $message }}</span>@enderror</label>
            <label class="block"><span class="text-sm font-medium">Jawaban<x-ui.req /></span>
                <textarea wire:model="answer" rows="6" class="mt-1 block w-full rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm"></textarea>
                @error('answer')<span data-error="answer" class="text-danger text-xs">{{ $message }}</span>@enderror</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="rounded border-forest-900/10 text-forest-900 focus:ring-zest"> Tampilkan di landing</label>
            <div class="flex gap-2 pt-1">
                @if($editingId)
                    <button type="button" wire:click="delete({{ $editingId }})" wire:confirm="Hapus FAQ ini?" class="tap h-11 px-4 rounded-md border border-danger/30 text-danger text-sm font-medium">Hapus</button>
                @endif
                <button type="button" wire:click="$set('showForm', false)" class="tap h-11 px-4 rounded-md bg-canvas text-sm font-medium">Batal</button>
                <button type="submit" class="tap flex-1 h-11 rounded-md bg-forest-900 text-white text-sm font-semibold">Simpan</button>
            </div>
        </form>
    </div>
</div>
