<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Callback QiosPay (POST JSON bertanda tangan). Diset di dashboard QiosPay:
 *   Toko & API Key › Callback URL = https://<domain>/billing/qiospay/callback
 * Tanda tangan dihitung dari body mentah, jadi body dibaca apa adanya (bukan $request->all()).
 */
class QiospayCallbackController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        // Bukan flag enabled: tagihan lama tetap diterima setelah gateway diganti, selama kuncinya masih terisi
        abort_unless($payments->accepts('qiospay'), 404);

        $payment = $payments->handleQiospayCallback($request->getContent(), (string) $request->header('X-QiosPay-Signature', ''));

        if ($payment === false) {
            return response()->json(['ok' => false], 401);
        }

        // Sah tapi bukan tagihan Tosellba (mis. tes dari dashboard): tetap 200 supaya tidak dikirim ulang terus
        return response()->json(['ok' => true, 'status' => $payment?->status]);
    }
}
