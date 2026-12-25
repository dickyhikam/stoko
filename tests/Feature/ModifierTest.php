<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ModifierTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        return [$user, $tenant];
    }

    public function test_halaman_pilihan_hanya_untuk_fnb(): void
    {
        [$user] = $this->owner();
        $this->actingAs($user)->get('/menu/pilihan')->assertOk();

        [$retail] = $this->makeUserWithTenant('owner');
        $this->actingAs($retail)->get('/menu/pilihan')->assertNotFound();
    }

    public function test_kasir_tidak_bisa_kelola_pilihan(): void
    {
        [$kasir, $tenant] = $this->makeUserWithTenant('kasir');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($kasir)->get('/menu/pilihan')->assertForbidden();
    }

    public function test_buat_grup_pilih_satu_beserta_opsi(): void
    {
        [$user] = $this->owner();

        Livewire::actingAs($user)->test('fnb.menu-options')
            ->call('openGroup')
            ->set('groupName', 'Level Pedas')
            ->set('groupRequired', true)
            ->set('groupMode', 'single')
            ->set('options', [
                ['id' => null, 'name' => 'Level 1', 'price' => 0, 'is_active' => true],
                ['id' => null, 'name' => 'Level 5', 'price' => 1000, 'is_active' => true],
                ['id' => null, 'name' => '', 'price' => 0, 'is_active' => true], // baris kosong diabaikan
            ])
            ->call('saveGroup')
            ->assertHasNoErrors();

        $g = ModifierGroup::with('modifiers')->first();
        $this->assertSame('Level Pedas', $g->name);
        $this->assertTrue($g->is_required);
        $this->assertSame(1, $g->min_select);
        $this->assertSame(1, $g->max_select);
        $this->assertSame(['Level 1', 'Level 5'], $g->modifiers->pluck('name')->all());
        $this->assertSame('Wajib · pilih 1', $g->ruleLabel());
    }

    public function test_ubah_grup_menghapus_opsi_yang_dibuang(): void
    {
        [$user] = $this->owner();
        $g = ModifierGroup::create(['name' => 'Topping', 'max_select' => null]);
        $keep = $g->modifiers()->create(['name' => 'Bakso', 'price' => 2000]);
        $g->modifiers()->create(['name' => 'Sosis', 'price' => 2000]);

        Livewire::actingAs($user)->test('fnb.menu-options')
            ->call('openGroup', $g->id)
            ->assertSet('groupMode', 'multiple')
            ->set('options', [['id' => $keep->id, 'name' => 'Bakso Urat', 'price' => 3000, 'is_active' => true]])
            ->call('saveGroup')
            ->assertHasNoErrors();

        $this->assertSame(['Bakso Urat'], $g->modifiers()->pluck('name')->all());
        $this->assertSame($keep->id, $g->modifiers()->first()->id);
    }

    public function test_kategori_bisa_diubah_ke_prasmanan(): void
    {
        [$user] = $this->owner();

        $c = Livewire::actingAs($user)->test('products.categories', ['embedded' => true])
            ->set('newCategory', 'Seblak Prasmanan')
            ->call('addCategory');
        $cat = Category::first();
        $c->call('toggleMode', $cat->id);

        $this->assertTrue($cat->fresh()->isPrasmanan());
    }

    public function test_tempel_grup_ke_menu_dari_form_menu(): void
    {
        [$user] = $this->owner();
        $g = ModifierGroup::create(['name' => 'Kuah']);
        $p = Product::create(['name' => 'Seblak', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);

        Livewire::actingAs($user)->test('products.form', ['id' => $p->id])
            ->set('modifierGroupIds', [$g->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$g->id], $p->modifierGroups()->pluck('modifier_groups.id')->all());
    }

    public function test_tidak_bisa_tempel_grup_milik_tenant_lain(): void
    {
        [, $tenantA] = $this->makeUserWithTenant('owner', 'Warung A');
        $foreign = ModifierGroup::create(['name' => 'Milik A']);

        [$user] = $this->owner(); // context pindah ke tenant baru
        $p = Product::create(['name' => 'Seblak', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);

        Livewire::actingAs($user)->test('products.form', ['id' => $p->id])
            ->set('modifierGroupIds', [$foreign->id])
            ->call('save');

        $this->assertSame(0, $p->modifierGroups()->count());
    }

    public function test_halaman_menu_warung_berjudul_menu_dan_menampilkan_grup_pilihan(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $g = ModifierGroup::create(['name' => 'Level Pedas', 'is_required' => true, 'min_select' => 1, 'max_select' => 1]);
        $p = Product::create(['name' => 'Seblak', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        $p->modifierGroups()->attach($g->id, ['sort_order' => 0]);

        $this->actingAs($user)->get('/barang')->assertOk()
            ->assertSee('<title>Menu</title>', false)
            ->assertSee('Level Pedas');
        $this->actingAs($user)->get('/menu/pilihan')->assertOk()
            ->assertSee('Dipakai di 1 menu')->assertSee('Wajib');
    }
}
