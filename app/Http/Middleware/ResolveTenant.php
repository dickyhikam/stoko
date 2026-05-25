<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // Cari toko aktif user
        $tenant = null;
        $role = null;

        if ($user->current_tenant_id) {
            $tenant = $user->tenants()->where('tenants.id', $user->current_tenant_id)->first();
        }
        if (! $tenant) {
            $tenant = $user->tenants()->first();
            if ($tenant) {
                $user->forceFill(['current_tenant_id' => $tenant->id])->save();
            }
        }

        if (! $tenant) {
            // Belum punya toko — arahkan ke onboarding
            return redirect()->route('onboarding.create');
        }

        $role = $tenant->pivot?->role ?? $user->roleIn($tenant);

        TenantContext::set($tenant, $role);

        // Share ke view
        view()->share('currentTenant', $tenant);
        view()->share('currentRole', $role);

        return $next($request);
    }
}
