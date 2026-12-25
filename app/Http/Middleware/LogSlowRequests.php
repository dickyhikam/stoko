<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catat request yang lebih lambat dari logging.slow_request_ms ke channel "slow" (storage/logs/slow-*.log).
 * Dipasang paling depan di grup web supaya waktu semua middleware ikut terhitung.
 * Dipakai untuk melihat kapan & di mana aplikasi melambat saat jam ramai (mis. malam Minggu).
 */
class LogSlowRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('slow_log_start', microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $start = $request->attributes->get('slow_log_start');
        $limit = (int) config('logging.slow_request_ms', 1500);
        if (! $start || $limit < 0) {
            return;
        }
        $ms = (int) round((microtime(true) - $start) * 1000);
        if ($ms < $limit) {
            return;
        }

        Log::channel('slow')->info('Request lambat', [
            'ms'        => $ms,
            'method'    => $request->method(),
            'route'     => $request->route()?->getName(),
            // Pola alamatnya, bukan alamat aslinya: /reset-password/… dan /testimoni/… memuat token rahasia
            'path'      => $request->route() ? '/'.ltrim($request->route()->uri(), '/') : null,
            'status'    => $response->getStatusCode(),
            'tenant_id' => TenantContext::id(),
            'role'      => TenantContext::role(),
            'user_id'   => $request->user()?->id,
        ]);
    }
}
