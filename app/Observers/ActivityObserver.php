<?php

namespace App\Observers;

use App\Models\ActivityLog;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;

/**
 * Mengisi Catatan perubahan dari event model, supaya semua jalur ikut tercatat
 * (layar admin, kasir, sinkron offline) tanpa harus ingat memanggil logger di tiap tempat.
 *
 * Sengaja TIDAK dicatat: stok berkurang/kembali karena penjualan & void (sudah ada di riwayat stok,
 * dan akan membanjiri catatan), serta harga modal yang dihitung ulang
 * otomatis dari resep (RecipeService::syncCost menyimpannya tanpa event).
 */
class ActivityObserver
{
    /** Kolom menu/barang yang perubahannya dicatat. */
    private const PRODUCT_FIELDS = ['name', 'selling_price', 'purchase_price', 'is_active'];

    public function productUpdated(Product $product): void
    {
        $changes = [];
        foreach (self::PRODUCT_FIELDS as $field) {
            if (! $product->wasChanged($field)) {
                continue;
            }
            $before = $this->cast($field, $product->getRawOriginal($field));
            $after = $this->cast($field, $product->getAttribute($field));
            if ($before !== $after) {
                $changes[$field] = [$before, $after];
            }
        }
        if ($changes) {
            ActivityLog::record('product.updated', $product, $product->name, $changes);
        }
    }

    public function productDeleted(Product $product): void
    {
        ActivityLog::record('product.deleted', $product, $product->name, ['selling_price' => (int) $product->selling_price]);
    }

    public function saleUpdated(Sale $sale): void
    {
        if ($sale->wasChanged('status') && $sale->isVoid()) {
            ActivityLog::record('sale.voided', $sale, $sale->invoice_number, ['total_amount' => (int) $sale->total_amount],
                $sale->void_reason, $sale->voided_by);
        }
    }

    public function stockMovementCreated(StockMovement $m): void
    {
        // Gerakan karena penjualan/void dibuat SaleService: selalu menunjuk transaksinya. Catatan yang diketik
        // sendiri ("Penjualan grosir ke Bu Ani") tidak punya rujukan, jadi tetap dicatat.
        if ($m->reference_id && preg_match('/^(Penjualan|Void) /', (string) $m->note)) {
            return;
        }
        $product = $m->product;
        if ($product) {
            ActivityLog::record('stock.changed', $product, $product->name,
                ['type' => $m->type, 'quantity' => (int) $m->quantity, 'unit' => $product->unit]
                    + ($m->stock_after === null ? [] : ['stock_after' => (int) $m->stock_after]), $m->note, $m->user_id);
        }
    }

    public function ingredientMovementCreated(IngredientMovement $m): void
    {
        if ($m->sale_id) {
            return; // bahan terpakai/kembali karena pesanan
        }
        $ingredient = $m->ingredient;
        if ($ingredient) {
            ActivityLog::record('stock.changed', $ingredient, $ingredient->name,
                ['type' => $m->type, 'quantity' => (int) $m->quantity, 'unit' => $ingredient->unit],
                $m->location === 'storeroom' ? trim($m->note.' (gudang)') : $m->note, $m->user_id);
        }
    }

    private function cast(string $field, mixed $value): mixed
    {
        return match ($field) {
            'selling_price', 'purchase_price' => (int) $value,
            'is_active' => $value === null ? true : (bool) $value,   // belum diisi = default kolom (aktif)
            default => $value,
        };
    }
}
