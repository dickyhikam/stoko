<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_keamanan_terpasang(): void
    {
        $this->get('/')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_kategori_milik_toko_lain_tidak_bisa_dipakai(): void
    {
        $this->makeUserWithTenant('owner', 'Toko A');
        $foreign = Category::create(['name' => 'Rahasia A']);

        [$owner] = $this->makeUserWithTenant('owner', 'Toko B');
        Livewire::actingAs($owner)->test('products.form')
            ->set('name', 'Barang B')
            ->set('category_id', $foreign->id)
            ->set('selling_price', 1000)
            ->call('save')
            ->assertHasErrors('category_id');

        $this->assertSame(0, Product::count());
    }

    public function test_supplier_milik_toko_lain_tidak_bisa_dipakai_di_pembelian(): void
    {
        $this->makeUserWithTenant('owner', 'Toko A');
        $foreign = Supplier::create(['name' => 'Supplier A']);

        [$owner] = $this->makeUserWithTenant('owner', 'Toko B');
        $p = Product::create(['name' => 'Gula', 'unit' => 'kg', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 0, 'min_stock' => 0]);
        Livewire::actingAs($owner)->test('purchases.create')
            ->call('addProduct', $p->id)
            ->set('supplierId', $foreign->id)
            ->call('save')
            ->assertHasErrors('supplierId');
    }

    public function test_pelanggan_milik_toko_lain_ditolak_saat_transaksi(): void
    {
        $this->makeUserWithTenant('owner', 'Toko A');
        $foreign = Customer::create(['name' => 'Pelanggan A']);

        $this->makeUserWithTenant('owner', 'Toko B');
        $p = Product::create(['name' => 'Gula', 'unit' => 'kg', 'purchase_price' => 1, 'selling_price' => 15000, 'stock' => 5, 'min_stock' => 0]);

        $this->expectException(RuntimeException::class);
        try {
            app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['customer_id' => $foreign->id, 'allow_debt' => true]);
        } finally {
            $this->assertSame(0, Sale::count());
        }
    }

    public function test_tambah_kasir_dengan_email_akun_lain_ditolak(): void
    {
        [, $tenantA] = $this->makeUserWithTenant('owner', 'Toko A');
        $victim = User::create(['name' => 'Owner Lain', 'email' => 'lain@x.test', 'password' => 'password']);

        [$owner, $tenantB] = $this->makeUserWithTenant('owner', 'Toko B');
        Livewire::actingAs($owner)->test('more.users')
            ->set('name', 'Siapa')
            ->set('email', 'lain@x.test')
            ->set('password', 'rahasia123')
            ->set('role', 'kasir')
            ->call('add')
            ->assertHasErrors('email');

        $this->assertFalse(TenantUser::where('tenant_id', $tenantB->id)->where('user_id', $victim->id)->exists());
    }

    public function test_kata_sandi_minimal_8_karakter(): void
    {
        Livewire::test('auth.register')
            ->set('name', 'Pak A')
            ->set('email', 'a@x.test')
            ->set('password', '1234567')
            ->call('submit')
            ->assertHasErrors('password');
    }

    public function test_pendaftaran_dibatasi_per_ip(): void
    {
        RateLimiter::clear('register|127.0.0.1');

        // 20 per jam: satu Wi-Fi pelatihan atau pameran masih bisa mendaftar bersama
        foreach (range(1, 20) as $i) {
            auth()->logout();
            Livewire::test('auth.register')
                ->set('name', 'User '.$i)->set('email', "u{$i}@x.test")->set('password', 'password')
                ->call('submit')->assertHasNoErrors();
        }

        auth()->logout();
        Livewire::test('auth.register')
            ->set('name', 'User 21')->set('email', 'u21@x.test')->set('password', 'password')
            ->call('submit')->assertHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'u21@x.test']);
    }

    public function test_lupa_password_dibatasi_per_ip(): void
    {
        RateLimiter::clear('forgot-password|127.0.0.1');

        foreach (range(1, 5) as $i) {
            Livewire::test('auth.forgot-password')->set('email', "x{$i}@x.test")->call('submit')->assertHasNoErrors();
        }
        Livewire::test('auth.forgot-password')->set('email', 'x6@x.test')->call('submit')->assertHasErrors('email');
    }
}
