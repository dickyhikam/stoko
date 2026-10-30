<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Callback Duitku (POST form). Diset di dashboard Duitku:
 *   Proyek → Url Callback Proyek = https://<domain>/billing/duitku/callback
 * Duitku mengulang kiriman (maks. 5x) selama respons bukan HTTP 200.
 */
class DuitkuCallbackController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        abort_unless(config('services.duitku.enabled'), 404);

        $payment = $payments->handleDuitkuCallback($request->all());

        return $payment
            ? response()->json(['ok' => true])
            : response()->json(['ok' => false], 403);
    }
}
