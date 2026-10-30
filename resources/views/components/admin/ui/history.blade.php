@props(['logs'])

{{-- Linimasa tindakan admin pada satu toko/akun --}}
<ol {{ $attributes->merge(['class' => 'relative space-y-3']) }}>
    @forelse($logs as $log)
        <li class="flex gap-3">
            <span class="mt-1.5 w-2 h-2 shrink-0 rounded-full {{ str_contains(\App\Models\AdminActivityLog::tone($log->action), 'rose') ? 'bg-rose-500' : 'bg-forest-900' }}"></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px]">
                    <span class="inline-flex text-[11px] font-semibold px-2 py-0.5 rounded-full {{ \App\Models\AdminActivityLog::tone($log->action) }}">{{ $log->label() }}</span>
                    <span class="font-medium truncate">{{ $log->subject }}</span>
                </div>
                @if($log->changes)
                    <div class="mt-1 text-[12px] text-forest-900/60">
                        @foreach($log->changes as $k => $v)
                            @if(is_scalar($v))<span class="mr-2"><span class="text-forest-900/40">{{ str_replace('_', ' ', $k) }}:</span> {{ $v }}</span>@endif
                        @endforeach
                    </div>
                @endif
                <div class="mt-0.5 text-[11px] text-forest-900/45">{{ $log->admin?->name ?? '—' }} · {{ $log->created_at->translatedFormat('j M Y H:i') }}</div>
            </div>
        </li>
    @empty
        <li class="rounded-2xl border border-dashed border-forest-900/15 px-4 py-6 text-center text-[13px] text-forest-900/50">Belum ada tindakan admin.</li>
    @endforelse
</ol>
