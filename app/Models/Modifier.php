<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Opsi dalam grup: "Level 3", "Bakso +2.000". Ikut tenant lewat grupnya. */
class Modifier extends Model
{
    protected $fillable = ['modifier_group_id', 'name', 'price', 'is_active', 'sort_order'];

    protected $casts = [
        'price'     => 'integer',
        'is_active' => 'boolean',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
