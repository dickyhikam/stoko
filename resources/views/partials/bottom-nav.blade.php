@php
    $items = [
        ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'home'],
        ['label' => 'Barang',  'route' => 'products',  'icon' => 'box'],
        ['label' => 'Jual',    'route' => 'pos',       'icon' => 'cart', 'primary' => true],
        ['label' => 'Laporan', 'route' => 'reports',   'icon' => 'chart'],
        ['label' => 'Lainnya', 'route' => 'more',      'icon' => 'menu'],
    ];
    $active = request()->route()?->getName();
@endphp

<nav class="fixed bottom-0 inset-x-0 z-30">
    <div class="max-w-md mx-auto bg-surface border-t border-line pb-safe">
        <ul class="grid grid-cols-5 h-16">
            @foreach($items as $it)
                @php $isActive = $active === $it['route']; @endphp
                <li class="flex items-stretch">
                    <a href="{{ route($it['route']) }}"
                       class="tap flex-1 flex flex-col items-center justify-center gap-0.5
                              {{ $isActive ? 'text-primary' : 'text-muted' }}">
                        @if(!empty($it['primary']))
                            <span class="w-11 h-11 -mt-5 rounded-full bg-primary text-white flex items-center justify-center shadow-soft">
                                @include('partials.icons.'.$it['icon'])
                            </span>
                            <span class="text-[11px] font-medium {{ $isActive ? 'text-primary' : 'text-ink' }}">{{ $it['label'] }}</span>
                        @else
                            <span class="w-6 h-6">@include('partials.icons.'.$it['icon'])</span>
                            <span class="text-[11px] font-medium">{{ $it['label'] }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</nav>
