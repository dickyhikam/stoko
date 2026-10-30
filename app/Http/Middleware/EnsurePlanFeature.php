<?php

namespace App\Http\Middleware;

use App\Support\PlanLimits;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tolak halaman fitur yang tidak ada di paket toko (mis. Supplier di Paket Gratis).
 * Menu tetap tampil dengan gembok; owner diarahkan ke halaman Paket dengan fitur itu disorot.
 */
class EnsurePlanFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $tenant = TenantContext::current();
        if (PlanLimits::can($tenant, $feature)) {
            return $next($request);
        }

        if (TenantContext::role() === 'owner' && ! $request->hasHeader('X-Livewire')) {
            return redirect()->route('more.plan', ['fitur' => $feature]);
        }

        abort(403, PlanLimits::featureMessage($tenant, $feature));
    }
}
