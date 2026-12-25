<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Bahan baku warung (tepung, ayam, minyak, ...). Stok & harga dalam satuan `unit`. */
class Ingredient extends Model
{
    use BelongsToTenant;
    use SoftDeletes;   // riwayat belanja & hitung sisa tetap ada; hapus lewat RecipeService::deleteIngredient

    protected $table = 'fnb_ingredients';

    protected $fillable = ['tenant_id', 'name', 'kind', 'unit', 'measures', 'pack_size', 'pack_price', 'stock', 'storeroom_stock', 'min_stock'];

    protected $attributes = [
        'kind' => 'bahan', 'unit' => 'gram', 'pack_size' => 1, 'pack_price' => 0, 'stock' => 0, 'storeroom_stock' => 0, 'used_fraction' => 0, 'min_stock' => 0,
    ];

    protected $casts = [
        'measures' => 'array', 'pack_size' => 'integer', 'pack_price' => 'integer', 'stock' => 'integer', 'storeroom_stock' => 'integer', 'min_stock' => 'integer',
        'used_fraction' => 'float',   // bagian satuan yang sudah terpakai tapi belum genap untuk memotong stok (0 s/d 0,99)
    ];

    /** Kemasan (cup, box, kertas nasi) selalu dihitung per pcs. */
    public const KINDS = ['bahan' => 'Bahan', 'kemasan' => 'Kemasan'];

    public const UNITS = ['gram' => 'gram', 'ml' => 'ml', 'pcs' => 'pcs'];

    /** Harga per satuan (bisa pecahan, mis. Rp 14/gram). */
    public function unitCost(): float
    {
        return $this->pack_size > 0 ? $this->pack_price / $this->pack_size : 0.0;
    }

    /** Isi 1 takaran (sdm, centong, gelas, ...) dalam satuan bahan; null kalau takarannya tidak ada. */
    public function measureSize(?string $name): ?float
    {
        $row = collect($this->measures ?? [])->firstWhere('name', $name);

        return $row && (float) $row['size'] > 0 ? (float) $row['size'] : null;
    }

    /** Stok dalam takaran pertama, supaya mudah dibayangkan: "≈ 66 gelas". */
    public function stockInMeasure(): ?string
    {
        $m = ($this->measures ?? [])[0] ?? null;
        if (! $m || (float) $m['size'] <= 0 || (float) $m['size'] === 1.0 || $this->totalStock() <= 0) {
            return null;
        }

        return '≈ '.number_format(floor($this->totalStock() / $m['size']), 0, ',', '.').' '.$m['name'];
    }

    /** Stok dapur (`stock`) + gudang. Kalau gudang tidak dipakai, gudang selalu 0. */
    public function totalStock(): int
    {
        return $this->stock + $this->storeroom_stock;
    }

    public function isLow(): bool
    {
        return $this->min_stock > 0 && $this->totalStock() <= $this->min_stock;
    }

    public function scopeLow(Builder $q): Builder
    {
        return $q->where('min_stock', '>', 0)->whereRaw('stock + storeroom_stock <= min_stock');
    }

    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(IngredientMovement::class);
    }
}
