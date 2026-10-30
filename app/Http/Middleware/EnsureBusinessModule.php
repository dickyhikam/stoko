<?php

namespace App\Http\Middleware;

use App\Support\BusinessType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tolak modul yang tidak tersedia untuk jenis usaha tenant aktif
 * (mis. Supplier/Pembelian/Opname untuk warung F&B). Menu sudah disembunyikan,
 * middleware ini menjaga kalau URL dibuka langsung.
 */
class EnsureBusinessModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! BusinessType::allows($module)) {
            abort(404);
        }
        return $next($request);
    }
}
