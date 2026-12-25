<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\Product;
use App\Support\PlanLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPlansTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create(['name' => 'Admin', 'email' => 'admin@x.test', 'password' => 'password']);
    }

    private function editor()
    {
        return Livewire::actingAs(Admin::first() ?? $this->admin(), 'admin')->test('admin.plans')->call('edit');
    }

    public function test_ubah_batas_dan_fitur_langsung_berlaku_ke_toko(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');

        $this->editor()
            ->set('form.plans.trial.name', 'Uji Coba')
            ->set('form.plans.trial.limits.products.unlimited', false)
            ->set('form.plans.trial.limits.products.value', 5)
            ->set('form.plans.trial.limits.kasir.unlimited', true)
            ->set('form.plans.trial.features.discount', false)
            ->set('form.trial_days', 21)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', false);

        $this->assertSame('Uji Coba', PlanLimits::plan('trial')['name']);
        $this->assertSame(5, PlanLimits::limit($tenant, 'products'));
        $this->assertNull(PlanLimits::limit($tenant, 'kasir'));
        $this->assertFalse(PlanLimits::can($tenant, 'discount'));
        $this->assertSame(21, PlanLimits::trialDays());
        $this->assertTrue(AdminActivityLog::where('action', 'plans.update')->exists());
    }

    public function test_lama_trial_bawaan_30_hari_dan_semua_halaman_ikut_pengaturan(): void
    {
        $this->assertSame(30, PlanLimits::trialDays());
        $this->assertTrialTextEverywhere(30);

        \App\Support\Site::put('plans', ['trial_days' => 45, 'plans' => []]);
        $this->assertTrialTextEverywhere(45);

        // Toko baru benar-benar mendapat lama trial yang dijanjikan
        $user = \App\Models\User::factory()->create();
        \Livewire\Livewire::actingAs($user)->test('onboarding.create-store')
            ->call('chooseType', 'retail')
            ->set('name', 'Toko Trial')->set('phone', '0812-1')->set('address', 'Jl. Mawar')
            ->call('next')->assertSet('step', 3)
            ->assertSee('trial gratis 45 hari')->assertSee('45 hari penuh untuk eksplorasi')->assertDontSee('14 hari')
            ->set('plan', 'trial')
            ->call('submit')->assertHasNoErrors();
        $this->assertSame(
            now()->addDays(45)->toDateString(),
            \App\Models\Tenant::where('name', 'Toko Trial')->firstOrFail()->trial_ends_at->toDateString()
        );
    }

    private function assertTrialTextEverywhere(int $days): void
    {
        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSee("Coba gratis {$days} hari.")           // meta description
            ->assertSee("Trial {$days} hari fitur berbayar")
            ->assertSee("{$days} hari gratis penuh")
            ->assertSee("Coba Gratis {$days} Hari")
            ->assertDontSee('14 hari')->assertDontSee('14 Hari');
        $this->get(route('register'))->assertOk()->assertSee("Gratis {$days} hari penuh")->assertDontSee('14 hari');
        $this->get(route('login'))->assertOk()->assertSee("Daftar gratis {$days} hari")->assertDontSee('14 hari');
    }

    public function test_batas_barang_baru_menahan_penambahan_barang(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        Product::create(['tenant_id' => $tenant->id, 'name' => 'Barang 1', 'selling_price' => 1000, 'purchase_price' => 500, 'stock' => 1]);

        $this->editor()
            ->set('form.plans.trial.limits.products.unlimited', false)
            ->set('form.plans.trial.limits.products.value', 1)
            ->call('save')->assertHasNoErrors();

        $this->assertTrue(PlanLimits::isLimitReached($tenant, 'products', Product::count()));
    }

    public function test_input_tidak_valid_ditolak(): void
    {
        $this->editor()
            ->set('form.plans.trial.name', '')
            ->set('form.plans.trial.limits.kasir.unlimited', false)
            ->set('form.plans.trial.limits.kasir.value', -3)
            ->set('form.trial_days', 0)
            ->call('save')
            ->assertHasErrors(['form.plans.trial.name', 'form.plans.trial.limits.kasir.value', 'form.trial_days']);

        $this->assertSame('Coba Gratis', PlanLimits::plan('trial')['name']);
    }

    public function test_batas_kosong_tanpa_centang_tanpa_batas_ditolak(): void
    {
        $this->editor()
            ->set('form.plans.lengkap.limits.admin.unlimited', false)
            ->set('form.plans.lengkap.limits.admin.value', null)
            ->call('save')
            ->assertHasErrors('form.plans.lengkap.limits.admin.value');

        $this->assertNull(PlanLimits::plan('lengkap')['limits']['admin']);
    }

    public function test_paket_dan_fitur_asing_dari_client_diabaikan(): void
    {
        $this->editor()
            ->set('form.plans.vip', ['name' => 'VIP', 'desc' => '', 'limits' => [], 'features' => []])
            ->set('form.plans.trial.features.hack_admin', true)
            ->set('form.plans.trial.price', 1)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertArrayNotHasKey('vip', PlanLimits::plans());
        $this->assertArrayNotHasKey('hack_admin', PlanLimits::plan('trial')['features']);
        $this->assertSame(0, PlanLimits::plan('trial')['price']);
    }

    public function test_kembalikan_bawaan(): void
    {
        $this->editor()->set('form.plans.trial.name', 'Ganti')->call('save');
        $this->editor()->call('resetDefaults');

        $this->assertSame('Coba Gratis', PlanLimits::plan('trial')['name']);
    }

    public function test_bukan_admin_tidak_bisa_membuka_halaman_paket(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)->get('/admin/paket')->assertNotFound();
        $this->get('/admin/paket')->assertNotFound();
    }

    public function test_ubah_harga_promo_berlaku_untuk_checkout(): void
    {
        $this->travelTo('2026-11-01');
        $this->editor()
            ->set('form.promo.normal', 60000)
            ->set('form.promo.price', 29000)
            ->set('form.promo.until', '2026-11-30')
            ->call('save')->assertHasNoErrors();

        $p = PlanLimits::pricing('lengkap');
        $this->assertSame([29000, 60000], [$p['price'], $p['normal']]);
        $this->get('/')->assertSee('Rp 29.000')->assertSee('Rp 60.000');
        $this->assertTrue(AdminActivityLog::where('action', 'plans.price')->exists());
    }

    public function test_promo_bisa_dimatikan_dan_harga_promo_harus_lebih_murah(): void
    {
        $c = $this->editor()
            ->set('form.promo.normal', 50000)->set('form.promo.price', 60000)->call('save')
            ->assertHasErrors('form.promo.price');

        $c->set('form.promo.price', null)->set('form.promo.until', null)->call('save')->assertHasNoErrors();

        $p = PlanLimits::pricing('lengkap');
        $this->assertSame(50000, $p['price']);
        $this->assertFalse($p['discounted']);
    }

    public function test_simpan_tanpa_ubah_harga_tidak_mencatat_perubahan_harga(): void
    {
        $this->editor()->set('form.plans.trial.name', 'Uji')->call('save')->assertHasNoErrors();
        $this->editor()->call('save')->assertHasNoErrors();
        $this->assertSame(0, AdminActivityLog::where('action', 'plans.price')->count());

        $this->editor()->set('form.promo.label', 'Promo baru')->call('save')->assertHasNoErrors();
        $this->assertSame(1, AdminActivityLog::where('action', 'plans.price')->count());
    }

    public function test_toko_yang_melebihi_batas_baru_ditampilkan(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner', 'Toko Penuh');
        foreach (range(1, 3) as $i) {
            Product::create(['tenant_id' => $tenant->id, 'name' => "Barang $i", 'selling_price' => 1000, 'purchase_price' => 500, 'stock' => 1]);
        }

        $this->editor()
            ->set('form.plans.trial.limits.products.unlimited', false)
            ->set('form.plans.trial.limits.products.value', 2)
            ->call('save')
            ->assertDispatched('toast', type: 'warning')
            ->assertSee('Toko melebihi batas paket')
            ->assertSee('Toko Penuh')
            ->assertSee('3/2');
    }
}
