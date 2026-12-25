<?php

namespace App\Support;

/**
 * Batas angka yang boleh diketik. Kolom angka di MySQL menolak nilai di atas kapasitasnya dengan galat (halaman error),
 * sedangkan SQLite di tes menerimanya, jadi batasnya dijaga di formulir dan di layanan stok.
 */
class Limits
{
    /** Harga satu barang atau menu. */
    public const PRICE = 1_000_000_000;

    /** Stok satu barang atau bahan. Kolomnya muat 2,1 miliar: sisanya untuk stok yang kembali saat transaksi dibatalkan. */
    public const STOCK = 1_000_000_000;

    /** Jumlah satu barang dalam satu pembelian. */
    public const PURCHASE_QTY = 10_000_000;

    /** Isi satu kemasan bahan (gram, ml, pcs), jumlah kemasan sekali belanja, dan harga satu kemasan. */
    public const PACK_SIZE = 10_000_000;
    public const PACKS = 100_000;
    public const PACK_PRICE = 100_000_000;

    /** Pemakaian satu bahan dalam 1 porsi (100 kg, 100 liter, atau 100.000 pcs). */
    public const PER_PORTION = 100_000;

    /** Tanggal berlaku (kolom timestamp MySQL hanya muat 1970 sampai awal 2038). */
    public const DATE = ['after:2000-01-01', 'before:2038-01-01'];
    public const DATE_MESSAGE = 'Tahunnya harus antara 2000 dan 2037. Kosongkan kalau tanpa batas.';

    /** 1000000 → "1.000.000", supaya pesannya mudah dibaca. */
    public static function show(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
