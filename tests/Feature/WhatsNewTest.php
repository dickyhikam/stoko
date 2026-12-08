<?php

namespace Tests\Feature;

use App\Support\Guide;
use App\Support\TenantContext;
use App\Support\WhatsNew;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Yang baru" di dalam aplikasi (replica/fixes.md #7): keluhan "update merusak / berubah tanpa info".
 * Perubahan diumumkan di aplikasi, dengan penanda sampai dibaca.
 */
class WhatsNewTest extends TestCase
{
    use RefreshDatabase;

    private const ENTRIES = [
        ['id' => '2026-11-06', 'date' => '2026-11-06', 'title' => 'Catatan perubahan & struk gambar', 'items' => ['Lihat siapa mengubah harga dan stok.']],
        ['id' => '2026-10-01', 'date' => '2026-10-01', 'title' => 'Mode offline', 'items' => ['Kasir tetap jalan tanpa internet.']],
    ];

    public function test_penanda_muncul_sampai_halaman_dibuka(): void
    {
        config(['changelog' => self::ENTRIES]);
        [$owner] = $this->makeUserWithTenant('owner');
        $owner->forceFill(['created_at' => '2026-09-01'])->save();
        TenantContext::clear();

        $this->assertTrue(WhatsNew::hasUnseen($owner));
        $this->actingAs($owner)->get(route('more'))->assertSee('Ada pembaruan');

        TenantContext::clear();
        $this->actingAs($owner)->get(route('whats-new'))->assertOk()
            ->assertSee('Catatan perubahan &amp; struk gambar', false)->assertSee('Kasir tetap jalan tanpa internet.');
        $this->assertFalse(WhatsNew::hasUnseen($owner->fresh()));

        // "Ulangi panduan" tidak memunculkan lagi penanda yang sudah dibaca
        Guide::reset($owner->fresh());
        $this->assertFalse(WhatsNew::hasUnseen($owner->fresh()));
    }

    public function test_pengguna_baru_tidak_diberi_penanda_untuk_pembaruan_lama(): void
    {
        config(['changelog' => self::ENTRIES]);
        [$owner] = $this->makeUserWithTenant('owner');
        $owner->forceFill(['created_at' => '2026-11-07 08:00:00'])->save();

        $this->assertFalse(WhatsNew::hasUnseen($owner));
    }

    public function test_daftar_pembaruan_asli_valid(): void
    {
        $entries = require config_path('changelog.php');
        $this->assertNotEmpty($entries);
        foreach ($entries as $e) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $e['date']);
            $this->assertNotEmpty($e['title']);
            $this->assertNotEmpty($e['items']);
        }
        $this->assertSame($entries, collect($entries)->sortByDesc('date')->values()->all());   // terbaru di atas
    }
}
