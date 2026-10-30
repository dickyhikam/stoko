<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi panel admin (termasuk form masuknya) ke IP tertentu.
 * ADMIN_ALLOWED_IPS kosong = tidak dibatasi. Mendukung CIDR, mis. 10.0.0.0/24.
 */
class RestrictAdminIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('app.admin_allowed_ips');

        if ($allowed && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(404);
        }

        return $next($request);
    }
}
