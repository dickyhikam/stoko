<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductChannelPrice;
use App\Models\SalesChannel;

/** Katalog menu untuk cart Alpine (kasir F&B & halaman pesan dari meja). */
class FnbMenu
{
    /**
     * Dikirim sekali ke browser; setelah itu semua tap terjadi di client.
     * Harga di sini hanya untuk tampilan — server menghitung ulang saat simpan.
     */
    public static function forCart(bool $withChannels = false): array
    {
        $categories = Category::whereHas('products', fn ($q) => $q->active())
            ->orderBy('name')
            ->get(['id', 'name', 'display_mode']);

        $products = Product::active()
            ->with(['modifierGroups.modifiers' => fn ($q) => $q->active()])
            ->orderBy('name')
            ->get();

        $menu = [
            'categories' => $categories->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'mode' => $c->display_mode,
            ])->values(),
            'products' => $products->map(fn ($p) => [
                'id'          => $p->id,
                'name'        => $p->name,
                'price'       => (int) $p->selling_price,
                'category_id' => $p->category_id ?? 0,
                'image'       => $p->image_url,
                'out'         => $p->track_stock && $p->stock <= 0,
                'groups'      => $p->modifierGroups->map(fn ($g) => [
                    'id'      => $g->id,
                    'name'    => $g->name,
                    'min'     => $g->minRequired($g->modifiers->count()),
                    'max'     => $g->max_select,
                    'rule'    => $g->ruleLabel(),
                    'options' => $g->modifiers->map(fn ($m) => [
                        'id' => $m->id, 'name' => $m->name, 'price' => (int) $m->price,
                    ])->values(),
                ])->filter(fn ($g) => $g['options']->isNotEmpty())->values(),
            ])->values(),
        ];

        // Kasir: kanal ojol aktif + harga pas per menu (rumus persen dihitung di browser)
        $menu['channels'] = [];
        if ($withChannels && BusinessType::allows('channel_prices')) {
            $channels = SalesChannel::active()->get();
            $overrides = $channels->isEmpty() ? collect() : ProductChannelPrice::whereIn('product_id', $products->pluck('id'))
                ->get()->groupBy('channel');
            $menu['channels'] = $channels->sortBy(fn ($c) => array_search($c->code, array_keys(SalesChannel::CODES), true))
                ->map(fn ($c) => [
                    'code'   => $c->code,
                    'name'   => $c->name,
                    'pct'    => $c->markup_percent,
                    'round'  => $c->round_to,
                    'prices' => (object) ($overrides[$c->code] ?? collect())->pluck('price', 'product_id')->all(),
                ])->values()->all();
        }

        // Menu tanpa kategori tetap bisa dijual lewat tab "Lainnya"
        if ($products->contains(fn ($p) => $p->category_id === null)) {
            $menu['categories'][] = ['id' => 0, 'name' => 'Lainnya', 'mode' => 'grid'];
        }

        return $menu;
    }
}
