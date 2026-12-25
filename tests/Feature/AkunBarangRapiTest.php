<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockOpname;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\SaleService;
use App\Services\StockDocumentService;
use App\Support\SalesReport;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** QC Rendah kelompok 6: akun, barang & opname, struk, dan laporan. */
class AkunBarangRapiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tenant $tenant;

    private function usaha(string $type = 'retail', string $plan = 'lengkap', string $role = 'owner'): void
    {
        [$this->user, $this->tenant] = $this->makeUserWithTenant($role, $type === 'fnb' ? 'Warung Rapi' : 'Toko Rapi');
        $this->tenant->update(['business_type' => $type, 'subscription_plan' => $plan, 'subscription_status' => 'active', 'subscription_ends_at' => $plan === 'gratis' ? null : now()->addMonth()]);
        $this->tenant = $this->tenant->fresh();
        TenantContext::set($this->tenant, $role);
        $this->actingAs($this->user);
    }

    private function barang(string $name, array $attr = []): Product
    {
        return Product::create($attr + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 4000, 'selling_price' => 5000, 'stock' => 10, 'min_stock' => 2]);
    }

    private function jual(int $total, array $attr = []): Sale
    {
        $sale = Sale::create(['invoice_number' => 'INV-'.uniqid(), 'user_id' => $this->user->id, 'total_amount' => $total, 'paid_amount' => $total, 'change_amount' => 0, 'payment_method' => 'tunai']);
        SaleItem::create(['sale_id' => $sale->id, 'product_id' => null, 'product_name' => 'Contoh', 'unit' => 'pcs', 'quantity' => 1, 'purchase_price' => 0, 'selling_price' => $total, 'subtotal' => $total]);
        if ($attr) {
            $sale->forceFill($attr)->save();
        }

        return $sale->fresh();
    }

    private function daftar(string $email)
    {
        auth()->logout();

        return Livewire::test('auth.register')->set('name', 'Orang Baru')->set('email', $email)->set('password', 'password')->call('submit');
    }

    // ---------- AK-7: email terdaftar tidak bisa ditebak ----------

    public function test_form_daftar_berhenti_menjawab_email_sudah_dipakai_setelah_sepuluh_kali(): void
    {
        RateLimiter::clear('register-taken|127.0.0.1');
        RateLimiter::clear('register|127.0.0.1');
        User::create(['name' => 'Pemilik Lama', 'email' => 'ada@x.test', 'password' => 'password']);

        foreach (range(1, 10) as $i) {
            $this->assertStringContainsString('sudah', $this->daftar('ada@x.test')->errors()->first('email'), "percobaan ke-$i");
        }

        // Ke-11: email terdaftar dan email baru dijawab sama, jadi tidak ada lagi yang bisa disimpulkan
        $taken = $this->daftar('ada@x.test')->errors()->first('email');
        $fresh = $this->daftar('baru@x.test')->errors()->first('email');
        $this->assertStringContainsString('Terlalu banyak percobaan dari jaringan ini', $taken);
        $this->assertSame($taken, $fresh);
        $this->assertDatabaseMissing('users', ['email' => 'baru@x.test']);
    }

    public function test_email_baru_tidak_menghabiskan_jatah_tebakan(): void
    {
        RateLimiter::clear('register-taken|127.0.0.1');
        RateLimiter::clear('register|127.0.0.1');

        foreach (range(1, 12) as $i) {
            $this->daftar("peserta{$i}@x.test")->assertHasNoErrors();
        }
        $this->assertSame(12, User::count());
    }

    public function test_lupa_sandi_menjawab_sama_walau_email_gagal_dikirim(): void
    {
        $this->withoutDefer();
        User::create(['name' => 'A', 'email' => 'ada@x.test', 'password' => 'password']);
        Password::shouldReceive('sendResetLink')->twice()->andThrow(new \RuntimeException('server email mati'));

        $known = Livewire::test('auth.forgot-password')->set('email', 'ada@x.test')->call('submit')->assertHasNoErrors()->get('status');
        $unknown = Livewire::test('auth.forgot-password')->set('email', 'tidak-ada@x.test')->call('submit')->assertHasNoErrors()->get('status');

        $this->assertSame($known, $unknown);
        $this->assertStringContainsString('Cek folder spam', $known);
    }

    public function test_email_lupa_sandi_dikirim_setelah_jawaban(): void
    {
        Notification::fake();
        $user = User::create(['name' => 'A', 'email' => 'ada@x.test', 'password' => 'password']);

        Livewire::test('auth.forgot-password')->set('email', 'ada@x.test')->call('submit')->assertSet('status', fn ($s) => str_contains($s, 'Jika email terdaftar'));

        // Belum terkirim saat jawaban dibuat: lama menunggu tidak membedakan email terdaftar dan tidak
        Notification::assertNothingSent();
        $this->assertCount(1, app(DeferredCallbackCollection::class));
        app(DeferredCallbackCollection::class)->invoke();
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    // ---------- AK-10: kata yang seragam ----------

    public function test_pembuatan_usaha_memakai_kata_warung(): void
    {
        $user = User::create(['name' => 'Bu Sari', 'email' => 'sari@x.test', 'password' => 'password', 'email_verified_at' => now()]);
        $this->actingAs($user);

        Livewire::test('onboarding.create-store')->set('businessType', 'fnb')->set('step', 3)
            ->assertSee('Buat Warung Saya')->assertDontSee('Buat Toko Saya')
            ->assertSee('Mie Ayam')->assertDontSee('Indomie');
        Livewire::test('onboarding.create-store')->set('businessType', 'retail')->set('step', 3)
            ->assertSee('Buat Toko Saya')->assertSee('Indomie');
    }

    public function test_judul_dan_menu_memakai_satu_nama(): void
    {
        $this->usaha('fnb');

        $this->get(route('more.settings'))->assertOk()
            ->assertSee('<title>Pengaturan Warung', false)
            // Sidebar: nama yang sama dengan judul halamannya, jadi pencarian menu "pengaturan" menemukannya
            ->assertSee('Pengaturan warung')->assertDontSee('Profil warung')
            ->assertSee('Metode pembayaran')->assertDontSee('Metode bayar')
            ->assertSee('Tampilan struk &amp; invoice', false);
        $this->get(route('products.create'))->assertSee('<title>Tambah Menu', false);
        $this->get(route('products.import'))->assertSee('<title>Import Menu', false);

        auth()->logout();
        $this->get(route('password.request'))->assertSee('<title>Lupa Kata Sandi', false)->assertDontSee('Lupa Password');
    }

    public function test_jatah_kasir_terlihat_sebelum_form_diisi(): void
    {
        $this->usaha('retail', $this->restrictedPlan());   // kasir 2, admin 1
        foreach (['Ani', 'Budi'] as $name) {
            $staff = User::create(['name' => $name, 'email' => strtolower($name).'@x.test', 'password' => 'password']);
            TenantUser::create(['tenant_id' => $this->tenant->id, 'user_id' => $staff->id, 'role' => 'kasir']);
        }

        Livewire::test('more.users')->set('showAdd', true)
            ->assertSee('2 dari 2 terpakai')->assertSee('0 dari 1 terpakai')
            ->assertSeeHtml('data-seat-full')->assertSee('Batas kasir Paket Terbatas adalah 2')
            ->set('role', 'admin')->assertDontSeeHtml('data-seat-full');
    }

    public function test_pemilik_disebut_pemilik(): void
    {
        $this->usaha();
        $owner = TenantUser::where('tenant_id', $this->tenant->id)->where('user_id', $this->user->id)->first();

        // Satu kata di lencana, pesan, dan kalimat lain: pemilik
        Livewire::test('more.users')->assertSee('Pemilik')->assertDontSee('Owner')->call('remove', $owner->id)
            ->assertDispatched('toast', message: 'Pemilik tidak bisa dihapus');
        $this->assertSame(['owner' => 'Pemilik', 'admin' => 'Admin Toko', 'kasir' => 'Kasir'], TenantUser::ROLE_LABELS);
    }

    // ---------- AK-12: layanan peta tidak menjawab ----------

    public function test_peta_yang_tidak_menjawab_memberi_pesan_yang_bisa_dibaca(): void
    {
        $this->usaha();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->getJson(route('geo.search', ['q' => 'Jalan Mawar']))->assertStatus(503)
            ->assertJson(['message' => 'Layanan peta sedang sibuk, coba lagi sebentar.']);
        $this->getJson(route('geo.reverse', ['lat' => -6.2, 'lng' => 106.8]))->assertStatus(503)
            ->assertJson(['message' => 'Alamat untuk titik ini belum bisa diambil.']);
    }

    // ---------- BR-17: kata-kata di barang, pembelian, opname ----------

    public function test_form_menu_warung_tidak_menyebut_barang(): void
    {
        $this->usaha('fnb');

        $page = Livewire::test('products.form')->set('name', '')->call('save')->assertHasErrors('name');
        $this->assertStringContainsString('Nama menu', $page->errors()->first('name'));
        $page->set('has_expiry', true)->assertSee('Tanggal kedaluwarsa')->assertSee('Punya tanggal kedaluwarsa')
            ->assertDontSee('expired')->assertDontSee('kadaluarsa')
            ->assertSee('Matikan untuk menu yang dibuat saat dipesan');
    }

    public function test_form_barang_toko_tidak_menyebut_menu(): void
    {
        $this->usaha();

        Livewire::test('products.form')->assertSee('Matikan untuk jasa atau barang yang stoknya tidak dicatat')
            ->assertDontSee('menu yang dibuat saat dipesan');
    }

    public function test_dokumen_yang_sudah_diposting_berlabel_diposting(): void
    {
        $this->usaha();
        Purchase::create(['reference_number' => 'PO-1', 'user_id' => $this->user->id, 'total_amount' => 10000, 'status' => 'posted', 'posted_at' => now()]);

        $this->assertSame('Diposting', StockDocumentService::LABELS['posted']);
        Livewire::test('purchases.index')->assertSee('Diposting')->assertDontSee('Tersimpan');
    }

    public function test_lencana_kategori_menghitung_semua_menu_bukan_yang_dimuat_saja(): void
    {
        $this->usaha('fnb');
        $minuman = Category::create(['name' => 'Minuman']);
        foreach (range(1, 25) as $i) {
            $this->barang(sprintf('Es %02d', $i), ['category_id' => $minuman->id, 'track_stock' => false]);
        }
        $this->barang('Kerupuk', ['track_stock' => false]);

        // Layar memuat 20 menu pertama; lencananya tetap 25
        Livewire::test('products.index')->assertSee('25 menu')->assertDontSee('20 menu')->assertSee('Es 20')->assertDontSee('Es 21');
    }

    public function test_muat_semua_hanya_barang_yang_stoknya_dihitung_dan_menyebut_jumlah_sebenarnya(): void
    {
        $this->usaha();
        $kopi = $this->barang('Kopi');
        $gula = $this->barang('Gula');
        $jasa = $this->barang('Jasa Antar', ['track_stock' => false]);
        $this->barang('Teh Lama', ['is_active' => false]);

        $page = Livewire::test('opname.create')->call('addProduct', $kopi->id)->call('addAll')
            ->assertDispatched('toast', message: '1 barang dimuat. Isi jumlah fisiknya satu per satu.');
        $this->assertEqualsCanonicalizing([$kopi->id, $gula->id], array_column($page->get('items'), 'product_id'));

        $page->call('addAll')->assertDispatched('toast', message: 'Semua barang aktif sudah ada di daftar');
        $this->assertCount(2, $page->get('items'));

        // Barang tanpa hitung stok tetap bisa ditambahkan sendiri
        $page->call('addProduct', $jasa->id);
        $this->assertCount(3, $page->get('items'));
    }

    // ---------- BR-23: opname, yang belum dihitung kelihatan ----------

    public function test_baris_opname_kosong_sampai_diisi_dan_yang_kosong_tidak_mengubah_stok(): void
    {
        $this->usaha();
        $kopi = $this->barang('Kopi', ['stock' => 10]);
        $gula = $this->barang('Gula', ['stock' => 5]);

        $page = Livewire::test('opname.create')->call('addProduct', $kopi->id)->call('addProduct', $gula->id)
            ->assertSet('items.0.counted', false)->assertSet('items.1.counted', false)
            ->assertSeeHtml('data-state="todo"')->assertSeeHtml('placeholder="isi"')->assertSee('belum dihitung')
            ->call('setActual', 0, 7)
            ->assertSet('items.0.counted', true)->assertSet('items.0.actual', 7)->assertSet('items.1.counted', false);
        $first = Livewire::test('opname.create')->call('addProduct', $kopi->id)->html();
        $this->assertMatchesRegularExpression('/value=""[^>]*placeholder="isi"/s', $first, 'kotak jumlah fisik kosong sampai diisi');

        // Gula terjual 2 sebelum opname diposting: karena belum dihitung, stoknya tidak disetel balik ke 5
        $gula->update(['stock' => 3]);
        $page->call('save', 'post');

        $this->assertSame(7, $kopi->fresh()->stock);
        $this->assertSame(3, $gula->fresh()->stock);
        $doc = StockOpname::with('items')->first();
        $this->assertSame('posted', $doc->status);
        $this->assertSame([true, false], $doc->items->sortBy('id')->pluck('counted')->all());
        $this->assertSame(0, (int) $doc->items->firstWhere('product_id', $gula->id)->difference);

        Livewire::test('opname.show', ['id' => $doc->id])->assertSeeHtml('data-uncounted')
            ->assertSee('1 barang belum dihitung. Stoknya tidak diubah oleh opname ini.')->assertSee('Fisik: belum dihitung');
    }

    public function test_mengisi_jumlah_fisik_tidak_mengirim_ulang_halaman(): void
    {
        $this->usaha();
        $kopi = $this->barang('Kopi');

        $page = Livewire::test('opname.create')->call('addProduct', $kopi->id);
        $this->assertArrayHasKey('html', $page->effects);

        $page->call('setActual', 0, '12');
        $this->assertArrayNotHasKey('html', $page->effects);
        $page->assertSet('items.0.actual', 12);
    }

    public function test_opname_tanpa_satu_pun_hitungan_tidak_bisa_diposting(): void
    {
        $this->usaha();
        $kopi = $this->barang('Kopi', ['stock' => 10]);

        $page = Livewire::test('opname.create')->call('addProduct', $kopi->id)->call('save', 'post')
            ->assertDispatched('toast', message: 'Belum ada barang yang dihitung. Isi jumlah fisiknya dulu.')->assertNoRedirect();
        $this->assertSame(0, StockOpname::count());

        // Draft boleh disimpan kosong; tanda "belum dihitung" ikut tersimpan
        $page->call('save', 'draft');
        $doc = StockOpname::first();
        $this->assertSame('draft', $doc->status);
        Livewire::test('opname.create', ['id' => $doc->id])->assertSet('items.0.counted', false)->assertSet('items.0.actual', 10);

        Livewire::test('opname.show', ['id' => $doc->id])->assertSee('Kalau diposting sekarang, stoknya tidak diubah.')
            ->call('post')->assertDispatched('toast', type: 'warning');
        $this->assertSame('draft', $doc->fresh()->status);
    }

    public function test_dikosongkan_lagi_berarti_belum_dihitung(): void
    {
        $this->usaha();
        $kopi = $this->barang('Kopi', ['stock' => 10]);
        $gula = $this->barang('Gula', ['stock' => 5]);

        Livewire::test('opname.create')->call('addProduct', $kopi->id)->call('addProduct', $gula->id)
            ->call('setActual', 0, 4)->call('setActual', 0, '')->call('setActual', 1, 5)
            ->assertSet('items.0.counted', false)->assertSet('items.0.actual', 10)->assertSet('items.1.counted', true)
            ->call('save', 'post');

        // Kopi dikosongkan lagi: tidak dianggap nol. Gula dihitung dan cocok.
        $this->assertSame(10, $kopi->fresh()->stock);
        $this->assertSame(5, $gula->fresh()->stock);
    }

    public function test_baris_belum_dihitung_tidak_mengubah_stok_walau_selisihnya_tersimpan(): void
    {
        $this->usaha();
        $kopi = $this->barang('Kopi', ['stock' => 10]);
        $doc = StockOpname::create(['reference_number' => 'SO-UJI', 'user_id' => $this->user->id, 'status' => 'draft']);
        $doc->items()->create(['product_id' => $kopi->id, 'product_name' => 'Kopi', 'expected_stock' => 10, 'actual_stock' => 0, 'difference' => -10, 'counted' => false]);
        $doc->items()->create(['product_id' => $this->barang('Gula', ['stock' => 5])->id, 'product_name' => 'Gula', 'expected_stock' => 5, 'actual_stock' => 6, 'difference' => 1]);

        $this->assertTrue(app(StockDocumentService::class)->postOpname($doc));
        $this->assertSame(10, $kopi->fresh()->stock);
        $this->assertSame(6, Product::where('name', 'Gula')->value('stock'));
    }

    public function test_barang_yang_sudah_di_daftar_dibawa_ke_barisnya(): void
    {
        $this->usaha();
        $kopi = $this->barang('Kopi Sachet', ['barcode' => '899123']);

        $page = Livewire::test('opname.create')->call('addProduct', $kopi->id)->assertDispatched('opname-jump', id: $kopi->id)
            ->call('setActual', 0, 8);

        // Mencari dan scan dijawab sebagai data: daftar opname tidak dikirim ulang
        $page->call('find', 'kopi');
        $this->assertSame([['id' => $kopi->id, 'name' => 'Kopi Sachet', 'stock' => 10, 'unit' => 'pcs', 'active' => true]], $page->effects['returns'][0]);
        $this->assertArrayNotHasKey('html', $page->effects);
        // Barcode yang persis cocok menang, walau angkanya juga ada di nama barang lain dan hasil scan membawa spasi
        $this->barang('Paket 899123 isi 10');
        $page->call('pick', ' 899123 ');
        $this->assertSame($kopi->id, $page->effects['returns'][0]);
        $this->assertArrayNotHasKey('html', $page->effects);

        // Scan ulang: tidak menambah baris, tidak menghapus hitungan, tidak mengirim ulang daftar
        $page->call('addProduct', $kopi->id)->assertDispatched('opname-jump', id: $kopi->id);
        $this->assertArrayNotHasKey('html', $page->effects);
        $this->assertCount(1, $page->get('items'));
        $page->assertSet('items.0.actual', 8)->assertSet('items.0.counted', true);
    }

    // ---------- BR-25: cari barang dengan barcode ----------

    public function test_daftar_barang_bisa_dicari_dengan_barcode(): void
    {
        $this->usaha();
        $this->barang('Gula Pasir', ['barcode' => '8990001']);
        $this->barang('Teh Celup', ['barcode' => '8990002']);

        Livewire::test('products.index')->assertSeeHtml('placeholder="Cari nama atau barcode…"')
            ->set('search', '8990001')->assertSee('Gula Pasir')->assertDontSee('Teh Celup')
            ->set('search', ' 8990002 ')->assertSee('Teh Celup')->assertDontSee('Gula Pasir')
            // Sepotong barcode tidak dianggap cocok: angka pendek akan memunculkan terlalu banyak barang
            ->set('search', '8990')->assertDontSee('Gula Pasir')->assertDontSee('Teh Celup')
            ->set('search', 'gula')->assertSee('Gula Pasir');
    }

    public function test_kotak_cari_menu_warung_tidak_menyebut_barcode(): void
    {
        $this->usaha('fnb');

        Livewire::test('products.index')->assertSeeHtml('placeholder="Cari nama menu…"')->assertDontSee('barcode');
    }

    // ---------- SP-4: satu kunci paket untuk struk, gambar struk, dan invoice ----------

    public function test_kunci_cetak_struk_menutup_gambar_struk_dan_invoice_juga(): void
    {
        $plan = $this->restrictedPlan();
        config(["plans.plans.$plan.features.print_receipt" => false]);
        $this->usaha('retail', $plan);
        $sale = $this->jual(15000);

        foreach (['sales.receipt', 'sales.receipt.image', 'sales.invoice'] as $route) {
            $this->get(route($route, $sale->id))->assertForbidden();
        }
        Livewire::test('sales.detail', ['id' => $sale->id])
            ->assertDontSeeHtml(route('sales.receipt.image', $sale->id))
            ->assertDontSeeHtml(route('sales.invoice', $sale->id))
            ->assertDontSeeHtml('href="'.route('sales.receipt', $sale->id).'"')
            ->assertSee('WA');
    }

    public function test_paket_dengan_cetak_struk_tetap_membuka_ketiganya(): void
    {
        $this->usaha();
        $sale = $this->jual(15000);

        $this->get(route('sales.receipt', $sale->id))->assertOk();
        $this->get(route('sales.invoice', $sale->id))->assertOk();
        Livewire::test('sales.detail', ['id' => $sale->id])
            ->assertSeeHtml(route('sales.receipt.image', $sale->id))->assertSeeHtml(route('sales.invoice', $sale->id));
        $this->assertSame('Cetak struk & invoice', config('plans.features.print_receipt'));
    }

    // ---------- SP-18: hal kecil di pembayaran dan pelanggan ----------

    public function test_gambar_qris_hanya_jpg_png_webp(): void
    {
        Storage::fake('public');
        $this->usaha();

        Livewire::test('more.payments')->assertSee('JPG, PNG, atau WebP, maks. 2 MB')
            ->set('qrisPhoto', UploadedFile::fake()->image('qris.gif', 300, 300))->assertHasErrors('qrisPhoto');
        $this->assertNull($this->tenant->fresh()->qris_image_path);
    }

    public function test_inisial_nama_berhuruf_bukan_ascii_tidak_rusak(): void
    {
        $this->usaha();
        Customer::create(['name' => 'Édi Santoso', 'phone' => '0812']);

        $html = Livewire::test('customers.index')->html();
        $this->assertTrue(mb_check_encoding($html, 'UTF-8'));
        $this->assertMatchesRegularExpression('/>\s*É\s*</u', $html);
    }

    // ---------- LP-15: hal kecil di Laporan dan Beranda ----------

    public function test_rata_rata_per_transaksi_sama_di_laporan_beranda_dan_unduhan(): void
    {
        $this->usaha();
        $this->jual(10000);
        $this->jual(10003);

        // 20.003 / 2 = 10.001,5 → 10.002 di semua tempat (angka yang tidak muncul di baris transaksi mana pun)
        $this->assertSame(10002, SalesReport::build(now()->startOfDay(), now()->endOfDay())['average']);
        $this->assertSame(10002, Livewire::test('dashboard.index')->viewData('avgTx'));
        Livewire::test('reports.index')->assertSee('Rp 10.002');
    }

    public function test_rentang_unduhan_paling_lama_366_hari_kalender(): void
    {
        [$from, $to] = SalesReport::range('custom', '2024-01-01', '2026-12-25');
        $this->assertSame('2026-12-25', $to->toDateString());
        $this->assertSame('2025-12-25', $from->toDateString());   // 366 hari termasuk hari terakhir
        $this->assertSame(366, (int) $from->diffInDays($to->copy()->startOfDay()) + 1);

        // Tepat 366 hari tidak dipotong
        [$from] = SalesReport::range('custom', '2025-12-25', '2026-12-25');
        $this->assertSame('2025-12-25', $from->toDateString());
        // Dibalik pun sama
        [$from, $to] = SalesReport::range('custom', '2026-12-25', '2024-01-01');
        $this->assertSame(['2025-12-25', '2026-12-25'], [$from->toDateString(), $to->toDateString()]);

        $this->usaha();
        Livewire::test('reports.index')->assertSeeHtml('data-range-note')->assertSee('Sekali unduh paling lama 366 hari.');
    }

    public function test_pita_batas_riwayat_menyebut_nama_paket_dan_bukan_tautan_kosong_untuk_admin(): void
    {
        $this->travelTo('2026-12-25 10:00:00');
        config(['plans.plans.gratis.name' => 'Hemat']);
        $this->usaha('retail', 'gratis');

        Livewire::test('reports.index')->set('range', 'last_month')
            ->assertSee('Paket Hemat menampilkan laporan mulai')->assertDontSee('Paket Gratis')
            ->assertSeeHtml('<a href="'.e(route('more.plan', ['fitur' => 'history_days'])).'"')
            ->assertDontSee('Paket diganti oleh pemilik.');

        TenantContext::set($this->tenant, 'admin');
        Livewire::test('reports.index')->set('range', 'last_month')
            ->assertSeeHtml('<div data-history-band')->assertSee('Paket diganti oleh pemilik.')
            ->assertDontSeeHtml('href="#"');
    }

    public function test_lencana_transaksi_di_laporan_hanya_yang_selesai(): void
    {
        $this->usaha();
        $this->jual(10000);
        $this->jual(20000);
        $this->jual(5000, ['status' => Sale::STATUS_VOID]);
        $this->jual(7000, ['status' => Sale::STATUS_OPEN, 'paid_at' => null, 'paid_amount' => 0]);

        $page = Livewire::test('reports.index');
        $this->assertSame(2, $page->viewData('count'));
        $this->assertMatchesRegularExpression('/data-trx-count[^>]*>2</', $page->html());
        $page->assertSee('1 belum dibayar · 1 dibatalkan (tidak dihitung)');
    }

    public function test_beranda_menghitung_semua_yang_perlu_perhatian_dan_menandai_tagihan_belum_bayar(): void
    {
        $this->usaha();
        foreach (range(1, 9) as $i) {
            $this->barang("Menipis $i", ['stock' => 1, 'min_stock' => 5]);
        }
        foreach (range(1, 4) as $i) {
            $this->barang("Habis $i", ['stock' => 0, 'min_stock' => 5]);
        }
        $this->jual(7000, ['status' => Sale::STATUS_OPEN, 'paid_at' => null, 'paid_amount' => 0]);

        // Daftarnya tetap lima per jenis, lencananya jumlah sebenarnya
        $page = Livewire::test('dashboard.index');
        $this->assertSame(13, $page->viewData('needsAttention'));
        $this->assertCount(5, $page->viewData('lowStock'));
        $page->assertSee('belum dibayar');
    }

    // ---------- LP-17: kata-kata di Semua Cabang ----------

    public function test_semua_cabang_memakai_kata_warung_dan_rumus_laba_yang_benar(): void
    {
        $this->usaha('fnb');

        Livewire::test('reports.branches')->assertSee('(harga jual − harga beli) × jumlah')
            ->assertSee('Total 1 warung')->assertDontSee('Total 1 toko');
    }
}
