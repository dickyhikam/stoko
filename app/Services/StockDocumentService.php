<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Pembelian dan opname: draft → posted → canceled.
 * Status selalu dibaca ulang di dalam kunci, jadi dua tab atau dua orang tidak menerapkan stok dua kali.
 * Semua method mengembalikan false kalau dokumennya sudah tidak dalam status yang diharapkan.
 */
class StockDocumentService
{
    public const LABELS = ['draft' => 'Draft', 'posted' => 'Diposting', 'canceled' => 'Dibatalkan'];

    /** Nomor berikutnya hari ini. Dari nomor terbesar, bukan jumlah baris: draft bisa dihapus. */
    public function nextNumber(string $model, string $prefix): string
    {
        $head = $prefix.'-'.now()->format('Ymd').'-';
        $last = $model::where('reference_number', 'like', $head.'%')->pluck('reference_number')
            ->map(fn ($n) => (int) substr($n, strlen($head)))->max();

        return $head.str_pad((string) ((int) $last + 1), 4, '0', STR_PAD_LEFT);
    }

    public function postPurchase(Purchase $purchase): bool
    {
        return $this->change($purchase, 'draft', ['status' => 'posted', 'posted_at' => now()], function () use ($purchase) {
            foreach ($purchase->items()->get() as $it) {
                $p = $this->product($it->product_id);
                if (! $p) {
                    continue;
                }
                $it->forceFill(['previous_price' => $p->purchase_price])->save();
                $p->forceFill(['stock' => $p->stock + $it->quantity, 'purchase_price' => $it->purchase_price])->save();
                $this->move($p, 'in', $it->quantity, 'Pembelian '.$purchase->reference_number, $purchase);
            }
        });
    }

    /** Stok dikurangi lagi; harga beli kembali ke sebelumnya kalau belum diganti lagi sesudah pembelian ini. */
    public function cancelPurchase(Purchase $purchase): bool
    {
        return $this->change($purchase, 'posted', ['status' => 'canceled', 'canceled_at' => now()], function () use ($purchase) {
            foreach ($purchase->items()->get() as $it) {
                $p = $this->product($it->product_id);
                if (! $p) {
                    continue;
                }
                $p->stock -= $it->quantity;
                if ($it->previous_price !== null && (int) $p->purchase_price === (int) $it->purchase_price) {
                    $p->purchase_price = $it->previous_price;
                }
                $p->save();
                $this->move($p, 'out', $it->quantity, 'Batal pembelian '.$purchase->reference_number, $purchase);
            }
        });
    }

    public function postOpname(StockOpname $opname): bool
    {
        return $this->change($opname, 'draft', ['status' => 'posted', 'posted_at' => now()], fn () => $this->applyDifferences($opname, 1, 'Opname '));
    }

    public function cancelOpname(StockOpname $opname): bool
    {
        return $this->change($opname, 'posted', ['status' => 'canceled', 'canceled_at' => now()], fn () => $this->applyDifferences($opname, -1, 'Batal opname '));
    }

    public function deleteDraft(Purchase|StockOpname $doc): bool
    {
        return DB::transaction(function () use ($doc) {
            if ($doc::whereKey($doc->getKey())->lockForUpdate()->value('status') !== 'draft') {
                return false;
            }
            $doc->items()->delete();

            return (bool) $doc->delete();
        });
    }

    /** Yang diterapkan selisihnya, bukan angka hitungannya: penjualan sejak dihitung tetap mengurangi stok. */
    private function applyDifferences(StockOpname $opname, int $sign, string $note): void
    {
        foreach ($opname->items()->get() as $it) {
            // Baris yang belum dihitung tidak pernah mengubah stok, apa pun angka yang tersimpan
            $diff = $it->counted ? $sign * (int) $it->difference : 0;
            $p = $diff === 0 ? null : $this->product($it->product_id);
            if (! $p) {
                continue;
            }
            $p->forceFill(['stock' => $p->stock + $diff])->save();
            $this->move($p, 'adjust', $diff, $note.$opname->reference_number, $opname);
        }
    }

    private function change(Model $doc, string $from, array $to, callable $apply): bool
    {
        $done = DB::transaction(function () use ($doc, $from, $to, $apply) {
            if ($doc::whereKey($doc->getKey())->lockForUpdate()->value('status') !== $from) {
                return false;
            }
            $apply();
            $doc->forceFill($to)->save();

            return true;
        });
        $doc->refresh();

        return $done;
    }

    private function product(?int $id): ?Product
    {
        return $id ? Product::whereKey($id)->lockForUpdate()->first() : null;
    }

    private function move(Product $p, string $type, int $quantity, string $note, Model $doc): void
    {
        StockMovement::create([
            'product_id'   => $p->id,
            'type'         => $type,
            'quantity'     => $quantity,
            'stock_after'  => $type === 'adjust' ? $p->stock : null,
            'note'         => $note,
            'reference_id' => $doc->getKey(),
        ]);
    }
}
