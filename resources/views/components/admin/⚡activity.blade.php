<?php

use App\Models\AdminActivityLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.admin')]
#[Title('Log Aktivitas Admin')]
class extends Component
{
    use WithPagination;

    public function with(): array
    {
        return ['logs' => AdminActivityLog::with('admin:id,name')->latest('id')->paginate(30)];
    }
};
?>


<div class="space-y-5">
    <x-admin.ui.page-header icon="history" title="Log Aktivitas" subtitle="Siapa mengubah apa dan kapan di panel admin." />

    <div class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[720px]">
                <thead>
                    <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                        <th class="px-5 py-3 font-semibold">Waktu</th><th class="py-3 font-semibold">Admin</th><th class="py-3 font-semibold">Aksi</th>
                        <th class="py-3 font-semibold">Objek</th><th class="px-5 py-3 font-semibold text-right">IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr x-data="{ open: false }" class="border-t border-forest-900/5 align-top">
                            <td class="px-5 py-3 whitespace-nowrap">
                                <div class="font-medium">{{ $log->created_at->translatedFormat('j M Y') }}</div>
                                <div class="text-[11px] text-forest-900/45">{{ $log->created_at->format('H:i') }} · {{ $log->created_at->diffForHumans() }}</div>
                            </td>
                            <td class="py-3">
                                <div class="flex items-center gap-2">
                                    <span class="w-7 h-7 shrink-0 rounded-full bg-zest text-forest-900 text-[11px] font-bold flex items-center justify-center">{{ mb_strtoupper(mb_substr($log->admin?->name ?? '?', 0, 1)) }}</span>
                                    <span class="font-medium">{{ $log->admin?->name ?? '—' }}</span>
                                </div>
                            </td>
                            <td class="py-3"><span class="inline-flex text-[11px] font-semibold px-2 py-0.5 rounded-lg whitespace-nowrap {{ \App\Models\AdminActivityLog::tone($log->action) }}">{{ $log->label() }}</span></td>
                            <td class="py-3">
                                {{ $log->subject }}
                                @if($log->changes)
                                    <button type="button" @click="open = !open" class="ml-1 text-[12px] text-forest-700 font-semibold" x-text="open ? 'tutup' : 'detail'"></button>
                                    <pre x-show="open" x-cloak class="mt-2 text-[11px] bg-canvas rounded-xl p-3 overflow-x-auto max-w-xl">{{ json_encode($log->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right text-forest-900/45 font-mono text-[12px]">{{ $log->ip }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-12 text-center text-forest-900/50">Belum ada aktivitas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $logs->links() }}
</div>
