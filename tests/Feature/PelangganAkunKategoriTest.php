<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Services\SaleService;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

/** Ubah / hapus pelanggan, halaman Akun saya, dan kategori di toko. */
class PelangganAkunKategoriTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $extra = []): Product
    {
        return Product::create($extra + ['name' => 'Kopi', 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 10, 'min_stock' => 0]);
    }

    // ---------- pelanggan ----------

    public function test_pelanggan_bisa_diubah(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $c = Customer::create(['name' => 'Bu Sri', 'phone' => '0811']);

        Livewire::actingAs($owner)->test('customers.detail', ['id' => $c->id])
            ->call('openEdit')->assertSet('name', 'Bu Sri')
            ->set('name', '')->call('save')->assertHasErrors('name')
            ->set('name', 'Bu Sri Wahyuni')->set('phone', '0822')->call('save')->assertHasNoErrors()->assertSee('Bu Sri Wahyuni');
        $this->assertSame(['Bu Sri Wahyuni', '0822'], [$c->fresh()->name, $c->fresh()->phone]);
    }

    public function test_pelanggan_hanya_bisa_dihapus_kalau_belum_punya_transaksi(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $this->actingAs($owner);
        $new = Customer::create(['name' => 'Salah Ketik']);
        $buyer = Customer::create(['name' => 'Pembeli']);
        app(SaleService::class)->checkout([['product_id' => $this->product()->id, 'qty' => 1]], 2000, ['customer_id' => $buyer->id]);

        Livewire::test('customers.detail', ['id' => $new->id])->call('delete')->assertRedirect(route('customers'));
        Livewire::test('customers.detail', ['id' => $buyer->id])->call('delete')->assertNoRedirect();
        $this->assertSame(['Pembeli'], Customer::pluck('name')->all());
    }

    // ---------- akun ----------

    public function test_semua_peran_bisa_membuka_akun_dan_mengubah_nama(): void
    {
        foreach (['owner', 'admin', 'kasir'] as $role) {
            [$user] = $this->makeUserWithTenant($role);
            $this->actingAs($user)->get(route('account'))->assertOk()->assertSee('Akun');
            Livewire::actingAs($user)->test('account.index')->set('name', 'Nama '.$role)->call('saveProfile')->assertHasNoErrors();
            $this->assertSame('Nama '.$role, $user->fresh()->name);
        }
    }

    public function test_ganti_email_butuh_kata_sandi_dan_konfirmasi_ulang(): void
    {
        Notification::fake();
        [$other] = $this->makeUserWithTenant();
        [$owner] = $this->makeUserWithTenant();
        $owner->forceFill(['email_verified_at' => now()])->save();
        $token = Password::broker()->createToken($owner);
        $page = Livewire::actingAs($owner)->test('account.index');

        $page->set('email', 'baru@example.test')->set('emailPassword', 'salah')->call('saveEmail')->assertHasErrors('emailPassword');
        $page->set('email', $other->email)->set('emailPassword', 'password')->call('saveEmail')->assertHasErrors('email');
        Notification::assertNothingSent();

        $page->set('email', 'baru@example.test')->call('saveEmail')->assertHasNoErrors();
        $this->assertSame('baru@example.test', $owner->fresh()->email);
        $this->assertNull($owner->fresh()->email_verified_at);
        Notification::assertSentTo($owner, VerifyEmailNotification::class);
        $this->assertFalse(Password::broker()->tokenExists($owner->fresh(), $token));
    }

    public function test_ganti_kata_sandi(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $token = Password::broker()->createToken($user);
        $page = Livewire::actingAs($user)->test('account.index')->set('password', 'rahasia-baru')->set('password_confirmation', 'rahasia-baru');

        $page->set('currentPassword', 'salah')->call('savePassword')->assertHasErrors('currentPassword');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $page->set('currentPassword', 'password')->call('savePassword')->assertHasNoErrors()->assertSet('currentPassword', '')->assertSet('password', '');
        $this->assertTrue(Hash::check('rahasia-baru', $user->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user->fresh(), $token));
    }

    public function test_kata_sandi_tidak_bisa_ditebak_terus(): void
    {
        [$user] = $this->makeUserWithTenant();
        $page = Livewire::actingAs($user)->test('account.index')->set('password', 'rahasia-baru')->set('password_confirmation', 'rahasia-baru');
        foreach (range(1, 5) as $i) {
            $page->set('currentPassword', 'tebak'.$i)->call('savePassword')->assertHasErrors('currentPassword');
        }
        // Percobaan keenam ditahan walau kata sandinya benar
        $page->set('currentPassword', 'password')->call('savePassword')->assertHasErrors('currentPassword');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    // ---------- kategori ----------

    public function test_kategori_toko_tambah_ubah_hapus(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $this->actingAs($owner)->get(route('products.categories'))->assertOk();
        $page = Livewire::test('products.categories');

        $page->set('newCategory', ' Minuman ')->call('addCategory')->assertHasNoErrors();
        $page->set('newCategory', 'minuman')->call('addCategory')->assertHasErrors('newCategory');
        $cat = Category::sole();
        $this->assertSame('Minuman', $cat->name);

        $page->call('edit', $cat->id)->set('editName', 'Minuman Dingin')->call('rename')->assertHasNoErrors();
        $this->assertSame('Minuman Dingin', $cat->fresh()->name);

        $p = $this->product(['category_id' => $cat->id]);
        $page->call('deleteCategory', $cat->id);
        $this->assertNull($p->fresh()->category_id);
    }

    public function test_kategori_toko_lain_tidak_bisa_disentuh_dan_kasir_tidak_bisa_membuka(): void
    {
        $this->makeUserWithTenant();
        $foreign = Category::create(['name' => 'Rokok']);
        [$owner] = $this->makeUserWithTenant();
        $page = Livewire::actingAs($owner)->test('products.categories')->assertDontSee('Rokok');
        try {
            $page->call('deleteCategory', $foreign->id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        }
        $this->assertTrue(Category::withoutGlobalScopes()->whereKey($foreign->id)->exists());
        $page = Livewire::actingAs($owner)->test('products.categories');
        // Nama yang sama dengan toko lain tetap boleh
        $page->set('newCategory', 'Rokok')->call('addCategory')->assertHasNoErrors();
        $this->assertSame(2, Category::withoutGlobalScopes()->where('name', 'Rokok')->count());

        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->assertNotSame(200, $this->actingAs($kasir)->get(route('products.categories'))->status());
    }

    public function test_kategori_baru_langsung_dari_form_barang(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $form = Livewire::actingAs($owner)->test('products.form')->set('name', 'Teh Botol')->set('newCategory', 'Minuman')->call('addCategory')->assertHasNoErrors();
        $form->assertSet('category_id', Category::sole()->id)->assertSet('name', 'Teh Botol')->assertDispatched('category-added');
    }
}
