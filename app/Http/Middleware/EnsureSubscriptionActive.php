<?php

namespace App\Http\Middleware;

use App\Services\StockControlService;
use App\Support\PlanLimits;
use App\Support\Storeroom;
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

        // Paket tidak lagi memuat gudang (masa coba habis, paket turun, fitur dimatikan): isinya digabung ke dapur,
        // supaya bahannya tidak terjebak di halaman yang sudah terkunci
        if (Storeroom::lockedOut($tenant)
            && app(StockControlService::class)->closeStoreroom($tenant, 'Gudang digabung ke dapur: tidak ada di paket ini') > 0
            && $request->hasSession() && in_array(TenantContext::role(), ['owner', 'admin'], true)) {
            $request->session()->now('toast', ['type' => 'warning', 'message' => 'Paket ini tidak memuat gudang. Isi gudang sudah digabung ke stok dapur.']);
        }

        return $next($request);
    }
}
