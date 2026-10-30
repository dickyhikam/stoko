<?php

namespace App\Http\Middleware;

use App\Support\PlanLimits;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriptionActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = TenantContext::current();

        if (! $tenant) {
            return $next($request);
        }

        // Trial / langganan lewat: usaha pertama turun ke Gratis, lainnya terkunci
        $tenant->lapse();

        if (! $tenant->isActive()) {
            return redirect()->route('billing.expired');
        }

        // Paket turun (mis. ke Gratis): karyawan yang tidak kebagian jatah kursi tidak bisa masuk
        if (! PlanLimits::hasSeat($tenant, $request->user()?->id, TenantContext::role())) {
            return redirect()->route('billing.expired');
        }

        return $next($request);
    }
}
