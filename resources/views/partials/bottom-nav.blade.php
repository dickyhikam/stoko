@php
    $role = $currentRole ?? \App\Support\TenantContext::role();
    $canManageOperations = in_array($role, ['owner', 'admin'], true);
    $fnb = \App\Support\BusinessType::allows('fnb_cashier');

    $items = collect([
        ['label' => 'Beranda', 'route' => 'dashboard', 'active' => ['dashboard'], 'icon' => 'home', 'tour' => 'nav-home', 'show' => true],
        ['label' => \App\Support\BusinessType::term('product'), 'route' => 'products',  'active' => ['products', 'products.import'], 'icon' => 'box', 'tour' => 'nav-products', 'show' => $canManageOperations],
        // Warung F&B memakai kasir khusus (/kasir); retail tetap POS barang (/jual)
        ['label' => $fnb ? 'Kasir' : 'Jual', 'route' => $fnb ? 'fnb.cashier' : 'pos', 'active' => ['pos', 'fnb.cashier', 'sales.detail'], 'icon' => 'cart', 'primary' => true, 'tour' => 'nav-sell', 'show' => true],
        ['label' => 'Laporan', 'route' => 'reports',   'active' => ['reports', 'reports.analysis', 'reports.stock', 'reports.activity'], 'icon' => 'chart', 'tour' => 'nav-reports', 'show' => $canManageOperations],
        ['label' => 'Lainnya', 'route' => 'more',      'active' => ['more'], 'icon' => 'menu', 'tour' => 'nav-more nav-guide', 'show' => true],
    ])->filter(fn($item) => $item['show'])->values();

    $active = request()->route()?->getName();
    $gridClass = $items->count() === 3 ? 'grid-cols-3' : 'grid-cols-5';
@endphp

{{-- Menempel di tepi bawah layar seperti tab aplikasi HP; "Jual"/"Kasir" dibedakan dengan kotak berisi, bukan tombol melayang --}}
<nav aria-label="Menu utama" class="fixed bottom-0 inset-x-0 z-30 bg-white border-t border-forest-900/10 pb-safe">
    <ul class="max-w-md mx-auto grid {{ $gridClass }} h-16">
        @foreach($items as $it)
            @php $isActive = in_array($active, $it['active'], true); @endphp
            <li class="flex items-stretch">
                <a href="{{ route($it['route']) }}" wire:navigate data-tour="{{ $it['tour'] }}" @if($isActive) aria-current="page" @endif
                   class="tap relative flex-1 flex flex-col items-center justify-center gap-1 {{ $isActive ? 'text-forest-900' : 'text-forest-900/50' }}">
                    @if($isActive && empty($it['primary']))<span class="absolute top-0 inset-x-5 h-0.5 bg-forest-900"></span>@endif
                    @if(!empty($it['primary']))
                        <span class="w-11 h-8 rounded-lg bg-forest-900 text-zest flex items-center justify-center"><span class="w-5 h-5">@include('partials.icons.'.$it['icon'])</span></span>
                        <span class="text-[11px] font-semibold text-forest-900">{{ $it['label'] }}</span>
                    @else
                        <span class="w-6 h-6">@include('partials.icons.'.$it['icon'])</span>
                        <span class="text-[11px] {{ $isActive ? 'font-semibold' : 'font-medium' }}">{{ $it['label'] }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</nav>
