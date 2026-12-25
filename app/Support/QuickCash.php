<?php

namespace App\Support;

/**
 * Tombol uang cepat di layar bayar: pecahan berikutnya di atas total (kelipatan 20rb, 50rb, 100rb).
 * Isinya selalu sama dengan tulisan di tombolnya. Versi HP: resources/js/quick-cash.js, aturannya harus sama.
 */
class QuickCash
{
    private const NOTES = [20000, 50000, 100000];

    /** @return list<int> urut dari yang terkecil, semuanya lebih besar dari total */
    public static function above(int $total): array
    {
        $amounts = array_map(fn ($n) => (intdiv(max(0, $total), $n) + 1) * $n, self::NOTES);
        sort($amounts);

        return array_values(array_unique($amounts));
    }

    /** Uang muka saat sisanya dihutang. @return list<int> pecahan di bawah total */
    public static function below(int $total): array
    {
        return array_values(array_filter(self::NOTES, fn ($n) => $n < $total));
    }

    public static function label(int $amount): string
    {
        return number_format($amount / 1000, 0, ',', '.').'rb';
    }
}
