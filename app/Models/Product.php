<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'category_id', 'sku', 'barcode', 'name', 'image_path', 'unit',
        'purchase_price', 'selling_price', 'stock', 'track_stock', 'min_stock',
        'has_expiry', 'expiry_date', 'is_active',
    ];

    // Samakan dengan default kolom DB supaya instance baru (sebelum refresh) tetap benar
    protected $attributes = [
        'track_stock' => true,
    ];

    protected $casts = [
        'has_expiry' => 'boolean',
        'track_stock'=> 'boolean',
        'is_active'  => 'boolean',
        'expiry_date'=> 'date',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function saleItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** Resep (bahan per porsi) — HPP warung dihitung dari sini. */
    public function recipeItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    /** Modal menu dihitung dari resep? Resep yang isinya cuma kemasan tidak: modalnya tetap yang diisi sendiri. */
    public function costFromRecipe(): bool
    {
        return $this->recipeItems->contains(fn ($r) => ! $r->takeaway_only && $r->ingredient && $r->ingredient->kind !== 'kemasan');
    }

    /** Harga pas per kanal ojol (kosong = ikut kenaikan persen kanal). */
    public function channelPrices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductChannelPrice::class);
    }

    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group')
            ->withPivot('sort_order')
            ->orderBy('product_modifier_group.sort_order');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** Sudah tercatat di penjualan, pembelian, opname, atau stok keluar: tidak boleh dihapus, laporannya ikut berubah. */
    public function hasHistory(): bool
    {
        return SaleItem::where('product_id', $this->id)->exists()
            || PurchaseItem::where('product_id', $this->id)->exists()
            || StockOpnameItem::where('product_id', $this->id)->exists()
            || StockMovement::where('product_id', $this->id)->where('type', '!=', 'in')->exists();
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeLowStock(Builder $q): Builder
    {
        // Menu tanpa hitung stok (F&B) tidak pernah dianggap menipis/habis
        return $q->where('track_stock', true)->whereColumn('stock', '<=', 'min_stock')->where('stock', '>', 0);
    }

    public function scopeOutOfStock(Builder $q): Builder
    {
        return $q->where('track_stock', true)->where('stock', '<=', 0);
    }

    /** Hampir expired dan yang sudah lewat tanggalnya, selama barangnya masih ada. */
    public function scopeExpiringSoon(Builder $q, int $days = 30): Builder
    {
        return $q->where('has_expiry', true)
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<=', now()->addDays($days)->toDateString())
            ->where(fn ($w) => $w->where('track_stock', false)->orWhere('stock', '>', 0));
    }

    public function getStockStatusAttribute(): string
    {
        if (! $this->track_stock) return 'aman';
        if ($this->stock <= 0) return 'habis';
        if ($this->stock <= $this->min_stock) return 'menipis';
        return 'aman';
    }
}
