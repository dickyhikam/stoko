<?php

namespace App\Support;

use App\Models\DiningTable;
use App\Models\Product;
use App\Models\RecipeItem;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Panduan pengguna baru:
 * - daftar "Mulai di sini" di Beranda pemilik (langkah tercentang otomatis dari data toko),
 * - tur singkat saat pertama membuka layar kasir & halaman barang (per pengguna, termasuk kasir),
 * - cara pakai "kenali barang dari kamera" (tur 'visual', partials/guide/visual-howto),
 * - tur sambutan di Beranda (tur 'home') & halaman Lainnya › Panduan (App\Support\GuideTopics).
 * Status disimpan di users.guide.
 */
class Guide
{
    /** Tur yang dikenal. Kunci dipakai di route guide.seen. */
    public const TOURS = ['home', 'pos', 'fnb_cashier', 'products', 'visual'];

    /** Daftar langkah hanya untuk usaha yang masih baru. */
    public const CHECKLIST_DAYS = 30;

    public static function hasSeen(?User $user, string $tour): bool
    {
        return ! $user || isset(($user->guide ?? [])['tours'][$tour]);
    }

    public static function seenAt(User $user, string $tour): ?Carbon
    {
        $at = ($user->guide ?? [])['tours'][$tour] ?? null;

        return $at ? Carbon::parse($at) : null;
    }

    public static function markSeen(User $user, string $tour): void
    {
        $guide = $user->guide ?? [];
        $guide['tours'][$tour] = now()->toIso8601String();
        $user->forceFill(['guide' => $guide])->save();
    }

    /** Putar ulang satu tur dari halaman Panduan. */
    public static function replay(User $user, string $tour): void
    {
        $guide = $user->guide ?? [];
        unset($guide['tours'][$tour]);
        $user->forceFill(['guide' => $guide])->save();
    }

    /** "Ulangi panduan": semua tur muncul lagi & daftar langkah tampil lagi. "Yang baru" yang sudah dibaca tetap. */
    public static function reset(User $user): void
    {
        $seen = ($user->guide ?? [])['changelog'] ?? null;
        $user->forceFill(['guide' => $seen ? ['changelog' => $seen] : null])->save();
    }

    public static function hideChecklist(User $user, Tenant $tenant): void
    {
        $guide = $user->guide ?? [];
        $guide['hidden_checklist'] = array_values(array_unique([...($guide['hidden_checklist'] ?? []), $tenant->id]));
        $user->forceFill(['guide' => $guide])->save();
    }

    /**
     * Langkah awal sesuai jenis usaha. Kasir dilewati kalau paket tidak memberi jatah kasir.
     *
     * @return list<array{key:string, title:string, desc:string, route:string, icon:string, done:bool}>
     */
    public static function steps(Tenant $tenant): array
    {
        $fnb = BusinessType::of($tenant) === 'fnb';
        $term = mb_strtolower(BusinessType::term('product', $tenant));
        $steps = [
            ['product', 'Tambah '.$term.' pertama', ($fnb ? 'Nama dan harganya.' : 'Nama, harga, dan stok.').' Bisa juga import dari Excel.', 'products.create', $fnb ? 'utensils' : 'package',
                fn () => Product::exists()],
        ];
        if ($fnb) {
            $steps[] = ['recipe', 'Isi resep menu', 'Contoh takarannya sudah ada, tinggal disesuaikan. HPP & stok bahan terhitung otomatis.', 'fnb.ingredients', 'notebook',
                fn () => RecipeItem::whereIn('product_id', Product::select('id'))->exists()];
            $steps[] = ['tables', 'Atur meja & denah', 'Susun meja sesuai warung, lalu cetak QR untuk pesan dari meja.', 'fnb.tables.manage', 'layers',
                fn () => DiningTable::exists()];
        }
        $steps[] = ['payments', 'Atur metode bayar', 'Pasang QRIS atau rekening transfer supaya kasir bisa menerima non-tunai.', 'more.payments', 'wallet',
            fn () => $tenant->payment_settings !== null || $tenant->qris_image_path];
        $steps[] = ['receipt', 'Rapikan struk', 'Logo, alamat, dan pesan di bawah struk.', 'more.receipt', 'receipt',
            fn () => $tenant->receipt_settings || $tenant->receipt_logo_path || $tenant->logo_path || filled($tenant->receipt_footer)];
        if (PlanLimits::limit($tenant, 'kasir') !== 0) {
            $steps[] = ['staff', 'Tambah kasir', 'Buat akun untuk karyawan. Kasir hanya melihat layar jualan.', 'more.users', 'user-plus',
                fn () => TenantUser::where('tenant_id', $tenant->id)->whereIn('role', ['kasir', 'admin'])->exists()];
        }
        $steps[] = ['sale', 'Catat transaksi pertama', 'Coba jual satu '.$term.' dari layar kasir.', CashierMode::sellRoute($tenant), 'cart',
            fn () => Sale::exists()];

        return array_map(fn ($s) => [
            'key' => $s[0], 'title' => $s[1], 'desc' => $s[2], 'route' => $s[3], 'icon' => $s[4], 'done' => (bool) $s[5](),
        ], $steps);
    }

    /** Daftar tampil untuk pemilik usaha baru yang belum menyelesaikan atau menyembunyikannya. */
    public static function showChecklist(?User $user, ?Tenant $tenant, ?string $role): bool
    {
        if (! $user || ! $tenant || $role !== 'owner' || $tenant->created_at?->lt(now()->subDays(self::CHECKLIST_DAYS))) {
            return false;
        }

        return ! in_array($tenant->id, ($user->guide ?? [])['hidden_checklist'] ?? [], true);
    }
}
