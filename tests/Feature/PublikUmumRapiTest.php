<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Rapi-rapi halaman publik dan hal umum (QC kelompok terakhir, temuan Rendah):
 * Bantuan (PB-4, PB-5), klaim di halaman depan (PB-10, PB-14 s.d. PB-17), mesin pencari (PB-19),
 * halaman error (PB-20), kata di layar (PB-21), nama untuk pembaca layar (UM-5),
 * dan huruf serta peta yang tidak lagi diambil dari server luar (UM-6).
 */
class PublikUmumRapiTest extends TestCase
{
    use RefreshDatabase;

    /** Laporan milik $user yang sudah dibalas tim kemarin dan belum dibuka. */
    private function dibalasKemarin(Tenant $tenant, User $user, string $status = 'answered'): SupportTicket
    {
        $t = SupportTicket::open($tenant, $user, 'kasir', 'Kasir macet sejak pagi tadi', []);
        $kemarin = now()->subDay()->startOfSecond();
        SupportTicket::withoutGlobalScope('tenant')->whereKey($t->id)->toBase()->update([
            'status' => $status, 'last_admin_reply_at' => $kemarin, 'updated_at' => $kemarin, 'seen_at' => $kemarin->copy()->subHour(),
        ]);

        return $t;
    }

    private function laporan(int $id): SupportTicket
    {
        return SupportTicket::withoutGlobalScope('tenant')->findOrFail($id);
    }

    // ===== PB-4 =====

    public function test_membuka_bantuan_menandai_dibaca_tanpa_menggeser_urutan_di_kotak_masuk_tim(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $t = $this->dibalasKemarin($tenant, $owner);
        $kemarin = $this->laporan($t->id)->updated_at;
        $this->assertSame(1, SupportTicket::unseenFor($owner, $tenant));

        Livewire::actingAs($owner)->test('support.index')->assertOk();

        $sesudah = $this->laporan($t->id);
        $this->assertTrue($sesudah->updated_at->equalTo($kemarin), 'updated_at ikut maju hanya karena halaman dibuka');
        $this->assertSame(0, SupportTicket::unseenFor($owner, $tenant));

        // Dibuka lagi tanpa balasan baru: tidak ada yang ditulis ulang
        $dibaca = $sesudah->seen_at;
        $this->travel(10)->minutes();
        Livewire::actingAs($owner)->test('support.index')->assertOk();
        $this->assertTrue($this->laporan($t->id)->seen_at->equalTo($dibaca));
    }

    // ===== PB-5 =====

    public function test_laporan_selesai_tidak_bisa_dibalas_lewat_panggilan_langsung(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $t = $this->dibalasKemarin($tenant, $owner, 'closed');

        Livewire::actingAs($owner)->test('support.index')
            ->call('replyTo', $t->id, 'Halo, masalahnya muncul lagi')
            ->assertHasErrors('replies.'.$t->id)
            ->assertSee('Laporan ini sudah selesai');

        $this->assertSame('closed', $this->laporan($t->id)->status);
        $this->assertSame(1, $this->laporan($t->id)->messages()->count());
    }

    public function test_balasan_dibatasi_per_jam_dan_laporan_terbuka_tetap_bisa_dibalas(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $t = $this->dibalasKemarin($tenant, $owner);
        RateLimiter::clear('support-reply:'.$owner->id);

        $page = Livewire::actingAs($owner)->test('support.index');
        for ($i = 1; $i <= 20; $i++) {
            $page->call('replyTo', $t->id, "Balasan ke-$i")->assertHasNoErrors();
        }
        $this->assertSame(21, $this->laporan($t->id)->messages()->count());
        $this->assertSame('open', $this->laporan($t->id)->status);

        $page->call('replyTo', $t->id, 'Balasan ke-21')->assertHasErrors('replies.'.$t->id)->assertSee('Sudah 20 balasan dalam satu jam');
        $this->assertSame(21, $this->laporan($t->id)->messages()->count());

        // Batasnya per akun, bukan per usaha: akun lain tidak ikut terkunci
        [$lain, $usahaLain] = $this->makeUserWithTenant('owner');
        $punyaLain = $this->dibalasKemarin($usahaLain, $lain);
        Livewire::actingAs($lain)->test('support.index')->call('replyTo', $punyaLain->id, 'Terima kasih')->assertHasNoErrors();
    }

    // ===== PB-10, PB-14, PB-15, PB-16 =====

    public function test_klaim_halaman_depan_sesuai_isi_aplikasi(): void
    {
        $kasir = config('plans.plans.trial.limits.kasir');
        $admin = config('plans.plans.trial.limits.admin');
        $this->assertFalse(config('plans.plans.trial.features.multi_outlet'), 'Kalau trial sudah termasuk tambah outlet, klaim "semua fitur" boleh kembali');

        $this->get('/')->assertOk()
            // Trial: fitur berbayar untuk satu outlet, bukan "semua fitur"
            ->assertDontSee('Coba gratis<br>semua fitur', false)
            ->assertDontSee('hari semua fitur')
            ->assertSee('Coba gratis<br>fitur berbayar', false)
            ->assertSee("fitur berbayar: 1 outlet, $kasir kasir, $admin admin")
            // Toko tidak punya tombol pesan lewat WhatsApp ke supplier
            ->assertDontSee('Pesan ke supplier lewat WhatsApp')
            // Kasir darurat toko sudah ada
            ->assertDontSee('Mode offline untuk Toko menyusul')
            ->assertSee('kasir darurat')
            // Form daftar meminta nama, email, dan kata sandi
            ->assertDontSee('Cuma butuh email')
            ->assertSee('Cukup isi nama, email, dan kata sandi.');

        $this->get(route('legal.terms'))->assertOk()
            ->assertDontSee('masa coba gratis dengan semua fitur')
            ->assertSee("paling banyak $kasir akun kasir dan $admin akun admin");
    }

    public function test_kartu_tetap_jalan_offline_di_halaman_depan_juga_untuk_toko(): void
    {
        $html = $this->get('/')->getContent();
        preg_match("/\['for' => \[([^\]]*)\], 'icon' => 'wifi-off'/", File::get(resource_path('views/welcome.blade.php')), $m);

        $this->assertSame("'toko', 'warung'", $m[1] ?? null);
        $this->assertStringContainsString('di toko berganti ke kasir darurat', $html);
    }

    // ===== PB-17 =====

    public function test_harga_perkenalan_di_kartu_satu_harga_menyebut_sampai_kapan(): void
    {
        $this->withActivePromo();
        $normal = number_format(config('plans.plans.lengkap.price'), 0, ',', '.');
        $this->get('/')->assertOk()->assertSee('data-beda-promo', false)->assertSee("Harga normal Rp $normal.");

        config(['plans.plans.lengkap.promo.until' => now()->subDay()->toDateString()]);
        $this->get('/')->assertOk()->assertDontSee('data-beda-promo', false);
    }

    // ===== PB-19 =====

    public function test_halaman_depan_lengkap_untuk_dibagikan_dan_mesin_pencari(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="canonical" href="'.url('/').'">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.asset('images/og-tosellba.jpg').'">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        $this->assertStringNotContainsString('name="robots"', $html);

        [$w, $h] = getimagesize(public_path('images/og-tosellba.jpg'));
        $this->assertSame([1200, 630], [$w, $h]);
    }

    public function test_hanya_halaman_publik_yang_boleh_diindeks(): void
    {
        foreach ([route('login'), route('register'), route('legal.terms'), route('legal.privacy')] as $url) {
            $this->assertStringNotContainsString('noindex', $this->get($url)->assertOk()->getContent(), $url);
        }

        // Link bertoken dan halaman di balik login tidak boleh ikut terindeks
        $this->get(route('testimonial.submit', 'token-yang-tersebar'))->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get(route('password.request'))->assertOk()->assertSee('noindex, nofollow', false);

        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('noindex, nofollow', false);
    }

    public function test_peta_situs_hanya_memuat_halaman_publik(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

        $loc = simplexml_load_string($xml)->url;
        $this->assertCount(5, $loc);
        foreach (['welcome', 'register', 'login', 'legal.terms', 'legal.privacy'] as $name) {
            $this->assertStringContainsString('<loc>'.route($name).'</loc>', $xml);
        }
        $this->assertStringNotContainsString('testimoni', $xml);
        $this->assertStringNotContainsString('admin', $xml);
    }

    // ===== PB-20 =====

    public function test_halaman_error_mengembalikan_pengguna_ke_aplikasinya(): void
    {
        config(['app.debug' => false]);
        $utama = fn (string $url) => 'href="'.$url.'" class="btn btn-primary">Ke Beranda';

        // Belum masuk: ke halaman depan, tanpa tautan Bantuan (halaman itu butuh login)
        $this->get('/halaman-yang-tidak-ada')->assertNotFound()
            ->assertSee($utama(url('/')), false)->assertSee('Hubungi tim Tosellba.')->assertDontSee('data-error-help', false);

        // Sudah masuk: ke Beranda aplikasi, dan ada jalan ke Bantuan
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get('/lainnya/pengaturan')->assertForbidden()
            ->assertSee($utama(route('dashboard')), false)
            ->assertSee('<a href="'.route('support').'" data-error-help>Buka halaman Bantuan</a>', false);

        // Error 500 tidak boleh menambah query: cukup pengguna yang sudah dikenali permintaan ini
        Route::get('/_uji-500', fn () => throw new \RuntimeException('rusak'));
        $this->actingAs($kasir)->get('/_uji-500')->assertStatus(500)
            ->assertSee('href="'.route('dashboard').'" class="btn btn-ghost">Ke Beranda', false);
    }

    public function test_halaman_error_di_panel_admin_tidak_mengarah_ke_aplikasi_toko(): void
    {
        config(['app.debug' => false]);
        Route::get('/admin/_uji-419', fn () => abort(419));
        Route::get('/admin/_uji-403', fn () => abort(403));
        Route::get('/_uji-419', fn () => abort(419));

        $this->get('/admin/_uji-419')->assertStatus(419)->assertSee('href="'.route('admin.login').'" class="btn btn-ghost">Masuk lagi', false);
        $this->get('/_uji-419')->assertStatus(419)->assertSee('href="'.route('login').'" class="btn btn-ghost">Masuk lagi', false);

        // Admin yang belum masuk diarahkan ke halaman masuk panel, yang sudah masuk ke dasbor panel
        $this->get('/admin/_uji-403')->assertForbidden()->assertSee('href="'.route('admin.login').'" class="btn btn-primary">Ke Beranda', false);

        // Masuk sebagai pengguna toko bukan berarti masuk ke panel: akunnya terpisah
        [$pemilik] = $this->makeUserWithTenant('owner');
        $this->actingAs($pemilik)->get('/admin/_uji-403')->assertForbidden()
            ->assertSee('href="'.route('admin.login').'" class="btn btn-primary">Ke Beranda', false)
            ->assertDontSee('data-error-help', false);

        $admin = Admin::create(['name' => 'Tim Tosellba', 'email' => 'tim@tosellba.test', 'password' => 'rahasia-panjang']);
        $this->actingAs($admin, 'admin')->get('/admin/_uji-403')->assertForbidden()
            ->assertSee('href="'.route('admin.dashboard').'" class="btn btn-primary">Ke Beranda', false)
            ->assertDontSee('data-error-help', false);
    }

    // ===== PB-21 =====

    public function test_tombol_halaman_depan_untuk_yang_sudah_masuk_tidak_menyebut_toko(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);

        $this->actingAs($owner)->get('/')->assertOk()->assertSee('Buka aplikasi')->assertDontSee('Buka Toko');
    }

    public function test_pesan_ulangi_panduan_mengikuti_peran_dan_jenis_usaha(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->post(route('guide.reset'))
            ->assertSessionHas('toast.message', 'Panduan akan muncul lagi di Beranda dan layar kasir');

        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->post(route('guide.reset'))
            ->assertSessionHas('toast.message', 'Panduan akan muncul lagi di Beranda, layar kasir, dan halaman barang');

        [$warung, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($warung)->post(route('guide.reset'))
            ->assertSessionHas('toast.message', 'Panduan akan muncul lagi di Beranda, layar kasir, dan halaman menu');
    }

    // ===== UM-5 =====

    public function test_tidak_ada_tombol_ikon_tanpa_nama_untuk_pembaca_layar(): void
    {
        $tanpaNama = [];
        foreach ($this->views() as $path => $html) {
            preg_match_all('/<(button|a)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/\1>/s', $html, $tags, PREG_SET_ORDER);
            $this->assertSame(PREG_NO_ERROR, preg_last_error(), $path);

            foreach ($tags as [$all, $tag, $attrs, $inner]) {
                if (preg_match('/(aria-label|aria-labelledby|title)\s*=|x-text|x-html/', $attrs)) {
                    continue;
                }
                // Isi yang tersisa setelah ikon dibuang: kalau kosong, pembaca layar hanya menyebut "tombol"
                $text = preg_replace(['/<svg.*?<\/svg>/s', '/<x-icon[^>]*\/>/', '/\{\{--.*?--\}\}/s'], '', $inner);
                if (preg_match('/x-text|x-html|\{\{|\{!!|\$slot|alt="[^"]/', $text) || trim(strip_tags($text)) !== '') {
                    continue;
                }
                $tanpaNama[] = $path.': <'.$tag.mb_substr(preg_replace('/\s+/', ' ', $attrs), 0, 90).'>';
            }
        }

        $this->assertSame([], $tanpaNama);
    }

    public function test_tombol_kembali_dan_kotak_cari_punya_nama(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);

        $this->get(route('customers'))->assertOk()->assertSee('aria-label="Kembali"', false)->assertSee('aria-label="Cari pelanggan"', false);
        $this->get(route('suppliers'))->assertOk()->assertSee('aria-label="Kembali"', false)->assertSee('aria-label="Cari supplier"', false);
        // Kotak cari kasir biasa (kasir darurat punya kotaknya sendiri dengan nama yang sama)
        $this->assertMatchesRegularExpression(
            '/<input aria-label="Cari atau scan barang" type="text"\s+wire:model\.live\.debounce\.200ms="search"/',
            $this->get(route('pos'))->assertOk()->getContent()
        );
    }

    // ===== UM-6 =====

    public function test_huruf_dan_peta_tidak_diambil_dari_server_luar(): void
    {
        foreach ($this->views() as $path => $html) {
            foreach (['fonts.googleapis.com', 'fonts.gstatic.com', 'unpkg.com', 'cdn.jsdelivr.net', 'cdnjs.cloudflare.com'] as $host) {
                $this->assertStringNotContainsString($host, $html, "$path masih memuat aset dari $host");
            }
        }

        // Yang benar-benar dipakai browser adalah hasil build, jadi itu juga dicek (lupa `npm run build` ketahuan di sini)
        foreach (array_merge(File::glob(resource_path('js/*.js')), File::glob(public_path('build/assets/*.js')), [public_path('sw.js')]) as $js) {
            $this->assertStringNotContainsString('unpkg.com', File::get($js), basename($js));
            $this->assertStringNotContainsString('fonts.googleapis.com', File::get($js), basename($js));
        }

        foreach (['fonts/plus-jakarta-sans-v12-latin.woff2', 'fonts/plus-jakarta-sans-v12-latin-ext.woff2', 'fonts/OFL.txt',
            'vendor/leaflet/leaflet.css', 'vendor/leaflet/LICENSE', 'vendor/leaflet/images/layers.png', 'vendor/leaflet/images/marker-icon.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
        // Leaflet 1.9.4 asli: sidik jarinya sama dengan yang dulu dipasang sebagai pengaman saat masih dari CDN
        $this->assertSame('20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=', base64_encode(hash_file('sha256', public_path('vendor/leaflet/leaflet.js'), true)));
        $this->assertSame('wOF2', substr(File::get(public_path('fonts/plus-jakarta-sans-v12-latin.woff2')), 0, 4));
    }

    public function test_setiap_jenis_halaman_memuat_huruf_dari_aplikasi_sendiri(): void
    {
        $huruf = asset('fonts/plus-jakarta-sans-v12-latin.woff2');
        [$owner] = $this->makeUserWithTenant('owner');

        $this->assertStringContainsString($huruf, $this->get('/')->getContent(), 'halaman depan');
        $this->assertStringContainsString($huruf, $this->get(route('login'))->getContent(), 'halaman masuk');
        $this->assertStringContainsString($huruf, $this->get(route('legal.privacy'))->getContent(), 'halaman legal');
        $this->assertStringContainsString($huruf, $this->get('/halaman-yang-tidak-ada')->getContent(), 'halaman error');
        $this->assertStringContainsString($huruf, $this->actingAs($owner)->get(route('dashboard'))->getContent(), 'aplikasi');
        $kasir = $this->actingAs($owner)->get(route('pos'))->getContent();
        $this->assertStringContainsString($huruf, $kasir, 'kasir');
        // Layout sudah memasangnya, jadi halaman di dalamnya tidak perlu memasang lagi
        $this->assertSame(1, substr_count($kasir, 'rel="preload" href="'.$huruf.'"'), 'huruf dipasang dua kali di kasir');
    }

    // ===== UM-4 =====

    public function test_readme_menjelaskan_aplikasi_ini_bukan_bawaan_laravel(): void
    {
        $readme = File::get(base_path('README.md'));

        $this->assertStringNotContainsString('About Laravel', $readme);
        $this->assertStringContainsString('php artisan migrate', $readme);
        $this->assertStringContainsString('schedule:run', $readme);
    }

    /** @return array<string, string> isi semua view, per path relatif */
    private function views(): array
    {
        $views = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $views[$file->getRelativePathname()] = $file->getContents();
            }
        }

        return $views;
    }
}
