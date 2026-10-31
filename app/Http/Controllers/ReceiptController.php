<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Support\PlanLimits;
use App\Support\ReceiptEscPos;
use App\Support\ReceiptSettings;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class ReceiptController extends Controller
{
    public function show(int $id)
    {
        $tenant = TenantContext::current();

        abort_unless($tenant && PlanLimits::can($tenant, 'print_receipt'), 403,
            'Fitur cetak struk tidak tersedia di paket Anda.');

        $sale = Sale::with(['items.modifiers', 'user', 'customer'])->findOrFail($id);

        $receipt = ReceiptSettings::effective($tenant);

        return view('receipts.thermal', [
            'sale'    => $sale,
            'tenant'  => $tenant,
            'receipt' => $receipt,
            'logoUrl' => ReceiptSettings::logoUrl($tenant),
            'qrSvg'   => ReceiptSettings::qrSvg($receipt['qr_url']),
            'escpos'  => ReceiptEscPos::base64($sale, $tenant),
        ]);
    }
}
