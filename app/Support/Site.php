<?php

namespace App\Support;

use App\Models\AdminActivityLog;
use App\Models\Faq;
use App\Models\SiteSetting;
use App\Models\Testimonial;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Konten landing page yang bisa diubah super-admin.
 * Selama belum diisi di admin, nilai bawaan di bawah (isi landing awal) yang dipakai.
 * Hasil dibaca sekali lalu di-cache; cache dibuang setiap kali admin menyimpan.
 */
class Site
{
    private const CACHE_KEY = 'site.settings';

    /**
     * Alamat halaman di situs utama (APP_URL), bukan di domain yang sedang dibuka. Dipakai panel admin:
     * di subdomain panel, route() biasa menghasilkan alamat panel, padahal tautannya untuk pelanggan.
     */
    public static function url(string $route, mixed $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($route, $parameters, false);
    }

    public static function defaults(): array
    {
        return [
            'hero' => [
                'title_1'   => 'Tutup buku tulis.',
                'title_2'   => 'Buka Tosellba di HP.',
                'highlight' => 'Tosellba',
                'subtitle'  => 'Aplikasi kasir untuk toko kelontong dan warung makan. Catat jualan, pantau stok, terima pesanan lengkap dengan topping — semua dari satu HP, tanpa bingung.',
                'rotator'   => ['toko Madura', 'warung seblak', 'toko sembako', 'mie ayam & bakso', 'kedai kopi', 'warung kelontong'],
            ],
            'stats' => [
                // Hanya fakta produk yang bisa dibuktikan. Jumlah toko, kecepatan, dll. baru boleh setelah ada datanya.
                ['value' => self::trialDays(), 'suffix' => 'hari', 'label' => 'Trial gratis semua fitur, tanpa kartu kredit.'],
                ['value' => 1, 'suffix' => 'paket', 'label' => 'Semua fitur dalam satu harga, tanpa biaya plugin atau per kasir.'],
                ['value' => 12, 'suffix' => 'bulan', 'label' => 'Riwayat penjualan bisa diunduh ke Excel kapan saja, juga saat paket habis.'],
                ['value' => 0, 'suffix' => 'instal', 'label' => 'Langsung dibuka di browser HP Android, tanpa pasang aplikasi.'],
            ],
            'seo' => [
                'title'       => 'Tosellba · Aplikasi Kasir Toko & Warung Makan',
                'description' => 'Aplikasi kasir untuk toko kelontong dan warung makan. Catat jualan, stok, dan pesanan dari HP. Coba gratis '.self::trialDays().' hari.',
            ],
            // Bagian testimoni hanya tampil kalau ada testimoni asli yang disetujui (tidak ada testimoni contoh)
            'testimonials' => [
                'show' => true,
            ],
            // Pemilik diminta menilai dari aplikasi: pertama setelah N hari, diulang tiap M hari sampai menilai
            'review_prompt' => [
                'enabled'          => true,
                'first_after_days' => 30,
                'repeat_days'      => 7,
            ],
            // Paket dari panel admin (lihat PlanLimits::plans); kosong = ikut config/plans.php
            'plans' => [
                'trial_days' => null,
                'plans'      => [],
            ],
            // null = ikut config/plans.php
            'promo' => [
                'normal' => null,
                'price'  => null,
                'until'  => null,
                'label'  => null,
            ],
        ];
    }

    /**
     * Lama trial (hari): nilai dari panel admin, atau config. Dibaca langsung dari pengaturan tersimpan,
     * bukan lewat get(), karena defaults() di atas ikut memakainya.
     */
    public static function trialDays(): int
    {
        return (int) ((self::all()['plans']['trial_days'] ?? null) ?: config('plans.trial_days', 30));
    }

    /** Nilai satu bagian (hero, stats, seo, promo), digabung dengan bawaannya. */
    public static function get(string $key): array
    {
        $saved = self::all()[$key] ?? null;
        $default = self::defaults()[$key] ?? [];

        if (! is_array($saved)) {
            return $default;
        }
        // Daftar (stats) diganti utuh; objek digabung per field supaya field baru tetap punya bawaan
        return array_is_list($default) ? $saved : array_replace($default, $saved);
    }

    public static function put(string $key, array $value, ?string $action = null): void
    {
        $before = self::get($key);
        SiteSetting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => auth('admin')->id()]);
        Cache::forget(self::CACHE_KEY);
        AdminActivityLog::record($action ?? 'landing.'.$key, 'Pengaturan '.$key, ['sebelum' => $before, 'sesudah' => $value]);
    }

    /** @return array<string, mixed> */
    private static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => SiteSetting::pluck('value', 'key')->all());
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** FAQ dari admin; kosong = daftar bawaan. @return Collection<int, array{q:string, a:string}> */
    public static function faqs(): Collection
    {
        $rows = Faq::visible()->get();
        if ($rows->isNotEmpty() || Faq::exists()) {
            return $rows->map(fn ($f) => ['q' => $f->question, 'a' => $f->answer]);
        }
        return collect(self::defaultFaqs())->map(fn ($f) => ['q' => $f[0], 'a' => $f[1]]);
    }

    /**
     * Testimoni asli yang disetujui & boleh ditampilkan. Kosong = bagian testimoni di landing disembunyikan.
     * Sengaja tidak ada testimoni contoh: pengunjung tidak bisa membedakannya dari pelanggan asli.
     *
     * @return Collection<int, array{initial:string, name:string, business:string, quote:string, since:?string, rating:int}>
     */
    public static function testimonials(): Collection
    {
        if (! self::get('testimonials')['show']) {
            return collect();
        }

        return Testimonial::visible()->limit(6)->get()->map(fn ($t) => [
            'initial' => $t->initial(), 'name' => $t->name, 'business' => (string) $t->business,
            'quote' => $t->quote, 'since' => $t->using_since, 'rating' => $t->rating,
        ]);
    }

    /** Bagian testimoni aktif tapi belum ada testimoni asli, jadi tersembunyi di landing. */
    public static function testimonialsHiddenForNow(): bool
    {
        return self::get('testimonials')['show'] && ! Testimonial::visible()->exists();
    }

    public static function defaultFaqs(): array
    {
        return [
            ['Bisa untuk warung makan atau seblak prasmanan?', 'Bisa. Pilih "Warung Makan & Minuman" saat daftar. Menu bisa diberi pilihan (level pedas, kuah, topping) dengan harga tambahan, dan ada mode prasmanan: tap topping per mangkuk, total langsung keluar.'],
            ['Apa beda mode Toko dan Warung?', 'Toko fokus ke stok barang: scan barcode, stok menipis, pembelian ke supplier, opname. Warung fokus ke pesanan: menu dengan topping, makan di sini/bungkus, prasmanan, meja & reservasi, serta resep dan HPP bahan. Laporan, kasir, QRIS, dan struk WhatsApp ada di keduanya.'],
            ['Resep dan takaran saya aman?', 'Aman. Resep, takaran, dan HPP hanya bisa dibuka pemilik dan admin yang Anda tunjuk; kasir tidak bisa membukanya. Data tiap usaha terpisah, tidak dijual, tidak dipakai untuk iklan atau melatih AI, dan panel tim kami tidak menampilkan isinya. Rinciannya ada di Syarat & Ketentuan bagian Kepemilikan & kerahasiaan resep.'],
            ['Apa beda Tosellba dengan POS yang lain?', 'Tosellba dibuat untuk warung dan toko kecil Indonesia, bukan restoran besar. Kasir warung tetap jalan saat internet putus, barang tanpa barcode bisa dikenali dari kamera, ada mode prasmanan per mangkuk, dan semua fitur ada dalam satu paket tanpa biaya tambahan per fitur. Tombolnya besar dan bahasanya familiar, jadi bisa dipakai dari HP murah sekalipun.'],
            ['Apakah perlu komputer / printer mahal?', 'Tidak. Cukup HP Android. Kalau ingin cetak struk, bisa pakai printer thermal Bluetooth 58 mm atau 80 mm yang harganya sekitar Rp 200-500 ribu. Di Paket Lengkap, struk bisa diberi logo dan QR.'],
            ['Akun kasir bisa dipakai di beberapa HP sekaligus?', 'Tidak. Akun kasir hanya aktif di satu perangkat: kalau masuk dari HP lain, HP sebelumnya otomatis keluar. Jadi akun kasir tidak bisa dipinjam diam-diam. Akun pemilik dan admin tidak dibatasi.'],
            ['Bagaimana kalau internet mati?', 'Kasir warung tetap jalan. Transaksi disimpan di HP dan terkirim sendiri saat internet kembali, tanpa tercatat dua kali. Syaratnya, halaman Kasir pernah dibuka saat online di HP itu. Laporan, kelola menu, cari member, dan pesan dari meja tetap butuh internet. Mode offline untuk Toko menyusul.'],
            ['Apa data toko saya aman?', 'Data setiap usaha dipisahkan di sistem, kata sandi disimpan terenkripsi satu arah, percobaan masuk dibatasi, dan akun kasir hanya aktif di satu perangkat. Kami tidak menjual data Anda. Selengkapnya di Kebijakan Privasi.'],
            ['Bisa pakai untuk lebih dari 1 toko?', 'Bisa. Owner bisa kelola beberapa outlet dengan satu login; tiap outlet berlangganan Paket Lengkap sendiri. Data per outlet tetap terpisah.'],
            ['Apa yang terjadi setelah trial habis?', 'Toko pertama Anda otomatis pindah ke Paket Gratis: kasir, scan barcode, QRIS, dan struk tetap jalan. Batasnya 1 pengguna (pemilik), 150 barang/menu, layar laporan 30 hari terakhir, dan ada iklan. Riwayat penjualan lengkap tetap bisa diunduh ke Excel. Upgrade ke Paket Lengkap kapan saja untuk membuka semuanya.'],
            ['Apakah bisa stop kapan saja?', 'Tentu. Tidak ada kontrak minimum. Kalau berhenti berlangganan, toko pertama tetap bisa dipakai di Paket Gratis dan data tidak dihapus.'],
        ];
    }
}
