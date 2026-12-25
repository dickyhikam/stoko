<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVisual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

/**
 * Pengenalan barang dari kamera tanpa AI cloud: HP menghitung embedding gambar
 * (MobileNet), server mencocokkannya dengan sidik jari barang toko ini (cosine).
 * Hasilnya tebakan + skor — kasir tetap mengonfirmasi sebelum masuk keranjang.
 */
class VisualMatcher
{
    public const DIM_MIN = 128;
    public const DIM_MAX = 2048;
    public const PER_PRODUCT = 20;     // batas sidik jari per barang
    public const PER_STORE = 6000;     // batas sidik jari per toko: sekali kenali membaca semuanya, segini masih sekitar 0,2 detik
    public const TEACH_MAX = 12;       // foto per sesi "Ajari kamera"
    public const MIN_SCORE = 0.55;     // di bawah ini dianggap tidak dikenali

    /**
     * Ubah base64 float32 dari browser jadi vektor ternormalisasi.
     * Menolak panjang tak wajar, NaN/Inf, dan vektor nol.
     *
     * @return array<int, float>
     */
    public static function decode(string $b64): array
    {
        $bin = base64_decode($b64, true);
        $len = $bin === false ? 0 : strlen($bin);
        if ($len === 0 || $len % 4 !== 0 || $len / 4 < self::DIM_MIN || $len / 4 > self::DIM_MAX) {
            throw ValidationException::withMessages(['vector' => 'Data kamera tidak valid.']);
        }

        $v = array_values(unpack('g*', $bin)); // float32 little-endian (Float32Array)
        $norm = 0.0;
        foreach ($v as $x) {
            if (! is_finite($x)) {
                throw ValidationException::withMessages(['vector' => 'Data kamera tidak valid.']);
            }
            $norm += $x * $x;
        }
        if ($norm <= 1e-12) {
            throw ValidationException::withMessages(['vector' => 'Data kamera tidak valid.']);
        }
        $norm = sqrt($norm);

        return array_map(fn ($x) => $x / $norm, $v);
    }

    /** Bentuk simpan: 1 byte per angka (-127..127). Skornya hanya bergeser di angka desimal keempat, datanya 4 kali lebih kecil. */
    public static function encode(array $v): string
    {
        $max = max(array_map('abs', $v)) ?: 1.0;

        return base64_encode(pack('c*', ...array_map(fn ($x) => (int) round($x / $max * 127), $v)));
    }

    /** Simpan sidik jari baru untuk barang (dibatasi per barang; yang terlama dibuang). */
    public function store(Product $product, array $vectors, string $source): int
    {
        $saved = 0;
        foreach ($vectors as $v) {
            ProductVisual::create([
                'tenant_id'  => $product->tenant_id,
                'product_id' => $product->id,
                'dim'        => count($v),
                'vector'     => self::encode($v),
                'source'     => $source,
            ]);
            $saved++;
        }

        $count = ProductVisual::where('product_id', $product->id)->count();
        $this->dropOldest($product->id, $count - self::PER_PRODUCT);

        // Toko sudah penuh: dikurangi dari barang yang contohnya paling banyak, supaya tidak ada barang yang jadi tidak dikenali
        $all = fn () => ProductVisual::withoutGlobalScopes()->where('tenant_id', $product->tenant_id);
        for ($over = $all()->count() - self::PER_STORE; $over > 0; $over--) {
            $this->dropOldest((int) $all()->groupBy('product_id')->orderByRaw('COUNT(*) DESC, product_id')->limit(1)->value('product_id'), 1);
        }

        return $saved;
    }

    /** Hasil konfirmasi terlama dulu, baru hasil "ajari". */
    private function dropOldest(int $productId, int $count): void
    {
        if ($count > 0) {
            ProductVisual::withoutGlobalScopes()->whereIn('id', ProductVisual::withoutGlobalScopes()->where('product_id', $productId)
                ->orderByRaw("CASE source WHEN 'confirm' THEN 0 ELSE 1 END")->orderBy('id')->limit($count)->pluck('id'))->delete();
        }
    }

    /**
     * Tebakan barang teratas untuk satu embedding.
     *
     * @return array<int, array{product_id:int, name:string, price:int, score:float}>
     */
    public function match(int $tenantId, array $query, int $limit = 3): array
    {
        $dim = count($query);
        $best = [];
        foreach ($this->samples($tenantId, $dim) as $row) {
            $bin = (string) base64_decode($row->vector);
            if (strlen($bin) !== $dim) {
                continue;
            }
            $dot = 0.0;
            $size = $i = 0;
            foreach (unpack('c*', $bin) as $x) {
                $dot += $x * $query[$i++];
                $size += $x * $x;
            }
            $score = $size > 0 ? $dot / sqrt($size) : 0.0;
            if ($score > ($best[$row->product_id] ?? -1.0)) {
                $best[$row->product_id] = $score;
            }
        }
        arsort($best);
        $top = array_slice(array_filter($best, fn ($s) => $s >= self::MIN_SCORE), 0, $limit, true);
        if (! $top) return [];

        $products = Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->active()
            ->whereIn('id', array_keys($top))->get(['id', 'name', 'selling_price'])->keyBy('id');

        $out = [];
        foreach ($top as $id => $score) {
            if ($p = $products[$id] ?? null) {
                $out[] = ['product_id' => $p->id, 'name' => $p->name, 'price' => (int) $p->selling_price, 'score' => round($score, 3)];
            }
        }
        return $out;
    }

    /** Jumlah sidik jari per barang (untuk badge di menu Barang). */
    public function counts(int $tenantId): array
    {
        return ProductVisual::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id')->all();
    }

    /** Dibaca bertahap langsung dari database, tanpa cache. Dimensi lain = model lain: jangan dibandingkan. */
    private function samples(int $tenantId, int $dim): LazyCollection
    {
        return DB::table('product_visuals')->where('tenant_id', $tenantId)->where('dim', $dim)
            ->select(['id', 'product_id', 'vector'])->lazyById(1000);
    }
}
