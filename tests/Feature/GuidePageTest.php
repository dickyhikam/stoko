<?php

namespace Tests\Feature;

use App\Support\Guide;
use App\Support\GuideTopics;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tur sambutan di Beranda & halaman Lainnya › Panduan untuk pengguna baru. */
class GuidePageTest extends TestCase
{
    use RefreshDatabase;

    private function topicKeys($tenant, string $role): array
    {
        return collect(GuideTopics::sections($tenant->fresh(), $role))->flatMap(fn ($s) => array_column($s['topics'], 'key'))->all();
    }

    public function test_tur_beranda_muncul_sekali_lalu_bisa_diputar_ulang(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $owner->update(['name' => 'Sari Wulandari']);

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Selamat datang di Tosellba, Sari!')
            ->assertSee('data-tour="home-today"', false)
            ->assertSee('data-tour="nav-sell"', false);

        $this->post(route('guide.seen', 'home'))->assertNoContent();
        TenantContext::clear();
        $this->actingAs($owner->fresh())->get(route('dashboard'))->assertDontSee('Selamat datang di Tosellba');

        // Dari halaman Panduan: tur diputar lagi lalu diarahkan ke Beranda
        $this->post(route('guide.replay', 'home'))->assertRedirect(route('dashboard'));
        $this->assertFalse(Guide::hasSeen($owner->fresh(), 'home'));
        $this->post('/panduan/sembarang/putar')->assertNotFound();
        $this->post(route('guide.replay', 'visual'))->assertNotFound();   // tur kamera tidak punya halaman sendiri
    }

    public function test_putar_ulang_tur_kasir_tidak_mengganggu_tur_lain(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Guide::markSeen($owner, 'pos');
        Guide::markSeen($owner, 'products');

        $this->actingAs($owner)->post(route('guide.replay', 'pos'))->assertRedirect(route('pos'));
        $this->assertFalse(Guide::hasSeen($owner->fresh(), 'pos'));
        $this->assertTrue(Guide::hasSeen($owner->fresh(), 'products'));
    }

    public function test_halaman_panduan_bisa_dibuka_semua_peran_dan_ada_di_menu(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get(route('more'))->assertOk()->assertSee(route('guide'), false);
        $this->actingAs($owner)->get(route('guide'))->assertOk()
            ->assertSee('Langkah pertama')
            ->assertSee('Cetak & kirim struk atau invoice')
            ->assertSee('Tambah kasir & admin')
            ->assertSee(route('guide.replay', 'home'), false)
            ->assertSee(route('support'), false);

        [$kasir] = $this->makeUserWithTenant('kasir');
        TenantContext::clear();
        $this->actingAs($kasir)->get(route('guide'))->assertOk()
            ->assertSee('Mencatat penjualan')
            ->assertDontSee('Penjualan &amp; laba', false)
            ->assertDontSee('Tambah kasir &amp; admin', false);
    }

    public function test_isi_panduan_mengikuti_peran_dan_jenis_usaha(): void
    {
        [, $toko] = $this->makeUserWithTenant('owner');
        $owner = $this->topicKeys($toko, 'owner');
        $this->assertContains('start', $owner);
        $this->assertContains('import', $owner);
        $this->assertContains('staff', $owner);
        $this->assertNotContains('recipes', $owner);
        $this->assertNotContains('offline', $owner);

        $admin = $this->topicKeys($toko, 'admin');
        $this->assertContains('reports', $admin);
        $this->assertNotContains('start', $admin);
        $this->assertNotContains('staff', $admin);

        $kasir = $this->topicKeys($toko, 'kasir');
        $this->assertSame(['nav', 'sell', 'receipt', 'debt', 'shift'], $kasir);

        [, $warung] = $this->makeUserWithTenant('owner');
        $warung->update(['business_type' => 'fnb']);
        $fnb = $this->topicKeys($warung, 'owner');
        $this->assertContains('recipes', $fnb);
        $this->assertContains('tables', $fnb);
        $this->assertContains('offline', $fnb);
        $this->assertNotContains('stock', $fnb);
        $this->assertNotContains('visual', $fnb);
        $sell = collect(GuideTopics::sections($warung->fresh(), 'owner'))->flatMap(fn ($s) => $s['topics'])->firstWhere('key', 'sell');
        $this->assertSame('fnb_cashier', $sell['tour']);
        $this->assertSame('fnb.cashier', $sell['link']['route']);
    }

    public function test_tautan_di_panduan_mengarah_ke_route_yang_ada(): void
    {
        foreach (['retail', 'fnb'] as $type) {
            [, $tenant] = $this->makeUserWithTenant('owner');
            $tenant->update(['business_type' => $type]);
            foreach (['owner', 'admin', 'kasir'] as $role) {
                foreach (GuideTopics::sections($tenant->fresh(), $role) as $section) {
                    foreach ($section['topics'] as $t) {
                        if ($t['link']) {
                            $this->assertTrue(\Illuminate\Support\Facades\Route::has($t['link']['route']), $t['link']['route']);
                        }
                        if ($t['tour']) {
                            $this->assertContains($t['tour'], Guide::TOURS);
                        }
                    }
                }
            }
        }
    }
}
