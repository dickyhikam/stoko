<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\IngredientPurchaseItem;
use App\Models\Supplier;
use App\Support\Storeroom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Belanja bahan warung.
 * - Pasar/toko (atau barang supplier yang sudah datang): langsung diterima → stok bertambah.
 * - Pesanan supplier: permintaan → dipesan → diterima & dicek per baris (jumlah datang bisa beda).
 * Stok masuk gudang kalau mode gudang & dapur menyala; harga dari tanggal belanja terbaru jadi dasar HPP menu.
 * Tanggal belanja pesanan supplier = tanggal barangnya datang; tanggal pesannya tetap ada di ordered_at.
 */
class IngredientPurchaseService
{
    public function __construct(private RecipeService $recipes) {}

    /**
     * Belanja yang barangnya sudah di tangan.
     *
     * @param  array{purchased_on:string, source:string, place:string, note?:?string, supplier_id?:?int}  $meta
     * @param  list<array{ingredient_id:int, packs:int, pack_size:int, pack_price:int}>  $lines
     */
    public function record(array $meta, array $lines): IngredientPurchase
    {
        [$lines, $ingredients] = $this->prepare($meta, $lines);

        $purchase = DB::transaction(function () use ($meta, $lines, $ingredients) {
            $purchase = $this->createHeader($meta, 'received');
            foreach ($lines as $l) {
                $item = $purchase->items()->create($this->itemData($l, received: true));
                $this->stockIn($purchase, $item, $ingredients[$item->ingredient_id]);
            }
            $purchase->forceFill([
                'total' => (int) $purchase->items()->sum('subtotal'),
                'received_at' => now(),
                'to_storeroom' => Storeroom::enabled(),
            ])->save();

            return $purchase;
        });

        $this->syncCosts($ingredients);

        return $purchase;
    }

    /**
     * Pesanan ke supplier (stok belum berubah). `$send` = langsung dipesan; tanpa itu jadi permintaan dulu.
     *
     * @param  list<array{ingredient_id:int, packs:int, pack_size:int, pack_price:int}>  $lines  packs = jumlah dipesan
     */
    public function order(array $meta, array $lines, bool $send): IngredientPurchase
    {
        $meta['source'] = 'supplier';
        [$lines] = $this->prepare($meta, $lines);

        return DB::transaction(function () use ($meta, $lines, $send) {
            $purchase = $this->createHeader($meta, $send ? 'ordered' : 'requested');
            foreach ($lines as $l) {
                $purchase->items()->create($this->itemData($l, received: false));
            }
            // Total sementara = perkiraan dari harga terakhir; dihitung ulang saat barang diterima
            $purchase->forceFill([
                'total' => (int) $purchase->items()->get()->sum(fn ($i) => $i->ordered_packs * $i->pack_price),
                'ordered_at' => $send ? $purchase->purchased_on->copy()->setTimeFrom(now()) : null,
            ])->save();

            return $purchase;
        });
    }

    /** Permintaan disetujui & dikirim ke supplier. */
    public function markOrdered(IngredientPurchase $purchase): void
    {
        if ($purchase->isVoid() || $purchase->status !== 'requested') {
            throw new RuntimeException('Hanya permintaan yang bisa dipesan');
        }
        $purchase->forceFill(['status' => 'ordered', 'ordered_at' => now()])->save();
    }

    /**
     * Barang supplier datang: catat jumlah yang benar-benar diterima per baris (boleh kurang/lebih dari pesanan).
     *
     * @param  array<int, array{packs:int, pack_size:int, pack_price:int, note?:?string}>  $received  [item_id => ...]
     */
    public function receive(IngredientPurchase $purchase, array $received): void
    {
        if ($purchase->isVoid() || $purchase->status === 'received') {
            throw new RuntimeException('Pesanan ini sudah diterima atau dibatalkan');
        }

        $ingredients = Ingredient::whereIn('id', $purchase->items()->pluck('ingredient_id'))->get()->keyBy('id');

        DB::transaction(function () use ($purchase, $received, $ingredients) {
            $purchase->purchased_on = today();
            $total = 0;
            foreach ($purchase->items as $item) {
                $r = $received[$item->id] ?? null;
                $packs = max(0, (int) ($r['packs'] ?? 0));
                $item->forceFill([
                    'packs'         => $packs,
                    'pack_size'     => max(1, (int) ($r['pack_size'] ?? $item->pack_size)),
                    'pack_price'    => max(0, (int) ($r['pack_price'] ?? $item->pack_price)),
                    'received_note' => trim((string) ($r['note'] ?? '')) ?: null,
                ]);
                $item->subtotal = $item->packs * $item->pack_price;
                $this->ensureTotal($total += $item->subtotal);
                if (isset($ingredients[$item->ingredient_id])) {
                    RecipeService::ensureFits($ingredients[$item->ingredient_id], $item->quantity(), Storeroom::enabled());
                }
                $item->save();

                if ($packs > 0 && isset($ingredients[$item->ingredient_id])) {
                    $this->stockIn($purchase, $item, $ingredients[$item->ingredient_id]);
                }
            }

            $purchase->forceFill([
                'status'       => 'received',
                'total'        => (int) $purchase->items()->sum('subtotal'),
                'received_at'  => now(),
                'to_storeroom' => Storeroom::enabled(),
            ])->save();
        });

        $this->syncCosts($ingredients);
    }

    /** Batalkan: pesanan yang belum datang cukup ditandai; belanja yang sudah diterima mengembalikan stok & harga. */
    public function void(IngredientPurchase $purchase): void
    {
        if ($purchase->isVoid()) {
            throw new RuntimeException('Belanja ini sudah dibatalkan');
        }
        if ($purchase->status !== 'received') {
            $purchase->forceFill(['voided_at' => now()])->save();
            return;
        }

        $touched = DB::transaction(function () use ($purchase) {
            $purchase->forceFill(['voided_at' => now()])->save();

            $touched = [];
            // Dari baris terakhir: bahan yang ditulis dua kali kembali ke harga sebelum baris pertamanya
            foreach ($purchase->items->sortByDesc('id') as $item) {
                $ing = Ingredient::lockForUpdate()->find($item->ingredient_id);
                if (! $ing || $item->quantity() === 0) {
                    continue;
                }
                // Dari gudang sebanyak yang masih ada di sana; yang sudah dikeluarkan (atau digabung) ke dapur diambil dari dapur
                $fromStoreroom = $purchase->to_storeroom ? min($item->quantity(), max(0, $ing->storeroom_stock)) : 0;
                $fromKitchen = $item->quantity() - $fromStoreroom;
                $ing->forceFill(['storeroom_stock' => $ing->storeroom_stock - $fromStoreroom, 'stock' => $ing->stock - $fromKitchen])->save();
                foreach ([[$fromStoreroom, true], [$fromKitchen, false]] as [$qty, $storeroom]) {
                    if ($qty > 0) {
                        $this->move($ing, 'out', -$qty, 'Batal belanja di '.$purchase->place, $storeroom);
                    }
                }

                // Harga yang sekarang dipakai memang dari belanja ini: kembali ke belanja aktif terbaru, atau ke harga sebelumnya.
                // Kalau bukan (ada belanja yang lebih baru, atau sudah diubah sendiri), harganya dibiarkan.
                if ([$ing->pack_size, $ing->pack_price] === [$item->pack_size, $item->pack_price]) {
                    if ($last = $this->priced($ing)->first()) {
                        $ing->forceFill(['pack_size' => $last->pack_size, 'pack_price' => $last->pack_price])->save();
                        // Belanja bertanggal mundur belum punya harga sebelumnya, padahal sekarang harganya yang dipakai
                        if (! $last->prev_pack_size && $item->prev_pack_size) {
                            $last->forceFill(['prev_pack_size' => $item->prev_pack_size, 'prev_pack_price' => $item->prev_pack_price])->save();
                        }
                    } elseif ($item->prev_pack_size) {
                        $ing->forceFill(['pack_size' => $item->prev_pack_size, 'pack_price' => $item->prev_pack_price])->save();
                    }
                }
                $this->unlinkPrice($item);
                $touched[] = $ing;
            }

            return $touched;
        });

        $this->syncCosts(collect($touched));
    }

    /**
     * Belanja aktif bahan ini yang harganya terisi, dari tanggal belanja terbaru.
     *
     * @return Builder<IngredientPurchaseItem>
     */
    private function priced(Ingredient $ing): Builder
    {
        return IngredientPurchaseItem::query()->select('fnb_ingredient_purchase_items.*')
            ->join('fnb_ingredient_purchases as p', 'p.id', '=', 'fnb_ingredient_purchase_items.purchase_id')
            ->where('ingredient_id', $ing->id)->where('pack_price', '>', 0)->where('packs', '>', 0)
            ->whereNull('p.voided_at')->where('p.status', 'received')
            ->orderByDesc('p.purchased_on')->orderByDesc('p.received_at')->orderByDesc('fnb_ingredient_purchase_items.id');
    }

    /** Belanja berikutnya jangan sampai kembali ke harga dari belanja yang sudah dibatalkan ini. */
    private function unlinkPrice(IngredientPurchaseItem $item): void
    {
        if (! $item->prev_pack_size) {
            return;
        }
        IngredientPurchaseItem::where('ingredient_id', $item->ingredient_id)->where('id', '!=', $item->id)
            ->where('prev_pack_size', $item->pack_size)->where('prev_pack_price', $item->pack_price)
            ->whereHas('purchase', fn ($q) => $q->whereNull('voided_at')->where('status', 'received')
                ->where('received_at', '>=', $item->purchase->received_at))
            ->update(['prev_pack_size' => $item->prev_pack_size, 'prev_pack_price' => $item->prev_pack_price]);
    }

    /** Teks pesanan untuk dikirim ke supplier lewat WhatsApp. */
    public function whatsappUrl(IngredientPurchase $purchase, string $storeName): string
    {
        $lines = ["Halo {$purchase->place}, pesanan dari *{$storeName}*:"];
        foreach ($purchase->items()->with('ingredient')->get() as $i) {
            $lines[] = '- '.$i->ingredient?->name.': '.$i->ordered_packs.' × '.number_format($i->pack_size, 0, ',', '.').' '.$i->ingredient?->unit;
        }
        if ($purchase->note) {
            $lines[] = 'Catatan: '.$purchase->note;
        }
        $lines[] = 'Terima kasih.';

        $phone = preg_replace('/\D/', '', (string) $purchase->supplier?->phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(implode("\n", $lines));
    }

    /** @return array{0: list<array>, 1: \Illuminate\Support\Collection<int, Ingredient>} */
    private function prepare(array $meta, array $lines): array
    {
        $lines = array_values(array_filter($lines, fn ($l) => (int) ($l['packs'] ?? 0) > 0));
        if ($lines === []) {
            throw new RuntimeException('Isi minimal satu bahan yang dibeli');
        }
        if (! array_key_exists($meta['source'] ?? '', IngredientPurchase::SOURCES)) {
            throw new RuntimeException('Sumber belanja tidak dikenal');
        }
        if (! empty($meta['supplier_id']) && ! Supplier::whereKey($meta['supplier_id'])->exists()) {
            throw new RuntimeException('Supplier tidak ditemukan');
        }

        // ingredient_id datang dari form — pastikan milik toko ini (global scope tenant)
        $ingredients = Ingredient::whereIn('id', array_column($lines, 'ingredient_id'))->get()->keyBy('id');
        if ($ingredients->count() !== count(array_unique(array_column($lines, 'ingredient_id')))) {
            throw new RuntimeException('Bahan tidak ditemukan');
        }
        foreach ($lines as $l) {
            RecipeService::ensureFits($ingredients[(int) $l['ingredient_id']], (int) $l['packs'] * max(1, (int) $l['pack_size']), Storeroom::enabled());
        }
        $this->ensureTotal(array_sum(array_map(fn ($l) => (int) $l['packs'] * (int) $l['pack_price'], $lines)));

        return [$lines, $ingredients];
    }

    private function ensureTotal(int|float $total): void
    {
        if ($total > SaleService::MAX_AMOUNT) {
            throw new RuntimeException('Total belanja terlalu besar. Cek lagi jumlah dan harganya.');
        }
    }

    private function createHeader(array $meta, string $status): IngredientPurchase
    {
        $supplier = ! empty($meta['supplier_id']) ? Supplier::find($meta['supplier_id']) : null;

        return IngredientPurchase::create([
            'purchased_on' => $meta['purchased_on'] ?? now()->toDateString(),
            'source'       => $meta['source'],
            'status'       => $status,
            'supplier_id'  => $supplier?->id,
            // Nama supplier ikut disalin: riwayat tetap terbaca walau supplier dihapus/diganti nama
            'place'        => mb_substr(trim($supplier?->name ?? (string) ($meta['place'] ?? '')), 0, 80),
            'note'         => trim((string) ($meta['note'] ?? '')) ?: null,
            'user_id'      => Auth::id(),
        ]);
    }

    private function itemData(array $l, bool $received): array
    {
        $packs = (int) $l['packs'];
        $price = (int) $l['pack_price'];

        return [
            'ingredient_id' => (int) $l['ingredient_id'],
            'ordered_packs' => $received ? null : $packs,
            'packs'         => $received ? $packs : 0,
            'pack_size'     => max(1, (int) $l['pack_size']),
            'pack_price'    => $price,
            'subtotal'      => $received ? $packs * $price : 0,
        ];
    }

    private function stockIn(IngredientPurchase $purchase, IngredientPurchaseItem $item, Ingredient $ing): void
    {
        $toStoreroom = Storeroom::enabled();
        $ing->increment($toStoreroom ? 'storeroom_stock' : 'stock', $item->quantity());
        // Harga dari tanggal belanja terbaru = dasar HPP. Bahan gratis/bonus dan belanja lama yang baru dicatat tidak menimpa harga
        if ($item->pack_price > 0 && ! $this->priced($ing)->whereDate('p.purchased_on', '>', $purchase->purchased_on)->exists()) {
            // Harga sebelum belanja ini, dikembalikan kalau belanjanya dibatalkan
            $item->forceFill(['prev_pack_size' => $ing->pack_size, 'prev_pack_price' => $ing->pack_price])->save();
            $ing->forceFill(['pack_size' => $item->pack_size, 'pack_price' => $item->pack_price])->save();
        }
        $this->move($ing, 'in', $item->quantity(), 'Belanja di '.$purchase->place, $toStoreroom);
    }

    private function syncCosts($ingredients): void
    {
        foreach ($ingredients as $ing) {
            $this->recipes->syncCostsUsing($ing->fresh());
        }
    }

    private function move(Ingredient $ingredient, string $type, int $qty, string $note, bool $storeroom): void
    {
        IngredientMovement::create([
            'ingredient_id' => $ingredient->id, 'type' => $type, 'location' => $storeroom ? 'storeroom' : 'kitchen',
            'quantity' => $qty, 'note' => mb_substr($note, 0, 150), 'user_id' => Auth::id(),
        ]);
    }
}
