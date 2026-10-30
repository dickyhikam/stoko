<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientCount;
use App\Models\IngredientMovement;
use App\Support\Storeroom;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Kontrol stok bahan warung di luar belanja:
 * - Gudang & dapur: nyalakan/matikan mode, keluarkan bahan dari gudang ke dapur.
 * - Hitung sisa (biasanya saat tutup): stok dapur disamakan dengan hitungan fisik, selisihnya dicatat sebagai susut.
 */
class StockControlService
{
    public function setStoreroom(bool $on): void
    {
        $tenant = TenantContext::current();

        DB::transaction(function () use ($tenant, $on) {
            if (! $on) {
                // Dimatikan: isi gudang digabung ke stok dapur supaya tidak "hilang"
                foreach (Ingredient::where('storeroom_stock', '!=', 0)->lockForUpdate()->get() as $ing) {
                    $qty = $ing->storeroom_stock;
                    $ing->forceFill(['stock' => $ing->stock + $qty, 'storeroom_stock' => 0])->save();
                    $this->move($ing, 'transfer', 'storeroom', -$qty, 'Gudang digabung ke dapur');
                    $this->move($ing, 'transfer', 'kitchen', $qty, 'Gudang digabung ke dapur');
                }
            }
            $tenant->forceFill(['fnb_settings' => array_merge((array) $tenant->fnb_settings, ['storeroom' => $on])])->save();
        });
    }

    /** Keluarkan bahan dari gudang ke dapur/display. */
    public function transfer(Ingredient $ingredient, int $qty, ?string $note = null): void
    {
        if (! Storeroom::enabled()) {
            throw new RuntimeException('Mode gudang & dapur belum dinyalakan');
        }
        if ($qty <= 0) {
            throw new RuntimeException('Jumlah harus lebih dari 0');
        }

        DB::transaction(function () use ($ingredient, $qty, $note) {
            $ing = Ingredient::lockForUpdate()->findOrFail($ingredient->id);
            if ($qty > $ing->storeroom_stock) {
                throw new RuntimeException('Stok gudang '.$ing->name.' tinggal '.number_format($ing->storeroom_stock, 0, ',', '.').' '.$ing->unit);
            }
            $ing->forceFill(['storeroom_stock' => $ing->storeroom_stock - $qty, 'stock' => $ing->stock + $qty])->save();
            $label = trim((string) $note) ?: 'Keluar ke dapur';
            $this->move($ing, 'transfer', 'storeroom', -$qty, $label);
            $this->move($ing, 'transfer', 'kitchen', $qty, $label);
        });
    }

    /**
     * Simpan hitung sisa. Hanya bahan yang diisi yang dihitung.
     *
     * @param  array<int, int|string|null>  $counted  [ingredient_id => jumlah fisik di dapur]
     */
    public function recordCount(array $counted, ?string $note = null): IngredientCount
    {
        $counted = array_filter($counted, fn ($v) => $v !== null && $v !== '');
        if ($counted === []) {
            throw new RuntimeException('Isi hitungan minimal satu bahan');
        }

        $ingredients = Ingredient::whereIn('id', array_keys($counted))->get()->keyBy('id');
        if ($ingredients->count() !== count($counted)) {
            throw new RuntimeException('Bahan tidak ditemukan');
        }
        $usedToday = $this->usedToday(array_keys($counted));

        return DB::transaction(function () use ($counted, $ingredients, $usedToday, $note) {
            $count = IngredientCount::create(['user_id' => Auth::id(), 'note' => trim((string) $note) ?: null]);

            $loss = 0.0;
            foreach ($counted as $id => $qty) {
                $ing = Ingredient::lockForUpdate()->find($id);
                $qty = max(0, (int) $qty);
                $item = $count->items()->create([
                    'ingredient_id' => $id,
                    'expected'      => $ing->stock,
                    'counted'       => $qty,
                    'used_today'    => $usedToday[$id] ?? 0,
                    'unit_cost'     => $ing->unitCost(),
                ]);
                $loss += $item->difference() * $item->unit_cost;

                if ($item->difference() !== 0) {
                    $ing->forceFill(['stock' => $qty])->save();
                    $this->move($ing, 'adjust', 'kitchen', $item->difference(), 'Hitung sisa'.($note ? ': '.$note : ''));
                }
            }

            $count->forceFill(['loss_value' => (int) round($loss)])->save();

            return $count;
        });
    }

    /**
     * Pemakaian bahan hari ini menurut resep (penjualan dikurangi pembatalan), per bahan.
     *
     * @param  list<int>|null  $ids
     * @return array<int, int>
     */
    public function usedToday(?array $ids = null): array
    {
        return IngredientMovement::whereNotNull('sale_id')
            ->whereDate('created_at', today())
            ->when($ids, fn ($q) => $q->whereIn('ingredient_id', $ids))
            ->selectRaw('ingredient_id, SUM(quantity) as qty')
            ->groupBy('ingredient_id')
            ->pluck('qty', 'ingredient_id')
            ->map(fn ($q) => (int) -$q)
            ->all();
    }

    private function move(Ingredient $ing, string $type, string $location, int $qty, string $note): void
    {
        IngredientMovement::create([
            'ingredient_id' => $ing->id, 'type' => $type, 'location' => $location,
            'quantity' => $qty, 'note' => mb_substr($note, 0, 150), 'user_id' => Auth::id(),
        ]);
    }
}
