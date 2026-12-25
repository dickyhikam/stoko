<?php

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\BranchService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AkunQcTest extends TestCase
{
    use RefreshDatabase;

    private function premiumOwner(string $name = 'Toko A'): array
    {
        $r = $this->makeUserWithTenant('owner', $name);
        $r[1]->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addMonth()]);
        return $r;
    }

    private function staff(Tenant $t, string $email, string $role = 'kasir'): User
    {
        $u = User::create(['name' => 'Budi', 'email' => $email, 'password' => 'rahasia123']);
        TenantUser::create(['tenant_id' => $t->id, 'user_id' => $u->id, 'role' => $role]);
        $u->forceFill(['current_tenant_id' => $t->id])->save();
        return $u;
    }

    /** #1 */
    public function test_1_kasir_dihapus_tidak_bisa_ditambah_lagi_dengan_email_sama(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $add = fn () => Livewire::actingAs($owner)->test('more.users')
            ->set('name', 'Mbak Ana')->set('email', 'ana@toko.test')->set('password', 'rahasia123')->set('role', 'kasir')->call('add');

        $add()->assertHasNoErrors();
        $tu = TenantUser::where('tenant_id', $tenant->id)->where('role', 'kasir')->firstOrFail();
        $ana = $tu->user;
        Livewire::actingAs($owner)->test('more.users')->call('remove', $tu->id);
        $this->assertDatabaseMissing('tenant_users', ['id' => $tu->id]);
        $this->assertDatabaseHas('users', ['email' => 'ana@toko.test']); // akun tetap ada

        $add()->assertHasErrors(['email']);
        $this->assertSame(0, TenantUser::where('tenant_id', $tenant->id)->where('role', 'kasir')->count());

        // akun yang dihapus masih bisa masuk dan dibawa ke onboarding
        $this->actingAs($ana->fresh())->get('/beranda')->assertRedirect(route('onboarding.create'));
    }

    /** #2 */
    public function test_2_kasir_usaha_lain_tidak_ditawarkan_di_usaha_baru(): void
    {
        [$owner, $a] = $this->premiumOwner();
        $budi = $this->staff($a, 'budi@toko.test');

        $c = Livewire::actingAs($owner)->test('outlets.business')
            ->call('chooseType', 'fnb')->set('name', 'Warung B')->call('next')->call('save')
            ->assertHasNoErrors()->assertSee('Kasir dari usaha lain bisa langsung ditambahkan');

        $b = Tenant::where('name', 'Warung B')->firstOrFail();
        $this->assertNull($b->parent_id);
        TenantContext::set($b, 'owner');

        Livewire::actingAs($owner)->test('more.users')
            ->assertDontSee('Karyawan di cabang lain')->assertDontSee('budi@toko.test')
            ->call('addExisting', $budi->id, 'kasir')
            ->assertDispatched('toast', message: 'Karyawan tidak ditemukan di cabang Anda')
            ->set('name', 'Budi')->set('email', 'budi@toko.test')->set('password', 'rahasia123')->call('add')
            ->assertHasErrors(['email']);
        $this->assertDatabaseMissing('tenant_users', ['tenant_id' => $b->id, 'user_id' => $budi->id]);

        // pembanding: di CABANG toko A, Budi ditawarkan
        $cab = app(BranchService::class)->create($owner, $a, ['name' => 'Cabang A2']);
        TenantContext::set($cab, 'owner');
        Livewire::actingAs($owner)->test('more.users')->assertSee('Karyawan di cabang lain')->assertSee('budi@toko.test');
    }

    /** #3 */
    public function test_3_paket_habis_tanpa_jalan_pindah_toko(): void
    {
        [$owner, $a] = $this->premiumOwner('Toko Aktif Utama');
        $b = app(BranchService::class)->create($owner, $a, ['name' => 'Cabang Habis']);
        $b->forceFill(['subscription_status' => 'expired', 'subscription_ends_at' => now()->subDay()])->save();
        $owner->forceFill(['current_tenant_id' => $b->id])->save();

        $this->actingAs($owner)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->actingAs($owner)->get('/paket-habis')->assertOk()
            ->assertSee('Cabang Habis')->assertDontSee('Toko Aktif Utama')->assertDontSee('Pindah toko');
        // jalan memutar owner: halaman riwayat bayar memuat pemilih toko
        $this->actingAs($owner)->get('/lainnya/riwayat-bayar')->assertOk()->assertSee('Toko Aktif Utama');

        // kasir yang terdaftar di kedua toko
        $kasir = $this->staff($a, 'kasir2@toko.test');
        TenantUser::create(['tenant_id' => $b->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $kasir->forceFill(['current_tenant_id' => $b->id])->save();
        $this->actingAs($kasir)->get('/jual')->assertRedirect(route('billing.expired'));
        $html = $this->actingAs($kasir)->get('/paket-habis')->assertOk()
            ->assertDontSee('Toko Aktif Utama')->assertDontSee('Pindah toko')->getContent();
        $this->assertStringNotContainsString('/bantuan', $html);
        $this->assertStringNotContainsString('riwayat-bayar', $html);
    }

    /** #4 */
    public function test_4_simpan_pengaturan_dari_tab_lama_menimpa_toko_lain(): void
    {
        [$owner, $a] = $this->premiumOwner('Toko A');
        $a->update(['phone' => '0811', 'address' => 'Jl. A']);
        $b = app(BranchService::class)->createBusiness($owner, $a, ['name' => 'Toko B', 'business_type' => 'retail', 'phone' => '0822', 'address' => 'Jl. B']);

        TenantContext::set($a, 'owner');
        $tab1 = Livewire::actingAs($owner)->test('more.settings')->assertSet('name', 'Toko A');

        // tab 2: pindah ke Toko B. Permintaan berikut dari tab 1 lewat ResolveTenant -> toko B.
        Livewire::actingAs($owner)->test('layout.tenant-switcher')->call('switchTo', $b->id);
        $this->assertSame($b->id, $owner->fresh()->current_tenant_id);
        TenantContext::set($b->fresh(), 'owner');

        $tab1->call('save')->assertDispatched('toast', message: 'Pengaturan tersimpan');
        $this->assertSame('Toko A', $b->fresh()->name);
        $this->assertSame('0811', $b->fresh()->phone);
        $this->assertSame('Jl. A', $b->fresh()->address);
    }

    /** #7a */
    public function test_7a_daftar_membocorkan_email_tanpa_batas(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        auth()->logout();
        for ($i = 0; $i < 8; $i++) {
            Livewire::test('auth.register')->set('name', 'Penebak')->set('email', $owner->email)->set('password', 'rahasia123')
                ->call('submit')->assertHasErrors(['email' => 'unique']);
        }
        $this->assertSame(0, (int) RateLimiter::attempts('register|127.0.0.1'));
    }

    /** #7b */
    public function test_7b_lupa_sandi_beda_jawaban_saat_email_gagal(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        auth()->logout();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);

        Livewire::test('auth.forgot-password')->set('email', $owner->email)->call('submit')
            ->assertHasErrors(['email'])->assertSee('Email gagal dikirim')->assertSet('status', null);
        Livewire::test('auth.forgot-password')->set('email', 'tidak-ada@contoh.test')->call('submit')
            ->assertHasNoErrors()->assertSet('status', 'Jika email terdaftar, tautan reset password akan dikirim.');
    }

    /** TRUSTED_PROXIES (sudah dikonfirmasi koordinator; ini hanya bukti ulang) */
    public function test_env_belum_terbaca_saat_withMiddleware(): void
    {
        $out = shell_exec('env -i PATH='.escapeshellarg(getenv('PATH')).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/env_timing_probe.php').' '.escapeshellarg(base_path()));
        $r = json_decode((string) $out, true);
        $this->assertFalse($r['env_terbaca_saat_withMiddleware']);
        $this->assertTrue($r['env_terbaca_setelah_env_dimuat']);
    }
}
