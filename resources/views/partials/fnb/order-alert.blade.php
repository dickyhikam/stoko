{{-- Pesanan baru dari meja: angka di menu ikut berubah, pemberitahuan, dan bunyi di halaman mana pun. $pulse dari App\Support\SelfOrder --}}
@if(\App\Support\SelfOrder::enabled())
    <div x-data="orderAlert({ url: @js(route('fnb.orders.pulse')), tenant: {{ \App\Support\TenantContext::id() }}, latest: {{ $pulse['latest'] }}, board: @js(request()->routeIs('fnb.orders')) })" hidden></div>
@endif
