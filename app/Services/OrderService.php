<?php

namespace App\Services;

use App\Models\DiningTable;
use App\Models\Sale;
use App\Support\PlanLimits;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Alur pesanan warung di luar uang: pesanan dari meja (self-order) dan status dapur.
 * Penyimpanan transaksi tetap lewat SaleService supaya harga dihitung di satu tempat.
 */
class OrderService
{
    /** Batas wajar satu pesanan dari meja, supaya halaman publik tidak bisa dibanjiri. */
    public const MAX_LINES = 30;
    public const MAX_QTY = 20;

    public function __construct(private SaleService $sales) {}

    /**
     * Pembeli memesan dari QR meja. Pesanan langsung masuk papan dapur
     * dengan status belum bayar; kasir yang menandai lunas.
     *
     * @param  array<int, array{product_id:int, qty:int, note?:?string, group_no?:?int, modifiers?:array<int,int>}>  $items
     */
    public function placeSelfOrder(DiningTable $table, array $items, ?string $name = null): Sale
    {
        if (! $table->is_active || ! PlanLimits::can($table->tenant, 'self_order')) {
            throw new RuntimeException('Meja ini sedang tidak menerima pesanan');
        }
        if (count($items) > self::MAX_LINES) {
            throw new RuntimeException('Pesanan terlalu banyak. Pesan sebagian dulu.');
        }
        foreach ($items as $item) {
            if ((int) ($item['qty'] ?? 0) > self::MAX_QTY) {
                throw new RuntimeException('Jumlah per menu maksimal '.self::MAX_QTY);
            }
        }

        return $this->sales->checkout($items, 0, [
            'order_type'      => 'dine_in',
            'customer_label'  => $name,
            'dining_table_id' => $table->id,
            'source'          => Sale::SOURCE_SELF_ORDER,
            'pay_later'       => true,
            'kitchen'         => true,
        ]);
    }

    /** Majukan status dapur satu langkah (Menunggu → Dimasak → Siap → Selesai). */
    public function advance(Sale $sale): Sale
    {
        return DB::transaction(function () use ($sale) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $next = $sale->isVoid() ? null : $sale->nextFulfillment();
            if (! $next) {
                throw new RuntimeException('Pesanan ini sudah selesai atau dibatalkan');
            }
            $sale->forceFill(['fulfillment_status' => $next])->save();

            return $sale;
        });
    }

    /**
     * Pindahkan pesanan ke kolom papan mana pun (kartu diseret), termasuk mundur
     * kalau dapur salah tandai. "Selesai" tetap lewat tombol, bukan seret.
     */
    public function moveTo(Sale $sale, string $status): Sale
    {
        if (! in_array($status, ['waiting', 'preparing', 'ready'], true)) {
            throw new RuntimeException('Kolom tidak dikenal');
        }

        return DB::transaction(function () use ($sale, $status) {
            $sale = Sale::inKitchen()->whereKey($sale->id)->lockForUpdate()->first();
            if (! $sale) {
                throw new RuntimeException('Pesanan ini sudah selesai atau dibatalkan');
            }
            $sale->forceFill(['fulfillment_status' => $status])->save();

            return $sale;
        });
    }
}
