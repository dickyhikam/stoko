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

    private function topics($tenant, string $role): \Illuminate\Support\Collection
    {
        return collect(GuideTopics::sections($tenant->fresh(), $role))->flatMap(fn ($s) => $s['topics']);
    }

    private function topicKeys($tenant, string $role): array
    {
        return $this->topics($tenant, $role)->pluck('key')->all();
    }

    /** Pengguna dengan toko / warung. $type: 'retail' | 'fnb'. */
    private function userOf(string $type, string $role, string $plan = 'trial'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role);
        $tenant->update(['business_type' => $type, 'subscription_plan' => $plan, 'subscription_status' => $plan === 'trial' ? 'trial' : 'active']);
        TenantContext::clear();

        return [$user, $tenant->fresh()];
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
        $this->assertContains('offline', $owner);   // kasir darurat toko

        $admin = $this->topicKeys($toko, 'admin');
        $this->assertContains('reports', $admin);
        $this->assertNotContains('start', $admin);
        $this->assertNotContains('staff', $admin);

        $kasir = $this->topicKeys($toko, 'kasir');
        $this->assertSame(['nav', 'sell', 'receipt', 'debt', 'shift', 'offline'], $kasir);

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

    public function test_kasir_warung_hanya_melihat_panduan_yang_bisa_ia_lakukan(): void
    {
        [$kasir, $warung] = $this->userOf('fnb', 'kasir');
        $this->assertSame(['nav', 'sell', 'bill', 'receipt', 'debt', 'shift', 'offline', 'orders'], $this->topicKeys($warung, 'kasir'));

        // Kasir warung tidak punya daftar transaksi: jangan diarahkan ke tombol yang tidak ia punya
        $this->actingAs($kasir)->get(route('guide.topic', 'receipt'))->assertOk()
            ->assertSee('Cetak &amp; kirim struk', false)
            ->assertDontSee('detail-invoice')
            ->assertDontSee('Tampilan Struk');
    }

    public function test_setiap_langkah_bergambar_dan_tidak_ada_gambar_yang_menganggur(): void
    {
        $keys = [];
        foreach (['retail' => 'toko', 'fnb' => 'warung'] as $type => $dir) {
            [, $tenant] = $this->userOf($type, 'owner');
            $shots = [];
            foreach (['owner', 'admin', 'kasir'] as $role) {
                foreach ($this->topics($tenant, $role) as $t) {
                    $keys[] = $t['key'];
                    foreach ($t['steps'] as $i => $step) {
                        $this->assertNotNull($step['shot'], "{$dir}: {$t['key']} langkah ".($i + 1).' belum bergambar');
                        $shots[] = $step['shot'];
                    }
                }
            }
            $files = array_map(fn ($f) => basename($f, '.webp'), glob(public_path("images/guide/{$dir}/*.webp")));
            $this->assertEqualsCanonicalizing(array_values(array_unique($shots)), $files, "Gambar {$dir} tidak cocok dengan GuideTopics. Jalankan: npm run guide:shots");
            foreach ($files as $file) {
                $this->assertSame([GuideTopics::SHOT_W, GuideTopics::SHOT_H], array_slice(getimagesize(public_path("images/guide/{$dir}/{$file}.webp")), 0, 2), $file);
            }
        }

        // Kata kunci pencarian hanya untuk topik yang ada
        $this->assertSame([], array_diff(array_keys((new \ReflectionClassConstant(GuideTopics::class, 'KEYWORDS'))->getValue()), $keys));
    }

    public function test_halaman_topik_menampilkan_gambar_sesuai_jenis_usaha(): void
    {
        [$owner] = $this->userOf('retail', 'owner');
        $this->actingAs($owner)->get(route('guide'))->assertOk()
            ->assertSee('Paling sering dicari')
            ->assertSee(route('guide.topic', 'sell'), false);
        $this->actingAs($owner)->get(route('guide.topic', 'sell'))->assertOk()
            ->assertSee('<title>Mencatat penjualan', false)
            ->assertSee('images/guide/toko/jual-cari.webp?v=', false)
            ->assertSee('<strong class="font-bold text-forest-900">Proses Transaksi</strong>', false)
            ->assertSee(route('guide.replay', 'pos'), false)
            ->assertSee(route('guide.topic', 'receipt'), false)     // selanjutnya
            ->assertSee(route('guide.topic', 'nav'), false)         // sebelumnya
            ->assertSee('Masih bingung?');

        [$owner] = $this->userOf('fnb', 'owner');
        $this->actingAs($owner)->get(route('guide.topic', 'sell'))->assertOk()
            ->assertSee('<title>Mencatat pesanan', false)
            ->assertSee('images/guide/warung/kasir-pilih.webp?v=', false)
            ->assertDontSee('images/guide/toko/');
    }

    public function test_topik_yang_bukan_untuk_peran_atau_usahanya_kembali_ke_daftar(): void
    {
        [$kasir] = $this->userOf('retail', 'kasir');
        $this->actingAs($kasir)->get(route('guide.topic', 'reports'))->assertRedirect(route('guide'));
        $this->get(route('guide.topic', 'ngawur'))->assertRedirect(route('guide'));
        $this->get('/lainnya/panduan/Sell-1')->assertNotFound();

        [$owner] = $this->userOf('fnb', 'owner');
        $this->actingAs($owner)->get(route('guide.topic', 'visual'))->assertRedirect(route('guide'));
    }

    public function test_topik_fitur_berbayar_diberi_tanda_tanpa_tautan_ke_halaman_terkunci(): void
    {
        [$owner] = $this->userOf('fnb', 'owner', 'free');
        $this->actingAs($owner)->get(route('guide'))->assertOk()->assertSee('Paket berbayar');
        $this->get(route('guide.topic', 'shopping'))->assertOk()
            ->assertSee('Fitur ini ada di paket berbayar.')
            ->assertSee(route('more.plan'), false)
            ->assertSee('images/guide/warung/belanja-catat.webp', false)   // langkahnya tetap bisa dilihat dulu
            ->assertDontSee('Buka halamannya');

        // Admin tidak bisa membeli paket: diarahkan ke pemilik
        [$admin] = $this->userOf('fnb', 'admin', 'free');
        $this->actingAs($admin)->get(route('guide.topic', 'shopping'))->assertOk()
            ->assertSee('Minta pemilik untuk naik paket.')
            ->assertDontSee('Lihat paket');

        [$owner] = $this->userOf('fnb', 'owner');
        $this->actingAs($owner)->get(route('guide.topic', 'shopping'))->assertOk()
            ->assertDontSee('Fitur ini ada di paket berbayar.')
            ->assertSee('Buka halamannya');
    }

    public function test_kasir_menemukan_panduan_di_panel_akun(): void
    {
        [$kasir] = $this->userOf('retail', 'kasir');
        $this->actingAs($kasir)->get(route('pos'))->assertOk()->assertSee('href="'.route('guide').'"', false);

        [$kasir] = $this->userOf('fnb', 'kasir');
        $this->actingAs($kasir)->get(route('fnb.cashier'))->assertOk()->assertSee('href="'.route('guide').'"', false);
    }

    public function test_panduan_bisa_dicari_dengan_kata_sehari_hari(): void
    {
        [, $toko] = $this->userOf('retail', 'owner');
        $cari = fn ($tenant, string $q) => $this->topics($tenant, 'owner')->filter(fn ($t) => str_contains(GuideTopics::haystack($t), $q))->pluck('key')->all();
        $this->assertSame(['debt'], $cari($toko, 'kasbon'));
        $this->assertSame(['receipt'], $cari($toko, 'nota'));
        $this->assertSame(['void'], $cari($toko, 'refund'));

        [, $warung] = $this->userOf('fnb', 'owner');
        $this->assertSame(['ingredients'], $cari($warung, 'es batu'));
        $this->assertSame(['packaging'], $cari($warung, 'sedotan'));
    }

    public function test_teks_panduan_aman_dan_nama_tombol_ditebalkan(): void
    {
        $this->assertSame('Ketuk <strong class="font-bold text-forest-900">Simpan &amp; cetak</strong> &lt;b&gt;', (string) GuideTopics::html('Ketuk **Simpan & cetak** <b>'));
    }

    public function test_tautan_di_panduan_bisa_dibuka_perannya(): void
    {
        foreach (['retail', 'fnb'] as $type) {
            foreach (['owner', 'admin', 'kasir'] as $role) {
                [$user, $tenant] = $this->userOf($type, $role);
                $routes = [];
                foreach ($this->topics($tenant, $role) as $t) {
                    $this->assertContains($t['tour'], [null, ...Guide::TOURS]);
                    $routes = [...$routes, $t['link']['route'] ?? null, ...array_column($t['steps'], 'route')];
                }
                foreach (array_unique(array_filter($routes)) as $route) {
                    TenantContext::clear();
                    $this->assertSame(200, $this->actingAs($user)->get(route($route))->status(), "{$type} {$role} tidak bisa membuka {$route}");
                }
            }
        }
    }
}
