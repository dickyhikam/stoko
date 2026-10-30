<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class QrisAndMenuListTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_unggah_dan_hapus_gambar_qris(): void
    {
        Storage::fake('public');
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.payments')
            ->set('qrisPhoto', UploadedFile::fake()->image('qris.png', 400, 400))
            ->assertHasNoErrors();

        $path = $tenant->fresh()->qris_image_path;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        Livewire::actingAs($owner)->test('more.payments')->call('removeQris');
        $this->assertNull($tenant->fresh()->qris_image_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_file_bukan_gambar_ditolak(): void
    {
        Storage::fake('public');
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.payments')
            ->set('qrisPhoto', UploadedFile::fake()->create('qris.pdf', 10, 'application/pdf'))
            ->assertHasErrors('qrisPhoto');

        $this->assertNull($tenant->fresh()->qris_image_path);
    }

    public function test_kasir_fnb_menampilkan_gambar_qris(): void
    {
        [$kasir, $tenant] = $this->makeUserWithTenant('kasir');
        $tenant->update(['business_type' => 'fnb', 'qris_image_path' => 'qris/1/abc.png']);

        $this->actingAs($kasir)->get('/kasir')->assertOk()->assertSee('qris\/1\/abc.png', false);
    }

    public function test_daftar_menu_fnb_dikelompokkan_dan_bisa_difilter_per_kategori(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $minum = Category::create(['name' => 'Minuman']);
        $makan = Category::create(['name' => 'Makanan']);
        $base = ['unit' => 'porsi', 'purchase_price' => 0, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0];
        Product::create($base + ['name' => 'Es Teh', 'selling_price' => 4000, 'category_id' => $minum->id]);
        Product::create($base + ['name' => 'Bakso', 'selling_price' => 15000, 'category_id' => $makan->id]);
        Product::create($base + ['name' => 'Kerupuk', 'selling_price' => 2000]);

        Livewire::actingAs($owner)->test('products.index')
            ->assertSeeInOrder(['Makanan', 'Bakso', 'Minuman', 'Es Teh', 'Tanpa kategori', 'Kerupuk'])
            ->set('categoryFilter', $minum->id)
            ->assertSee('Es Teh')
            ->assertDontSee('Bakso')
            ->set('categoryFilter', 0)
            ->assertSee('Kerupuk')
            ->assertDontSee('Es Teh');
    }
}
