<?php

namespace App\Http\Middleware;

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

        // Auto-update status jika trial / langganan sudah lewat
        if ($tenant->isOnTrial() && $tenant->trial_ends_at && $tenant->trial_ends_at->isPast()) {
            $tenant->forceFill(['subscription_status' => 'expired'])->save();
        }

        if (! $tenant->isOnTrial() && $tenant->subscription_ends_at && $tenant->subscription_ends_at->isPast()) {
            $tenant->forceFill(['subscription_status' => 'expired'])->save();
        }

        if (! $tenant->isActive()) {
            return redirect()->route('billing.expired');
        }

        return $next($request);
    }
}
