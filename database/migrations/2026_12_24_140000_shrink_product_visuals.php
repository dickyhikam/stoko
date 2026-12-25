<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Contoh "Ajari kamera" disimpan 1 byte per angka, bukan 4: datanya cukup kecil untuk dibaca langsung tanpa cache. */
return new class extends Migration {
    public function up(): void
    {
        $this->rewrite(4, function (string $bin) {
            $v = unpack('g*', $bin);
            $max = max(array_map('abs', $v)) ?: 1.0;

            return pack('c*', ...array_map(fn ($x) => (int) round($x / $max * 127), $v));
        });
    }

    public function down(): void
    {
        $this->rewrite(1, function (string $bin) {
            $v = unpack('c*', $bin);
            $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v))) ?: 1.0;

            return pack('g*', ...array_map(fn ($x) => $x / $norm, $v));
        });
    }

    /** Hanya baris yang masih memakai $bytes per angka, jadi aman kalau migrasinya terputus lalu diulang. */
    private function rewrite(int $bytes, callable $convert): void
    {
        DB::table('product_visuals')->select(['id', 'dim', 'vector'])->orderBy('id')->chunkById(500, function ($rows) use ($bytes, $convert) {
            foreach ($rows as $row) {
                $bin = (string) base64_decode($row->vector);
                if (strlen($bin) === $row->dim * $bytes) {
                    DB::table('product_visuals')->where('id', $row->id)->update(['vector' => base64_encode($convert($bin))]);
                }
            }
        });
    }
};
