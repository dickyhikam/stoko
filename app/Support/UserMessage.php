<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use RuntimeException;

/**
 * Pesan galat yang aman ditampilkan. QueryException juga turunan RuntimeException, dan pesannya memuat
 * SQL, nama database, dan isi barisnya (termasuk harga modal), jadi tidak boleh sampai ke layar siapa pun.
 */
class UserMessage
{
    public static function from(RuntimeException $e, string $fallback = 'Gagal disimpan. Coba lagi sebentar.'): string
    {
        if ($e instanceof QueryException) {
            report($e);

            return $fallback;
        }

        return $e->getMessage();
    }
}
