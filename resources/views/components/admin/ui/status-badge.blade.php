@props(['tenant'])

@php
    [$label, $class] = match (true) {
        $tenant->isSuspended() => ['Disuspend', 'bg-rose-100 text-rose-700'],
        $tenant->subscription_status === 'expired' => ['Expired', 'bg-rose-50 text-rose-600'],
        // Masa aktif sudah lewat tapi cron subscriptions:process belum menandai expired
        ! $tenant->isActive() => ['Lewat masa aktif', 'bg-amber-50 text-amber-700'],
        $tenant->isOnTrial() => ['Trial', 'bg-zest-soft text-forest-800'],
        $tenant->isFree() => ['Gratis', 'bg-sky-50 text-sky-700'],
        default => ['Aktif', 'bg-emerald-50 text-emerald-700'],
    };
@endphp

<span class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2 py-0.5 rounded-full whitespace-nowrap {{ $class }}"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>{{ $label }}</span>
