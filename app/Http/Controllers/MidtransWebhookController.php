<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * HTTP notification Midtrans. Diset di dashboard Midtrans:
 *   Settings → Payment → Notification URL = https://<domain>/billing/midtrans/notification
 */
class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        // Bukan flag enabled: tagihan lama tetap diterima setelah gateway diganti, selama kuncinya masih terisi
        abort_unless($payments->accepts('midtrans'), 404);

        $payment = $payments->handleNotification($request->all());

        return $payment
            ? response()->json(['ok' => true])
            : response()->json(['ok' => false], 403);
    }
}
