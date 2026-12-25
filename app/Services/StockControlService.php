<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientCount;
use App\Models\IngredientMovement;
use App\Models\Tenant;
use App\Support\Limits;
use App\Support\Storeroom;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Kontrol stok bahan warung di luar belanja:
 * - Gudang & dapur: nyalakan/matikan mode, keluarkan bahan dari gudang ke dapur, hitung ulang isi gudang.
 * - Hitung sisa (biasanya saat tutup): stok dapur disamakan dengan hitungan fisik, selisihnya dicatat sebagai susut.
 */
class StockControlService
{
    public function setStoreroom(bool $on): void
    {
        $on ? $this->saveMode(TenantContext::current(), true) : $this->closeStoreroom(TenantContext::current());
    }

    /**
     * Matikan mode gudang: isinya digabung ke stok dapur supaya tidak "hilang".
     *
     * @return int  jumlah bahan yang digabung
     */
    public function closeStoreroom(Tenant $tenant, string $note = 'Gudang digabung ke dapur'): int
    {
        return DB::transaction(function () use ($tenant, $note) {
            $filled = Ingredient::where('tenant_id', $tenant->id)->where('storeroom_stock', '!=', 0)->lockForUpdate()->get();
            foreach ($filled as $ing) {
                $qty = $ing->storeroom_stock;
                $ing->forceFill(['stock' => $ing->stock + $qty, 'storeroom_stock' => 0])->save();
                $this->move($ing, 'transfer', 'storeroom', -$qty, $note);
                $this->move($ing, 'transfer', 'kitchen', $qty, $note);
            }
            $this->saveMode($tenant, false);

            return $filled->count();
        });
    }

    private function saveMode(Tenant $tenant, bool $on): void
    {
        $tenant->forceFill(['fnb_settings' => array_merge((array) $tenant->fnb_settings, ['storeroom' => $on])])->save();
    }

    /**
     * Hitung ulang isi gudang (rusak, basah, salah catat). Selisihnya tercatat di gudang dan ikut dihitung sebagai susut di Analisa usaha.
     *
     * @return int  selisih (minus = kurang)
     */
    public function recountStoreroom(Ingredient $ingredient, int $counted): int
    {
        if (! Storeroom::enabled()) {
            throw new RuntimeException('Mode gudang & dapur belum dinyalakan');
        }
        if ($counted < 0) {
            throw new RuntimeException('Jumlah tidak boleh kurang dari 0');
        }

        return DB::transaction(function () use ($ingredient, $counted) {
            $ing = Ingredient::lockForUpdate()->findOrFail($ingredient->id);
            $diff = $counted - $ing->storeroom_stock;
            if ($diff !== 0) {
                $ing->forceFill(['storeroom_stock' => $counted])->save();
                $this->move($ing, 'adjust', 'storeroom', $diff, RecipeService::RECOUNT);
            }

            return $diff;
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

            $loss = 0;   // hanya yang kurang: kelebihan satu bahan tidak menutupi susut bahan lain
            foreach ($counted as $id => $qty) {
                $ing = Ingredient::lockForUpdate()->find($id);
                $qty = max(0, (int) $qty);
                $item = $count->items()->create([
                    'ingredient_id' => $id,
                    'expected'      => $ing->stock,
                    'counted'       => $qty,
                    'used_today'    => (int) round($usedToday[$id] ?? 0),
                    'unit_cost'     => min(Limits::PACK_PRICE - 1, $ing->unitCost()),
                ]);
                $loss += min(0, $item->value());

                if ($item->difference() !== 0) {
                    $ing->forceFill(['stock' => $qty, 'used_fraction' => 0])->save();
                    $this->move($ing, 'adjust', 'kitchen', $item->difference(), 'Hitung sisa'.($note ? ': '.$note : ''));
                }
            }

            $count->forceFill(['loss_value' => max(-2 * Limits::PRICE, $loss)])->save();

            return $count;
        });
    }

    /**
     * Pemakaian bahan hari ini menurut resep (penjualan dikurangi pembatalan), per bahan.
     *
     * @param  list<int>|null  $ids
     * @return array<int, float>
     */
    public function usedToday(?array $ids = null): array
    {
        return IngredientMovement::whereNotNull('sale_id')
            ->whereDate('created_at', today())
            ->when($ids, fn ($q) => $q->whereIn('ingredient_id', $ids))
            ->selectRaw('ingredient_id, SUM('.IngredientMovement::EXACT.') as qty')
            ->groupBy('ingredient_id')
            ->pluck('qty', 'ingredient_id')
            ->map(fn ($q) => round(-(float) $q, 2))
            ->all();
    }

    private function move(Ingredient $ing, string $type, string $location, int $qty, string $note): void
    {
        IngredientMovement::create([
            'tenant_id' => $ing->tenant_id, 'ingredient_id' => $ing->id, 'type' => $type, 'location' => $location,
            'quantity' => $qty, 'note' => mb_substr($note, 0, 150), 'user_id' => Auth::id(),
        ]);
    }
}
