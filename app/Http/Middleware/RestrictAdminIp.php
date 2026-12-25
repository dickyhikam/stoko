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
        abort_unless(self::allows($request), 404);

        return $next($request);
    }

    public static function allows(Request $request): bool
    {
        $allowed = config('app.admin_allowed_ips');

        return ! $allowed || IpUtils::checkIp((string) $request->ip(), $allowed);
    }
}
