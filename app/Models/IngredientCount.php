<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hitung sisa bahan di dapur (biasanya saat tutup): stok sistem vs hitungan fisik. */
class IngredientCount extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_ingredient_counts';

    protected $fillable = ['tenant_id', 'user_id', 'note', 'loss_value'];

    // loss_value = jumlah selisih yang kurang saja (nol atau minus); kelebihannya lihat surplus()
    protected $casts = ['loss_value' => 'integer'];

    /** Nilai bahan yang hitungannya lebih dari catatan. Biasanya belanja yang belum dicatat, bukan pengganti susut. */
    public function surplus(): int
    {
        return (int) $this->items->sum(fn ($i) => max(0, $i->value()));
    }

    /**
     * Selisih bersih tiap bahan per bulan dalam rupiah. Dijumlah per bahan dulu, jadi salah hitung yang dibetulkan
     * di hitungan berikutnya tidak dianggap hilang, dan kelebihan satu bahan tidak menutupi susut bahan lain.
     *
     * @param  array{0:mixed, 1:mixed}  $range
     * @return array<string, array<int, float>>  ['2026-12' => [ingredient_id => rupiah]]
     */
    public static function netByMonth(int $tenantId, array $range): array
    {
        $net = [];
        foreach (IngredientCountItem::query()->join('fnb_ingredient_counts', 'fnb_ingredient_counts.id', '=', 'fnb_ingredient_count_items.count_id')
            ->where('fnb_ingredient_counts.tenant_id', $tenantId)->whereBetween('fnb_ingredient_counts.created_at', $range)
            ->selectRaw('SUBSTR(fnb_ingredient_counts.created_at, 1, 7) as m, ingredient_id, SUM((counted - expected) * unit_cost) as v')
            ->groupBy('m', 'ingredient_id')->toBase()->get() as $r) {
            $net[$r->m][$r->ingredient_id] = (float) $r->v;
        }

        return $net;
    }

    /** Yang kurang saja, sebagai angka positif. @param array<int, float> $net */
    public static function shortage(array $net): int
    {
        return (int) round(-array_sum(array_filter($net, fn ($v) => $v < 0)));
    }

    public function items(): HasMany
    {
        return $this->hasMany(IngredientCountItem::class, 'count_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
