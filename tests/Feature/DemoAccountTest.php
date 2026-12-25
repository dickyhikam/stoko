<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlanLimits;
use Database\Seeders\DemoAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_akun_demo_lengkap_tanpa_batas_dan_tidak_mengganggu_toko_lain(): void
    {
        $this->travelTo(now()->setTime(13, 0));   // dini hari penjualan simulasinya belum cukup untuk 4 status antar
        [$other, $otherTenant] = $this->makeUserWithTenant('owner');

        $this->artisan('demo:create', ['--days' => 2, '--password' => 'rahasia-demo'])->assertSuccessful();

        $owner = User::where('email', DemoAccountSeeder::OWNER)->firstOrFail();
        $stores = Tenant::where('owner_user_id', $owner->id)->get()->keyBy('name');
        $this->assertEqualsCanonicalizing(['Toko Demo', 'Toko Demo Cabang', 'Warung Demo'], $stores->keys()->all());

        foreach ($stores as $store) {
            $this->assertTrue($store->isActive());
            $this->assertNull($store->lapse());
            $this->assertNull($store->subscription_ends_at);
            $this->assertSame('lengkap', $store->subscription_plan);
            foreach (array_keys(PlanLimits::LIMITS) as $limit) {
                $this->assertNull(PlanLimits::limit($store, $limit));
            }
            $this->assertGreaterThan(0, Sale::withoutGlobalScopes()->where('tenant_id', $store->id)->count());
            $this->assertGreaterThan(0, Product::withoutGlobalScopes()->where('tenant_id', $store->id)->count());
        }

        foreach (DemoAccountSeeder::USERS as $email => $info) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check('rahasia-demo', $user->password));
            $this->assertNotNull($user->email_verified_at);
            $this->assertTrue($user->tenants()->exists(), "$email belum punya toko");
        }
        $this->assertEqualsCanonicalizing(array_keys(Sale::DELIVERY),
            Sale::withoutGlobalScopes()->whereNotNull('delivery_status')->pluck('delivery_status')->all());
        $this->assertSame(5, Reservation::withoutGlobalScopes()->count());

        // Dijalankan lagi: ditolak tanpa --fresh, dan --fresh hanya mengganti akun demo
        $this->artisan('demo:create', ['--days' => 2])->assertFailed();
        $this->artisan('demo:create', ['--days' => 2, '--fresh' => true])->assertSuccessful();
        $this->assertSame(3, Tenant::where('name', 'like', '%Demo%')->count());
        $this->assertModelExists($other);
        $this->assertModelExists($otherTenant);
    }
}
