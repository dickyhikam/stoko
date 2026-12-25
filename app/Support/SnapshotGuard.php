<?php

namespace App\Support;

use App\Http\Middleware\RestrictAdminIp;
use Illuminate\Support\Facades\Auth;

use function Livewire\on;

/**
 * Pemeriksaan tiap kali komponen Livewire dikirim ulang oleh browser, sebelum isinya dibaca:
 *
 * 1. Komponen panel admin: wajib login admin dan IP yang diizinkan, dari domain mana pun dikirim. Livewire menjalankan
 *    lagi middleware halaman asalnya, tapi itu bergantung pada route yang cocok; di sini tidak bergantung pada route.
 * 2. Komponen toko: kalau pemilik pindah toko di tab lain, tab lama ditolak (409) supaya isian Toko A tidak masuk ke
 *    Toko B. Browser menampilkan pop-up "toko aktif sudah berganti" (resources/js/app.js).
 */
class SnapshotGuard
{
    /** Tidak terikat toko yang aktif: pemilih toko sendiri, dan halaman pesan pembeli (toko dari QR meja). */
    private const ANY_TENANT = ['layout.tenant-switcher', 'self-order.menu', 'self-order.status'];

    public static function register(): void
    {
        on('dehydrate', function ($component, $context) {
            if (TenantContext::id() && ! in_array($component->getName(), self::ANY_TENANT, true)) {
                $context->addMemo('tenant', TenantContext::id());
            }
        });

        on('snapshot-verified', function (array $snapshot) {
            $name = (string) ($snapshot['memo']['name'] ?? '');

            if (str_starts_with($name, 'admin.')) {
                self::admin($name);

                return;
            }

            $tenant = $snapshot['memo']['tenant'] ?? null;
            abort_if($tenant && TenantContext::id() && $tenant !== TenantContext::id(), 409, 'Toko aktif sudah berganti di tab lain.');
        });
    }

    private static function admin(string $name): void
    {
        abort_unless(RestrictAdminIp::allows(request()), 404);

        if ($name === 'admin.login') {
            return;
        }
        abort_unless(Auth::guard('admin')->check(), 404);
        Auth::shouldUse('admin');
    }
}
