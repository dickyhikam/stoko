<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_scope_membatasi_query_ke_tenant_aktif(): void
    {
        [$userA, $tenantA] = $this->makeUserWithTenant('owner', 'Toko A');
        Product::create(['name' => 'Indomie A', 'unit' => 'pcs', 'selling_price' => 3500, 'purchase_price' => 2500, 'stock' => 10, 'min_stock' => 2]);
        Product::create(['name' => 'Aqua A',    'unit' => 'pcs', 'selling_price' => 4000, 'purchase_price' => 2500, 'stock' => 10, 'min_stock' => 2]);

        [$userB, $tenantB] = $this->makeUserWithTenant('owner', 'Toko B');
        Product::create(['name' => 'Indomie B', 'unit' => 'pcs', 'selling_price' => 3500, 'purchase_price' => 2500, 'stock' => 5,  'min_stock' => 2]);

        // Aktifkan tenant A → hanya melihat barang Toko A
        TenantContext::set($tenantA, 'owner');
        $this->assertSame(2, Product::count());
        $this->assertEqualsCanonicalizing(
            ['Indomie A', 'Aqua A'],
            Product::pluck('name')->all()
        );

        // Aktifkan tenant B → hanya melihat barang Toko B
        TenantContext::set($tenantB, 'owner');
        $this->assertSame(1, Product::count());
        $this->assertSame('Indomie B', Product::first()->name);
    }

    public function test_create_product_otomatis_isi_tenant_id_dari_context(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $p = Product::create([
            'name' => 'Auto Tenant', 'unit' => 'pcs',
            'selling_price' => 1000, 'purchase_price' => 500,
            'stock' => 1, 'min_stock' => 0,
        ]);

        $this->assertSame($tenant->id, $p->tenant_id);
    }

    public function test_tenant_resolver_set_view_share(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $this->actingAs($user)
            ->get('/beranda')
            ->assertOk()
            ->assertSee($tenant->name);
    }
}
