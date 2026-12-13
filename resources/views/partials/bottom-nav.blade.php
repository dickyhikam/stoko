@php
    $role = $currentRole ?? \App\Support\TenantContext::role();
    $canManageOperations = in_array($role, ['owner', 'admin'], true);

    $items = collect([
        ['label' => 'Beranda', 'route' => 'dashboard', 'active' => ['dashboard'], 'icon' => 'home', 'tour' => 'nav-home', 'show' => true],
        ['label' => \App\Support\BusinessType::term('product'), 'route' => 'products',  'active' => ['products', 'products.import'], 'icon' => 'box', 'tour' => 'nav-products', 'show' => $canManageOperations],
        // Warung F&B memakai kasir khusus (/kasir); retail tetap POS barang (/jual)
        ['label' => 'Jual',    'route' => \App\Support\BusinessType::allows('fnb_cashier') ? 'fnb.cashier' : 'pos', 'active' => ['pos', 'fnb.cashier', 'sales.detail'], 'icon' => 'cart', 'primary' => true, 'tour' => 'nav-sell', 'show' => true],
        ['label' => 'Laporan', 'route' => 'reports',   'active' => ['reports', 'reports.analysis', 'reports.stock', 'reports.activity'], 'icon' => 'chart', 'tour' => 'nav-reports', 'show' => $canManageOperations],
        ['label' => 'Lainnya', 'route' => 'more',      'active' => ['more'], 'icon' => 'menu', 'tour' => 'nav-more nav-guide', 'show' => true],
    ])->filter(fn($item) => $item['show'])->values();

    $active = request()->route()?->getName();
    $gridClass = $items->count() === 3 ? 'grid-cols-3' : 'grid-cols-5';
@endphp

<nav class="fixed bottom-0 inset-x-0 z-30 px-3 pb-safe">
    <div class="max-w-md mx-auto rounded-[26px] bg-forest-900 shadow-2xl shadow-forest-900/30 border border-white/5">
        <ul class="grid {{ $gridClass }} h-16">
            @foreach($items as $it)
                @php $isActive = in_array($active, $it['active'], true); @endphp
                <li class="flex items-stretch">
                    <a href="{{ route($it['route']) }}" wire:navigate data-tour="{{ $it['tour'] }}"
                       class="tap flex-1 flex flex-col items-center justify-center gap-0.5
                              {{ $isActive ? 'text-zest' : 'text-white/55' }}">
                        @if(!empty($it['primary']))
                            <span class="w-12 h-12 -mt-7 rounded-2xl bg-zest text-forest-900 flex items-center justify-center shadow-lg shadow-zest/30 ring-4 ring-canvas">
                                @include('partials.icons.'.$it['icon'])
                            </span>
                            <span class="text-[11px] font-semibold {{ $isActive ? 'text-zest' : 'text-white/80' }}">{{ $it['label'] }}</span>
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
