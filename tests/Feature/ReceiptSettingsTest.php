<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\ReceiptSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Atur isi struk: fitur berbayar `custom_receipt`, pesan bawah struk tetap untuk semua paket. */
class ReceiptSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function sale(int $userId, ?int $customerId = null): Sale
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-STRUK-'.uniqid(),
            'user_id'        => $userId,
            'customer_id'    => $customerId,
            'total_amount'   => 7000,
            'paid_amount'    => 10000,
            'change_amount'  => 3000,
            'payment_method' => 'tunai',
        ]);
        SaleItem::create(['sale_id' => $sale->id, 'product_name' => 'Indomie', 'purchase_price' => 2500, 'selling_price' => 3500, 'quantity' => 2, 'subtotal' => 7000]);

        return $sale;
    }

    public function test_pengaturan_struk_dipakai_saat_cetak(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['address' => 'Jl. Melati 9', 'receipt_settings' => [
            'show_address' => false, 'show_item_count' => true, 'show_customer' => true,
            'header_note' => 'Sedia sembako lengkap', 'paper' => '80', 'qr_url' => 'https://instagram.com/tokoku', 'qr_label' => 'Ikuti kami',
        ]]);
        $customer = Customer::create(['name' => 'Bu Rina']);

        $this->actingAs($owner)->get(route('sales.receipt', $this->sale($owner->id, $customer->id)->id))->assertOk()
            ->assertSee('Sedia sembako lengkap')
            ->assertDontSee('Jl. Melati 9')
            ->assertSee('Jumlah barang')
            ->assertSee('Bu Rina')
            ->assertSee('size: 80mm auto', false)
            ->assertSee('<div class="qr"><svg', false)
            ->assertSee('Ikuti kami');
    }

    public function test_paket_gratis_tetap_struk_bawaan_tapi_pesan_bawah_tetap_berlaku(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null, 'address' => 'Jl. Melati 9', 'receipt_footer' => 'Buka tiap hari',
            'receipt_settings' => ['show_address' => false, 'header_note' => 'Sedia sembako lengkap', 'paper' => '80']]);

        $this->actingAs($owner)->get(route('sales.receipt', $this->sale($owner->id)->id))->assertOk()
            ->assertSee('Jl. Melati 9')
            ->assertDontSee('Sedia sembako lengkap')
            ->assertSee('size: 58mm auto', false)
            ->assertSee('Buka tiap hari');
    }

    public function test_owner_menyimpan_tampilan_struk(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.receipt')
            ->set('receipt.show_cashier', false)
            ->set('receipt.header_note', '  Promo Jumat  ')
            ->set('receipt.paper', '80')
            ->assertSee('Promo Jumat')            // pratinjau langsung ikut isi form
            ->call('save')
            ->assertHasNoErrors();

        $saved = $tenant->fresh()->receipt_settings;
        $this->assertFalse($saved['show_cashier']);
        $this->assertSame('Promo Jumat', $saved['header_note']);
        $this->assertSame('80', $saved['paper']);
    }

    public function test_validasi_tautan_qr_dan_ukuran_kertas(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.receipt')
            ->set('receipt.qr_url', 'bukan link')
            ->set('receipt.paper', '100')
            ->call('save')
            ->assertHasErrors(['receipt.qr_url', 'receipt.paper']);
    }

    public function test_paket_gratis_tidak_bisa_menyimpan_dan_halaman_kasir_ditolak(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);

        $this->actingAs($owner)->get(route('more.receipt'))->assertOk()->assertSee('Atur struk ada di paket berbayar');
        Livewire::actingAs($owner)->test('more.receipt')->call('save')->assertForbidden();

        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get(route('more.receipt'))->assertForbidden();
    }

    public function test_logo_dari_profil_toko_dipakai_struk_dan_invoice(): void
    {
        Storage::fake('public');
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $sale = $this->sale($owner->id);
        $pages = fn () => [$this->actingAs($owner)->get(route('sales.receipt', $sale->id))->assertOk(), $this->get(route('sales.invoice', $sale->id))->assertOk()];
        foreach ($pages() as $page) {
            $page->assertDontSee('class="logo"', false);
        }

        Livewire::actingAs($owner)->test('more.settings')->set('logo', UploadedFile::fake()->image('logo.png', 200, 200))->assertHasNoErrors();
        $profil = $tenant->fresh()->logo_path;
        Storage::disk('public')->assertExists($profil);
        foreach ($pages() as $page) {
            $page->assertSee('class="logo"', false)->assertSee($tenant->name);   // nama toko tetap tampil di samping logo
        }
        Livewire::actingAs($owner)->test('more.receipt')->assertSee('Diambil dari')->assertSee('Pakai logo lain');

        // Logo khusus struk menang atas logo profil, dan bisa dikembalikan
        Livewire::actingAs($owner)->test('more.receipt')->set('logo', UploadedFile::fake()->image('struk.png', 100, 100))->assertHasNoErrors()->assertSee('Pakai logo profil');
        $this->assertSame($tenant->fresh()->receipt_logo_path, ReceiptSettings::printedLogoPath($tenant->fresh()));
        Livewire::actingAs($owner)->test('more.receipt')->call('removeLogo');
        $this->assertSame($profil, ReceiptSettings::printedLogoPath($tenant->fresh()));
        Storage::disk('public')->assertExists($profil);

        // Saklar logo mati, atau paket tanpa fitur atur struk: tidak dicetak, filenya tidak hilang
        $tenant->fresh()->update(['receipt_settings' => ['show_logo' => false]]);
        $this->assertNull(ReceiptSettings::printedLogoPath($tenant->fresh()));
        $tenant->fresh()->update(['receipt_settings' => null, 'subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        $this->assertNull(ReceiptSettings::printedLogoPath($tenant->fresh()));
        $this->actingAs($owner)->get('/lainnya/pengaturan')->assertOk()->assertSee('tersedia di Paket Lengkap');
        Livewire::actingAs($owner)->test('more.settings')->call('removeLogo');
        $this->assertNull($tenant->fresh()->logo_path);
        Storage::disk('public')->assertMissing($profil);
    }

    public function test_logo_profil_harus_gambar_maksimal_1_mb(): void
    {
        Storage::fake('public');
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($owner)->test('more.settings')
            ->set('logo', UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'))->assertHasErrors('logo')
            ->set('logo', UploadedFile::fake()->image('besar.png')->size(1500))->assertHasErrors('logo');
        $this->assertNull($tenant->fresh()->logo_path);
    }
}
