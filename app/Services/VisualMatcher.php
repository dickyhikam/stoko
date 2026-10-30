<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVisual;
use Illuminate\Support\Facades\Cache;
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

    public static function encode(array $v): string
    {
        return base64_encode(pack('g*', ...$v));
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

        // Pangkas: buang hasil konfirmasi terlama dulu, baru hasil "ajari"
        $ids = ProductVisual::where('product_id', $product->id)
            ->orderByRaw("CASE source WHEN 'confirm' THEN 0 ELSE 1 END")->orderBy('id')
            ->pluck('id');
        if ($ids->count() > self::PER_PRODUCT) {
            ProductVisual::whereIn('id', $ids->take($ids->count() - self::PER_PRODUCT))->delete();
        }

        $this->forget($product->tenant_id);
        return $saved;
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
        foreach ($this->index($tenantId) as [$productId, $vecDim, $vec]) {
            if ($vecDim !== $dim) continue; // model berbeda: jangan dibandingkan
            $dot = 0.0;
            for ($i = 0; $i < $dim; $i++) {
                $dot += $vec[$i] * $query[$i];
            }
            if (! isset($best[$productId]) || $dot > $best[$productId]) {
                $best[$productId] = $dot;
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

    public function forget(int $tenantId): void
    {
        Cache::forget("visual-index:$tenantId");
    }

    /** @return array<int, array{0:int, 1:int, 2:array<int,float>}> */
    private function index(int $tenantId): array
    {
        return Cache::remember("visual-index:$tenantId", now()->addHour(), fn () => ProductVisual::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)->get(['product_id', 'dim', 'vector'])
            ->map(fn ($r) => [$r->product_id, (int) $r->dim, array_values(unpack('g*', base64_decode($r->vector)))])
            ->all());
    }
}
