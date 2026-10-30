<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Grup pilihan menu F&B: "Level pedas", "Topping", "Kuah". */
class ModifierGroup extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'is_required', 'min_select', 'max_select', 'sort_order'];

    protected $casts = [
        'is_required' => 'boolean',
        'min_select'  => 'integer',
        'max_select'  => 'integer',
    ];

    public function modifiers(): HasMany
    {
        return $this->hasMany(Modifier::class)->orderBy('sort_order')->orderBy('id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_modifier_group')->withPivot('sort_order');
    }

    /** Minimal pilihan efektif: grup wajib minimal 1 walau min_select 0. */
    public function minRequired(): int
    {
        return max($this->min_select, $this->is_required ? 1 : 0);
    }

    /** Ringkasan aturan untuk ditampilkan ke kasir, mis. "Wajib · pilih 1". */
    public function ruleLabel(): string
    {
        $min = $this->minRequired();
        $max = $this->max_select;
        $pick = match (true) {
            $max === 1               => 'pilih 1',
            $max !== null && $min > 0 => "pilih {$min}–{$max}",
            $max !== null            => "maks. {$max}",
            $min > 1                 => "min. {$min}",
            default                  => 'boleh lebih dari 1',
        };
        return ($min > 0 ? 'Wajib' : 'Opsional').' · '.$pick;
    }
}
