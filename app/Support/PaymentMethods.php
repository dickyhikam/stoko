<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;

/**
 * Metode bayar yang bisa dipakai kasir, diatur owner/admin di Lainnya → Metode pembayaran.
 * Tunai selalu aktif. QRIS aktif secara bawaan (perilaku lama kasir warung); transfer & kartu dinyalakan sendiri.
 */
class PaymentMethods
{
    /** Urutan = urutan tombol di kasir. */
    public const LABELS = [
        'tunai'    => 'Tunai',
        'qris'     => 'QRIS',
        'transfer' => 'Transfer',
        'kartu'    => 'Kartu',
    ];

    public const DEFAULTS = [
        'qris'     => true,
        'transfer' => false,
        'kartu'    => false,
        'accounts' => [],   // [['bank' => 'BCA', 'number' => '123', 'name' => 'Budi']]
    ];

    public const MAX_ACCOUNTS = 3;

    public static function settings(?Tenant $tenant): array
    {
        $saved = (array) ($tenant?->payment_settings ?? []);

        return array_intersect_key($saved, self::DEFAULTS) + self::DEFAULTS;
    }

    public static function isEnabled(?Tenant $tenant, string $method): bool
    {
        if ($method === 'tunai') {
            return true;
        }

        return array_key_exists($method, self::LABELS) && (bool) (self::settings($tenant)[$method] ?? false);
    }

    /** @return array<string, string> metode aktif => label, berurutan */
    public static function enabled(?Tenant $tenant): array
    {
        return array_filter(self::LABELS, fn ($m) => self::isEnabled($tenant, $m), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<array{bank:string, number:string, name:string}> */
    public static function accounts(?Tenant $tenant): array
    {
        return array_values(array_filter(
            (array) self::settings($tenant)['accounts'],
            fn ($a) => is_array($a) && trim((string) ($a['number'] ?? '')) !== ''
        ));
    }

    /** Gambar QRIS untuk pembeli (pesan dari meja): hanya kalau QRIS masih dinyalakan. */
    public static function guestQrisUrl(?Tenant $tenant): ?string
    {
        return self::isEnabled($tenant, 'qris') ? self::qrisUrl($tenant) : null;
    }

    public static function qrisUrl(?Tenant $tenant): ?string
    {
        return $tenant?->qris_image_path ? Storage::disk('public')->url($tenant->qris_image_path) : null;
    }
}
