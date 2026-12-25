<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SalesChannel;
use App\Services\SaleService;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\ReceiptEscPos;
use App\Support\ReceiptText;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Simpan transaksi dari keranjang di HP: kasir warung (resources/js/fnb-cart.js) dan kasir
 * darurat toko saat offline (resources/js/offline-sell.js). Satu jalur untuk transaksi biasa
 * (langsung dikirim) dan antrian yang tersimpan di HP selama offline (`offline` = true). Tiap transaksi membawa UUID buatan HP, jadi kiriman
 * ulang tidak membuat transaksi ganda. Hasil per transaksi: ok + ringkasan, atau pesan gagal.
 */
class CashierSyncController extends Controller
{
    /** Transaksi offline lebih tua dari ini dicatat pada batas ini (jam HP tidak dipercaya penuh). */
    private const MAX_AGE_MS = 30 * 86_400_000;

    public function __invoke(Request $request, SaleService $service): JsonResponse
    {
        $data = $request->validate([
            'sales'   => ['required', 'array', 'max:20'],
            'sales.*' => ['array'],
            'offline' => ['boolean'],
            'sent_at' => ['nullable', 'integer'],
        ]);

        $offline = (bool) ($data['offline'] ?? false);
        $results = [];
        foreach ($data['sales'] as $entry) {
            $results[] = $this->store($service, $entry, $offline, $data['sent_at'] ?? null);
        }

        return response()->json(['results' => $results]);
    }

    private function store(SaleService $service, array $entry, bool $offline, ?int $sentAt): array
    {
        $v = Validator::make($entry, [
            'uuid'               => ['required', 'uuid'],
            'tenant_id'          => ['required', 'integer'],
            'items'              => ['required', 'array'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty'        => ['required', 'integer'],
            'items.*.modifiers'  => ['nullable', 'array'],
            'method'             => ['required', 'string', 'max:20'],
            'paid'               => ['required', 'integer'],
            'later'              => ['boolean'],
            'debt'               => ['boolean'],
            'table_id'           => ['nullable', 'integer'],
            'customer_id'        => ['nullable', 'integer'],
            'redeem_points'      => ['nullable', 'integer'],
            'occurred_at'        => ['nullable', 'integer'],
        ]);
        $uuid = is_string($entry['uuid'] ?? null) ? $entry['uuid'] : null;
        if ($v->fails()) {
            return ['uuid' => $uuid, 'ok' => false, 'message' => 'Data transaksi tidak valid'];
        }

        $tenant = TenantContext::current();
        // Pindah usaha (multi outlet) setelah transaksi dibuat: tunggu sampai usaha itu dibuka lagi
        if ((int) $entry['tenant_id'] !== $tenant->id) {
            return ['uuid' => $uuid, 'ok' => false, 'retry' => true, 'message' => 'Transaksi milik usaha lain'];
        }

        // Jam HP bisa salah: umur transaksi dihitung dari selisih "dibuat → dikirim" menurut jam HP itu sendiri
        $at = null;
        if ($offline && isset($entry['occurred_at']) && $sentAt) {
            $at = now()->subMilliseconds(max(0, min($sentAt - (int) $entry['occurred_at'], self::MAX_AGE_MS)));
        }

        $later = (bool) ($entry['later'] ?? false);
        $channel = $entry['channel'] ?? null;
        $debt = (bool) ($entry['debt'] ?? false);
        // Toko tidak punya layar meja & tagihan: "bayar nanti" di sana jadi tagihan yang tidak bisa dilunasi
        if (($later || $channel || ! empty($entry['table_id']) || ! empty($entry['order_type'])) && ! BusinessType::allows('fnb_cashier')) {
            return ['uuid' => $uuid, 'ok' => false, 'message' => 'Bayar nanti, meja, dan pesanan ojol hanya ada di kasir warung'];
        }
        // Yang sudah terjadi saat offline tetap dicatat apa adanya, walau paketnya berakhir sebelum sempat terkirim
        if ($debt && ! $offline && ! PlanLimits::can($tenant, 'customer_debt')) {
            return ['uuid' => $uuid, 'ok' => false, 'message' => PlanLimits::featureMessage($tenant, 'customer_debt')];
        }

        try {
            // Harga & total dihitung ulang server; nominal dari HP hanya uang yang diterima
            $sale = $service->checkout(
                items: $entry['items'],
                paidAmount: (int) $entry['paid'],
                meta: [
                    'payment_method'  => $entry['method'],
                    'order_type'      => $entry['order_type'] ?? null,
                    'customer_label'  => $entry['label'] ?? null,
                    'dining_table_id' => $entry['table_id'] ?? null,
                    'pay_later'       => $later,
                    'channel'         => $channel,
                    'customer_id'     => $entry['customer_id'] ?? null,
                    'allow_debt'      => $debt,
                    'redeem_points'   => $later || $channel ? 0 : (int) ($entry['redeem_points'] ?? 0),
                    'order_note'      => $entry['order_note'] ?? null,
                    'delivery_at'     => $entry['delivery_at'] ?? null,
                    'kitchen'         => BusinessType::allows('order_board'),
                    'client_uuid'     => $uuid,
                    'offline'         => $offline,
                    'occurred_at'     => $at,
                ],
            );
        } catch (QueryException $e) {
            throw $e; // galat database: biarkan jadi 500, HP menyimpan & mengirim ulang nanti
        } catch (RuntimeException $e) {
            return ['uuid' => $uuid, 'ok' => false, 'message' => $e->getMessage()];
        }

        return ['uuid' => $uuid, 'ok' => true, 'sale' => $this->summary($sale)];
    }

    /** Ringkasan untuk layar "Transaksi Berhasil" di kasir. */
    private function summary(Sale $sale): array
    {
        $tenant = TenantContext::current();
        $sale->load('items.modifiers', 'customer', 'user');
        $canPrint = PlanLimits::can($tenant, 'print_receipt');

        return [
            'id'      => $sale->id,
            'invoice' => $sale->invoice_number,
            'total'   => (int) $sale->total_amount,
            'paid'    => (int) $sale->paid_amount,
            'change'  => (int) $sale->change_amount,
            'debt'    => (int) $sale->debt_amount,
            'method'  => $sale->payment_method,
            'open'    => $sale->isOpen(),
            'points'  => (int) $sale->points_earned,
            'channel' => SalesChannel::label($sale->channel),
            'wa'      => ReceiptText::whatsappUrl($sale, $tenant),
            'receipt' => $canPrint ? route('sales.receipt', $sale->id).'?auto=1' : null,
            'escpos'  => $canPrint ? ReceiptEscPos::base64($sale, $tenant) : null,   // printer Bluetooth (RawBT)
            'detail'  => route('sales.detail', $sale->id),
        ];
    }
}
