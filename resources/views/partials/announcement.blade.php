{{-- Pengumuman gangguan dari tim Tosellba (panel admin › Bantuan). Tampil di layout lengkap & mode kasir. --}}
@php $announcement = \App\Support\Announcement::current(); @endphp
@if($announcement)
    <div role="status" @class([
        'mb-3 rounded-2xl border text-[13px] px-4 py-2.5 flex items-start gap-2.5',
        'bg-amber-50 border-amber-200 text-amber-900' => $announcement['level'] === 'warning',
        'bg-zest-soft border-zest text-forest-900' => $announcement['level'] !== 'warning',
    ])>
        <x-icon :name="$announcement['level'] === 'warning' ? 'alert' : 'help'" class="w-4 h-4 mt-0.5 shrink-0" />
        <span><b>{{ $announcement['level'] === 'warning' ? 'Info gangguan:' : 'Info:' }}</b> {{ $announcement['text'] }}</span>
    </div>
@endif
