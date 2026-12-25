<?php

namespace Tests;

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase mengosongkan database yang sedang dipakai. `php artisan test --env=…` membuat .env menang atas
     * phpunit.xml, jadi tes menolak berjalan di selain SQLite di memori atau database yang namanya jelas untuk tes.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $db = $app['config']->get('database.connections.'.$app['config']->get('database.default'));
        $name = (string) ($db['database'] ?? '');

        if ($name !== ':memory:' && ! preg_match('/(^|_)(test|testing|tmp)\d*$/', $name)) {
            fwrite(STDERR, "\nTes dihentikan: database \"{$name}\" bukan database tes dan akan dikosongkan. Jalankan `php artisan test` tanpa --env.\n");
            exit(1);
        }

        return $app;
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    /**
     * Buat user dengan tenant + role. Sekaligus set tenant context aktif.
     *
     * @return array{0: User, 1: Tenant}
     */
    protected function makeUserWithTenant(string $role = 'owner', ?string $tenantName = null): array
    {
        $user = User::create([
            'name'     => 'Tester ' . Str::random(4),
            'email'    => Str::lower(Str::random(8)) . '@example.test',
            'password' => 'password',
        ]);

        $tenant = Tenant::create([
            'name'          => $tenantName ?? ('Toko ' . Str::random(4)),
            'slug'          => Str::slug('toko-' . Str::random(6)),
            'owner_user_id' => $user->id,
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => $role,
        ]);

        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        TenantContext::set($tenant, $role);

        return [$user, $tenant];
    }

    /**
     * Simpan transaksi kasir warung lewat POST /kasir/sync, seperti cart di HP.
     * $entry menimpa isian bawaan (paid, order_type, label, table_id, later, channel, customer_id, ...).
     * Mengembalikan hasil transaksi: ['ok' => true, 'sale' => [...]] atau ['ok' => false, 'message' => ...].
     */
    protected function fnbCheckout(User $user, array $items, array $entry = [], bool $offline = false, ?int $sentAt = null): array
    {
        $sale = $entry + [
            'uuid'      => (string) Str::uuid(),
            'tenant_id' => $user->current_tenant_id,
            'items'     => $items,
            'method'    => 'tunai',
            'paid'      => 0,
            'later'     => false,
        ];

        return $this->actingAs($user)
            ->postJson(route('cashier.sync'), ['sales' => [$sale], 'offline' => $offline, 'sent_at' => $sentAt])
            ->assertOk()
            ->json('results.0');
    }

    /** Pastikan harga perkenalan sedang berlaku, supaya test tidak bergantung tanggal hari ini. */
    protected function withActivePromo(): void
    {
        config(['plans.plans.lengkap.promo.until' => now()->addYear()->toDateString()]);
    }

    /**
     * Paket fiktif dengan batas & fitur terkunci. Paket berbayar asli (Lengkap) membuka semuanya,
     * jadi mekanisme PlanLimits diuji lewat paket ini.
     */
    protected function restrictedPlan(): string
    {
        config(['plans.plans.terbatas' => [
            'name' => 'Terbatas', 'price' => 25000, 'price_label' => 'Rp 25.000/bln', 'period' => 'bulanan', 'desc' => 'Paket uji',
            'limits'   => ['kasir' => 2, 'admin' => 1, 'products' => 500],
            'features' => ['discount' => false, 'print_receipt' => true, 'customer_debt' => false, 'multi_outlet' => false],
        ]]);

        return 'terbatas';
    }

    /**
     * Fake UploadedFile (Illuminate\Http\Testing\File) berisi $content.
     * Cocok untuk `Livewire::test(...)->set('file', $this->fakeUpload(...))`.
     */
    protected function fakeUpload(string $content, string $filename = 'test.csv', string $mime = 'text/csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, $content)
            ->mimeType($mime);
    }
}
