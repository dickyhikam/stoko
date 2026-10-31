<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;

/**
 * Katalog ringkas untuk kasir darurat toko (resources/js/offline-sell.js). Diambil saat online
 * dan disalin service worker, supaya barang tetap bisa dicari & di-scan saat internet putus.
 * Harga di sini hanya untuk tampilan; saat transaksi terkirim, harga dihitung ulang server.
 */
class PosCatalogController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $products = Product::active()->orderBy('name')
            ->get(['id', 'name', 'barcode', 'selling_price', 'stock', 'track_stock'])
            ->map(fn (Product $p) => [
                'id'      => $p->id,
                'name'    => $p->name,
                'barcode' => $p->barcode,
                'price'   => (int) $p->selling_price,
                'stock'   => (int) $p->stock,
                'track'   => (bool) $p->track_stock,
            ]);

        return response()->json(['products' => $products, 'at' => now()->toIso8601String()]);
    }
}
