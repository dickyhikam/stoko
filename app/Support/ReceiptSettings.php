<?php

namespace App\Support;

use App\Models\Tenant;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Facades\Storage;

/**
 * Isi struk yang bisa diatur owner (fitur berbayar `custom_receipt`).
 * Paket tanpa fitur ini tetap mencetak struk bawaan; pengaturan yang tersimpan tidak hilang saat turun paket.
 * Pesan bawah struk (tenants.receipt_footer) sengaja di luar sini: tetap bisa diisi semua paket.
 */
class ReceiptSettings
{
    public const PAPERS = ['58' => '58 mm', '80' => '80 mm'];

    /** Bawaan = struk sebelum fitur ini ada. Info baru (pelanggan, jumlah barang) mati secara bawaan. */
    public const DEFAULTS = [
        'show_logo'       => true,
        'show_address'    => true,
        'show_phone'      => true,
        'show_cashier'    => true,
        'show_customer'   => false,
        'show_item_count' => false,
        'header_note'     => '',
        'paper'           => '58',
        'qr_url'          => '',
        'qr_label'        => '',
    ];

    /** Pengaturan tersimpan, tanpa melihat paket (untuk form). */
    public static function stored(Tenant $tenant): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array) $tenant->receipt_settings, self::DEFAULTS));
    }

    /** Pengaturan yang berlaku saat mencetak. */
    public static function effective(Tenant $tenant): array
    {
        return self::allowed($tenant) ? self::stored($tenant) : self::DEFAULTS;
    }

    public static function allowed(Tenant $tenant): bool
    {
        return PlanLimits::can($tenant, 'custom_receipt');
    }

    /** Logo khusus struk kalau ada, kalau tidak logo dari profil toko. Tanpa melihat paket & saklar (untuk form). */
    public static function logoPath(Tenant $tenant): ?string
    {
        return $tenant->receipt_logo_path ?: ($tenant->logo_path ?: null);
    }

    /** Logo yang benar-benar dicetak. */
    public static function printedLogoPath(Tenant $tenant): ?string
    {
        return self::allowed($tenant) && self::stored($tenant)['show_logo'] ? self::logoPath($tenant) : null;
    }

    public static function logoUrl(Tenant $tenant): ?string
    {
        $path = self::printedLogoPath($tenant);

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** QR hitam-putih untuk tautan di bawah struk (Instagram, WhatsApp, ulasan). */
    public static function qrSvg(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        return (new Builder(
            writer: new SvgWriter(),
            writerOptions: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true],
            data: $url,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 160,
            margin: 0,
        ))->build()->getString();
    }
}
