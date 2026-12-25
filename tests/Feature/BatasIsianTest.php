<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IngredientPurchaseService;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\StockControlService;
use App\Support\BusinessType;
use App\Support\Limits;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Isian yang terlalu panjang, angka yang terlalu besar, dan pecahan: ditolak dengan pesan, bukan halaman error.
 * Temuan QC AK-8, BR-15, DP-12, DP-21, DP-22, SP-8, SP-12, SP-13, WD-15.
 *
 * Tiap formulir juga disimpan tepat di batasnya. Di SQLite itu selalu berhasil; jalankan juga di MySQL
 * untuk memastikan batasnya memang muat di kolomnya.
 */
class BatasIsianTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->owner, $this->tenant] = $this->makeUserWithTenant('owner', 'Toko Uji');
        $this->actingAs($this->owner);
    }

    private function warung(): void
    {
        $this->tenant->update(['business_type' => 'fnb']);
        TenantContext::set($this->tenant->fresh(), 'owner');
    }

    private function text(int $length): string
    {
        return str_repeat('a', $length);
    }

    private function product(array $data = []): Product
    {
        return Product::create($data + ['name' => 'Gula', 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 5, 'min_stock' => 0]);
    }

    private function gula(array $data = []): Ingredient
    {
        return Ingredient::create($data + ['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => 1000,
            'measures' => [['name' => 'sdm', 'size' => 13], ['name' => 'sdt', 'size' => 4]]]);
    }

    // ===== Akun & toko =====

    public function test_nama_email_dan_hp_di_formulir_akun_dibatasi(): void
    {
        $long = $this->text(250).'@uji.test';
        Livewire::test('auth.register')->set('name', $this->text(101))->set('email', $long)->set('phone', $this->text(31))->set('password', 'rahasia123')
            ->call('submit')->assertHasErrors(['name' => 'max', 'email', 'phone' => 'max']);
        $this->assertSame(1, User::count());

        Livewire::test('more.users')->set('name', $this->text(101))->set('email', $long)->set('password', 'rahasia123')
            ->call('add')->assertHasErrors(['name' => 'max', 'email'])
            ->set('name', $this->text(100))->set('email', 'budi@uji.test')->call('add')->assertHasNoErrors();
        $this->assertSame(100, mb_strlen(User::firstWhere('email', 'budi@uji.test')->name));

        Livewire::test('more.settings')->set('name', $this->text(81))->set('phone', $this->text(31))
            ->call('save')->assertHasErrors(['name' => 'max', 'phone' => 'max'])
            ->set('name', $this->text(80))->set('phone', $this->text(30))->set('address', $this->text(200))->set('receipt_footer', $this->text(300))
            ->call('save')->assertHasNoErrors();
        $this->assertSame(80, mb_strlen($this->tenant->fresh()->name));
    }

    public function test_nama_dan_hp_toko_saat_mendaftar_dibatasi(): void
    {
        $new = User::create(['name' => 'Baru', 'email' => 'baru@uji.test', 'password' => 'password']);
        TenantContext::clear();

        Livewire::actingAs($new)->test('onboarding.create-store')->call('chooseType', BusinessType::keys()[0])
            ->set('name', $this->text(300))->set('phone', $this->text(300))->call('next')->assertHasErrors(['name' => 'max', 'phone' => 'max'])->assertSet('step', 2)
            ->set('name', $this->text(80))->set('phone', $this->text(30))->set('address', $this->text(200))->call('next')->assertHasNoErrors()->assertSet('step', 3)
            ->call('submit')->assertHasNoErrors();
        $this->assertSame([80, 30], [mb_strlen($new->fresh()->currentTenant()->name), mb_strlen($new->fresh()->currentTenant()->phone)]);
    }

    // ===== Barang & stok =====

    public function test_formulir_barang_dibatasi_dan_pesannya_memakai_titik_ribuan(): void
    {
        Livewire::test('products.form')->set('name', $this->text(256))->set('barcode', $this->text(65))->set('unit', $this->text(21))
            ->set('purchase_price', 5_000_000_000)->set('selling_price', 5_000_000_000)->set('stock', 3_000_000_000)->set('min_stock', 3_000_000_000)
            ->call('save')->assertHasErrors(['name', 'barcode', 'unit', 'purchase_price', 'selling_price', 'stock', 'min_stock'])
            ->assertSee('Harga jual tidak boleh lebih dari 1.000.000.000.');
        $this->assertSame(0, Product::count());

        Livewire::test('products.form')->set('name', $this->text(255))->set('barcode', str_repeat('9', 64))->set('unit', $this->text(20))
            ->set('purchase_price', Limits::PRICE)->set('selling_price', Limits::PRICE)->set('stock', Limits::STOCK)->set('min_stock', Limits::STOCK)
            ->call('save')->assertHasNoErrors();
        $this->assertSame([Limits::PRICE, Limits::STOCK], [Product::first()->selling_price, Product::first()->stock]);
    }

    public function test_atur_stok_membatasi_jumlah_catatan_dan_hasil_akhirnya(): void
    {
        $p = $this->product();
        $page = Livewire::test('products.index')->call('openStock', $p->id);

        $page->set('stockQty', 3_000_000_000)->call('saveStock')->assertHasErrors(['stockQty' => 'max']);
        $page->set('stockQty', 5)->set('stockNote', $this->text(256))->call('saveStock')->assertHasErrors(['stockNote' => 'max']);
        $page->set('stockNote', '')->set('stockQty', Limits::STOCK)->call('saveStock')->assertHasErrors('stockQty')->assertSee('Stok Gula tidak boleh lebih dari 1.000.000.000 pcs.');
        $this->assertSame([5, 0], [$p->fresh()->stock, StockMovement::count()]);

        $page->set('stockQty', Limits::STOCK - 5)->set('stockNote', $this->text(200))->call('saveStock')->assertHasNoErrors();
        $this->assertSame([Limits::STOCK, 200], [$p->fresh()->stock, mb_strlen(StockMovement::first()->note)]);
    }

    public function test_import_menolak_baris_yang_terlalu_panjang_atau_terlalu_besar(): void
    {
        $rows = [
            'nama,barcode,satuan,harga beli,harga jual,stok,stok minimum,kategori',
            'Beras,,kg,10000,12000,5,1,Sembako',
            $this->text(300).',,pcs,1,1,1,1,',
            'Kode panjang,'.str_repeat('9', 65).',pcs,1,1,1,1,',
            'Satuan panjang,,'.$this->text(21).',1,1,1,1,',
            'Kategori panjang,,pcs,1,1,1,1,'.$this->text(61),
            'Harga beli,,pcs,5000000000,1,1,1,',
            'Harga jual,,pcs,1,99999999999999999999999,1,1,',
            'Stok,,pcs,1,1,3000000000,1,',
            'Minimum,,pcs,1,1,1,3000000000,',
        ];
        $page = Livewire::test('products.import')->set('file', $this->fakeUpload(implode("\n", $rows), 'barang.csv'))->assertHasNoErrors();

        $messages = array_column($page->get('errors_list'), 'message', 'row');
        $this->assertSame([3, 4, 5, 6, 7, 8, 9, 10], array_keys($messages));
        $this->assertStringStartsWith('Nama lebih dari 255 huruf', $messages[3]);
        $this->assertLessThan(120, mb_strlen($messages[3]));   // namanya tidak ditulis utuh
        $this->assertSame(['Harga beli terlalu besar (Harga beli)', 'Harga jual terlalu besar (Harga jual)', 'Stok terlalu besar (Stok)', 'Stok minimum terlalu besar (Minimum)'],
            [$messages[7], $messages[8], $messages[9], $messages[10]]);

        $page->call('importRows');
        $this->assertSame(['Beras'], Product::pluck('name')->all());
    }

    public function test_supplier_pembelian_dan_opname_dibatasi(): void
    {
        Livewire::test('suppliers.index')->set('name', $this->text(300))->set('note', $this->text(201))->call('save')->assertHasErrors(['name' => 'max', 'note' => 'max'])
            ->set('name', $this->text(80))->set('phone', $this->text(30))->set('address', $this->text(200))->set('note', $this->text(200))->call('save')->assertHasNoErrors();
        $this->assertSame(80, mb_strlen(Supplier::first()->name));

        $p = $this->product();
        $buy = Livewire::test('purchases.create')->call('addProduct', $p->id)
            ->call('updateItem', 0, 'price', '99999999999999999999')->call('updateItem', 0, 'qty', '99999999999999999999')
            ->assertSet('items.0.price', Limits::PRICE)->assertSet('items.0.qty', Limits::PURCHASE_QTY);
        $buy->call('save', 'post')->assertDispatched('toast', message: 'Total pembelian terlalu besar. Cek harga dan jumlahnya.', type: 'warning');
        $this->assertSame([0, 5], [Purchase::count(), $p->fresh()->stock]);
        $buy->call('updateItem', 0, 'price', '400')->set('note', $this->text(200))->call('save', 'post')->assertHasNoErrors();
        $this->assertSame([4_000_000_000, 10_000_005], [(int) Purchase::first()->total_amount, $p->fresh()->stock]);

        Livewire::test('opname.create')->call('addProduct', $p->id)->call('setActual', 0, '99999999999999999999')->assertSet('items.0.actual', Limits::STOCK)
            ->set('note', $this->text(300))->call('save', 'post')->assertHasErrors(['note' => 'max'])
            ->set('note', $this->text(200))->call('save', 'post')->assertHasNoErrors();
        $this->assertSame([1, Limits::STOCK], [StockOpname::count(), $p->fresh()->stock]);
    }

    // ===== Pelanggan =====

    /** Daftarnya hanya berubah lewat aksi yang membatasi angkanya, bukan ditulis langsung dari browser. */
    public function test_daftar_barang_pembelian_dan_opname_tidak_bisa_diisi_langsung(): void
    {
        $gula = $this->product();
        foreach (['purchases.create' => 'qty', 'opname.create' => 'actual'] as $page => $field) {
            $c = Livewire::test($page)->call('addProduct', $gula->id);
            $this->assertThrows(fn () => $c->set("items.0.$field", -5), CannotUpdateLockedPropertyException::class);
            $this->assertThrows(fn () => $c->set('items.0.product_id', $gula->id + 1), CannotUpdateLockedPropertyException::class);
        }
        $this->warung();
        $this->assertThrows(fn () => Livewire::test('fnb.ingredients')->call('openIngredient')->set('kind', 'lainnya'), CannotUpdateLockedPropertyException::class);
    }

    public function test_nomor_hp_pelanggan_diperiksa_sama_di_kasir_dan_di_halaman_pelanggan(): void
    {
        Customer::create(['name' => 'Pak Joko', 'phone' => '0812-3456-789']);

        foreach (['0812-3456-789', '08123456789', '+62 812 3456 789', '628123456789'] as $phone) {
            Livewire::test('customers.index')->set('name', 'Pak Budi')->set('phone', $phone)->call('save')->assertHasErrors('phone')->assertSee('Nomor ini sudah dipakai Pak Joko.');
            Livewire::test('sales.pos')->set('showCustomerPicker', true)->call('startNewCustomer')->set('newCustomerName', 'Pak Budi')->set('newCustomerPhone', $phone)->call('createCustomer')->assertHasErrors('newCustomerPhone')->assertSee('Nomor ini sudah dipakai Pak Joko.');
        }
        foreach (['bukan nomor' => 'Nomor HP hanya boleh angka.', str_repeat('8', 21) => 'Nomor HP tidak boleh lebih dari 20 karakter.'] as $phone => $message) {
            Livewire::test('customers.index')->set('name', 'Pak Budi')->set('phone', (string) $phone)->call('save')->assertHasErrors('phone')->assertSee($message);
        }
        Livewire::test('customers.index')->set('name', $this->text(300))->set('note', $this->text(300))->call('save')->assertHasErrors(['name' => 'max', 'note' => 'max']);
        $this->assertSame(1, Customer::count());

        // Kosong tersimpan kosong sungguhan, dan dua pelanggan tanpa nomor bukan nomor kembar
        foreach (['Bu Ani', 'Bu Ina'] as $name) {
            Livewire::test('customers.index')->set('name', $name)->set('phone', ' ')->call('save')->assertHasNoErrors();
        }
        $this->assertSame(2, Customer::whereNull('phone')->whereNull('note')->count());
        Livewire::test('customers.index')->set('name', $this->text(100))->set('phone', str_repeat('8', 20))->set('note', $this->text(200))->call('save')->assertHasNoErrors();
    }

    public function test_nomor_lama_yang_tidak_rapi_tidak_menghalangi_ubah_nama(): void
    {
        $old = Customer::create(['name' => 'Pak Joko', 'phone' => '0812 (rumah)']);
        Customer::create(['name' => 'Bu Ani', 'phone' => '0813']);

        $page = Livewire::test('customers.detail', ['id' => $old->id])->call('openEdit')->set('name', 'Pak Joko Susilo')->call('save')->assertHasNoErrors();
        $this->assertSame(['Pak Joko Susilo', '0812 (rumah)'], [$old->fresh()->name, $old->fresh()->phone]);
        $page->call('openEdit')->set('phone', '0813')->call('save')->assertHasErrors('phone')->set('phone', '')->call('save')->assertHasNoErrors();
        $this->assertNull($old->fresh()->phone);
    }

    public function test_pembayaran_hutang_dari_dua_perangkat_tidak_tercatat_dobel(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        app(SaleService::class)->checkout([['product_id' => $this->product(['selling_price' => 50000])->id, 'qty' => 2]], 0, ['customer_id' => $c->id, 'allow_debt' => true]);

        [$a, $b] = [Livewire::test('customers.detail', ['id' => $c->id])->call('openPayment'), Livewire::test('customers.detail', ['id' => $c->id])->call('openPayment')];
        $a->set('payNote', $this->text(300))->call('recordPayment')->assertHasErrors(['payNote' => 'max'])
            ->set('payNote', $this->text(200))->set('payAmount', 60000)->call('recordPayment')->assertHasNoErrors()->assertSet('showPayment', false);

        // Perangkat kedua masih melihat hutang 100.000
        $b->set('payAmount', 60000)->call('recordPayment')->assertHasErrors('payAmount')->assertSee('Hutangnya baru saja berubah jadi Rp 40.000')
            ->assertSet('payAmount', 40000)->assertSet('showPayment', true);
        $this->assertSame([60000, 40000], [(int) CustomerPayment::sum('amount'), (int) $c->fresh()->debt_balance]);

        $b->call('recordPayment')->assertHasNoErrors();
        $this->assertSame([100000, 0, true], [(int) CustomerPayment::sum('amount'), (int) $c->fresh()->debt_balance, (bool) Sale::first()->is_paid_off]);
    }

    // ===== Struk =====

    public function test_tautan_qr_yang_terlalu_panjang_diberi_tahu_dan_pratinjaunya_tetap_tampil(): void
    {
        Livewire::test('more.receipt')->set('receipt.qr_url', 'https://maps.example/'.$this->text(4000))
            ->assertHasErrors('receipt.qr_url')->assertSee('Tautan ini terlalu panjang')
            ->call('save')->assertHasErrors('receipt.qr_url')
            ->set('receipt.qr_url', 'https://maps.example/toko')->assertHasNoErrors()->assertViewHas('qrSvg')->call('save')->assertHasNoErrors();
        $this->assertSame('https://maps.example/toko', $this->tenant->fresh()->receipt_settings['qr_url']);
    }

    // ===== Warung =====

    public function test_tambah_meja_sekaligus_melanjutkan_nomor_walau_huruf_kecil(): void
    {
        $this->warung();
        DiningTable::create(['name' => 'meja 13', 'area' => 'Utama']);
        DiningTable::create(['name' => 'MEJA 2', 'area' => 'Utama']);

        Livewire::test('fnb.tables-manage')->set('bulkCount', 3)->call('addBulk')->assertHasNoErrors()->assertDispatched('toast', message: '3 meja ditambahkan');
        $this->assertSame(['meja 13', 'MEJA 2', 'Meja 14', 'Meja 15', 'Meja 16'], DiningTable::orderBy('id')->pluck('name')->all());
    }

    public function test_pilihan_menu_dibatasi(): void
    {
        $this->warung();
        $form = Livewire::test('fnb.menu-options')->call('openGroup')->set('groupName', 'Topping')->set('groupMode', 'multiple')
            ->set('groupMax', '99999999999999999999')->set('options.0.name', 'Keju')->set('options.0.price', '5000000000')
            ->call('saveGroup')->assertHasErrors(['groupMax', 'options.0.price']);
        $this->assertSame(0, Modifier::count());
        $form->set('groupMax', '')->set('options.0.price', '3000')->call('saveGroup')->assertHasNoErrors();
        $this->assertSame([3000, null], [Modifier::first()->price, Modifier::first()->group->max_select]);
    }

    public function test_formulir_bahan_dibatasi(): void
    {
        $this->warung();
        $big = '99.999.999.999';
        $form = Livewire::test('fnb.ingredients')->call('openIngredient')->set('name', 'Beras')
            ->set('packSize', $big)->set('packPrice', $big)->set('minStock', $big)->set('stock', $big)
            ->call('saveIngredient')->assertHasErrors(['packSize', 'packPrice', 'minStock', 'stock'])->assertSee('Harga 1 kemasan tidak boleh lebih dari 100.000.000.');
        $form->set('packSize', '0')->call('saveIngredient')->assertHasErrors('packSize')->assertSee('Isi 1 kemasan minimal 1.');
        $this->assertSame(0, Ingredient::count());

        $form->set('packSize', '10.000.000')->set('packPrice', '100.000.000')->set('minStock', '1.000.000.000')->set('stock', '1.000.000.000')->call('saveIngredient')->assertHasNoErrors();
        $i = Ingredient::first();
        $this->assertSame([Limits::PACK_SIZE, Limits::PACK_PRICE, Limits::STOCK], [$i->pack_size, $i->pack_price, $i->stock]);

        // + Stok di atas batas, dan harga per kemasan yang jadi tidak masuk akal karena jumlahnya salah ketik
        Livewire::test('fnb.ingredients')->call('openStock', $i->id, 'restock')->set('qtyIn', '')->set('qty', '10')->call('saveStock')->assertHasErrors('qty')->assertSee('Stok Beras jadi terlalu besar')
            ->set('qty', '1')->set('totalPrice', '500.000')->call('saveStock')->assertHasErrors('qty')->assertSee('per kemasan. Cek lagi jumlah dan harganya');
        $this->assertSame([Limits::STOCK, Limits::PACK_PRICE], [$i->fresh()->stock, $i->fresh()->pack_price]);

        // Hitung sisa bahan yang mahal tetap tersimpan
        $i->update(['pack_size' => 1]);
        $this->assertSame(-2_000_000_000, app(StockControlService::class)->recordCount([$i->id => 0])->fresh()->loss_value);
    }

    public function test_belanja_bahan_yang_terlalu_besar_ditolak_dengan_pesan(): void
    {
        $this->warung();
        $i = $this->gula();
        $row = fn (int $packs, int $size, int $price) => [['ingredient_id' => $i->id, 'packs' => $packs, 'pack_size' => $size, 'pack_price' => $price]];

        $page = Livewire::test('fnb.purchase-create')->set('place', 'Pasar')->set('rows', $row(100_000, 10_000_000, 1000))->call('save')
            ->assertDispatched('toast', message: 'Stok Gula pasir jadi terlalu besar. Cek lagi jumlah dan isi per kemasannya.', type: 'warning');
        $page->set('rows', $row(100, 1000, 100_000_000))->call('save')->assertDispatched('toast', message: 'Total belanja terlalu besar. Cek lagi jumlah dan harganya.', type: 'warning');
        $this->assertSame([0, 1000], [IngredientPurchase::count(), $i->fresh()->stock]);

        $page->set('rows', $row(40, 1000, 100_000_000))->call('save')->assertHasNoErrors();
        $this->assertSame([4_000_000_000, 41_000], [(int) IngredientPurchase::first()->total, $i->fresh()->stock]);

        // Barang pesanan yang diterima lewat jalur yang sama
        $supplier = Supplier::create(['name' => 'Toko Gula']);
        $order = app(IngredientPurchaseService::class)->order(['purchased_on' => now()->toDateString(), 'source' => 'supplier', 'place' => '', 'supplier_id' => $supplier->id], $row(1, 1000, 1000), send: true);
        $item = $order->items()->first();
        Livewire::test('fnb.purchase-receive', ['id' => $order->id])->set("received.{$item->id}.packs", 100_000)->set("received.{$item->id}.pack_size", 10_000_000)->call('receive')
            ->assertDispatched('toast', message: 'Stok Gula pasir jadi terlalu besar. Cek lagi jumlah dan isi per kemasannya.', type: 'warning');
        $this->assertSame(['ordered', 41_000], [$order->fresh()->status, $i->fresh()->stock]);
    }

    public function test_pecahan_di_dapur_dibaca_benar_dan_yang_tidak_terbaca_ditolak(): void
    {
        $this->warung();
        $i = $this->gula(['measures' => null]);
        $menu = $this->product(['name' => 'Es Teh', 'track_stock' => false]);
        $save = fn (string $typed) => Livewire::test('fnb.ingredients')->call('openRecipe', $menu->id)->set('rows.0.ingredient_id', $i->id)->set('rows.0.quantity', $typed)->call('saveRecipe');

        foreach (['0.125' => 0.13, '0,125' => 0.13, '11/2' => 5.5, '1 1/2' => 1.5, '1½' => 1.5, '½' => 0.5, '1.000' => 1000.0, '1.000,5' => 1000.5, '1.5' => 1.5, '2' => 2.0] as $typed => $qty) {
            $save((string) $typed)->assertHasNoErrors();
            $this->assertSame($qty, (float) $menu->recipeItems()->value('quantity'), (string) $typed);
        }
        foreach (['-5', '2 sdm', '1/0', '1,2,3'] as $typed) {
            $save($typed)->assertHasErrors('rows.0')->assertSee('Jumlahnya tidak terbaca');
        }
        $save('100.001')->assertHasErrors('rows.0')->assertSee('Jumlahnya terlalu besar untuk 1 porsi.');
        $this->assertSame(2.0, (float) $menu->recipeItems()->value('quantity'));

        // "Hitung" dengan angka minus dulu mengosongkan stok tanpa pesan
        $count = Livewire::test('fnb.ingredients')->call('openStock', $i->id, 'adjust')->set('qty', '-5')->call('saveStock')->assertHasErrors('qty')->assertSee('Jumlahnya tidak terbaca');
        $this->assertSame(1000, $i->fresh()->stock);
        $count->set('qty', '0')->call('saveStock')->assertHasNoErrors();
        $this->assertSame(0, $i->fresh()->stock);
    }

    public function test_jumlah_kemasan_harus_angka_bulat(): void
    {
        $this->warung();
        $cup = Ingredient::create(['name' => 'Cup', 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => 25000]);
        $menu = $this->product(['name' => 'Es Teh', 'track_stock' => false]);
        $save = fn (string $typed) => Livewire::test('fnb.ingredients')->call('openRecipe', $menu->id)->call('addPack')->set('packs.0.ingredient_id', $cup->id)->set('packs.0.quantity', $typed)->call('saveRecipe');

        $save('0,5')->assertHasErrors('packs.0')->assertSee('Jumlah kemasan harus angka bulat');
        $save('1.000')->assertHasNoErrors();
        $this->assertSame(1000.0, (float) $menu->recipeItems()->value('quantity'));

        Livewire::test('fnb.ingredients')->set('tab', 'kemasan')->call('addOrderPack')->set('orderPacks.0.ingredient_id', $cup->id)->set('orderPacks.0.quantity', '-1')->call('saveOrderPacks')
            ->assertHasErrors('orderPacks.0')->assertSee('Jumlah kemasan harus angka bulat, misalnya 1.')
            ->set('orderPacks.0.quantity', '2')->call('saveOrderPacks');
        $this->assertSame([$cup->id => 2], RecipeService::orderPackaging($this->tenant->fresh()));
    }

    public function test_tanggal_voucher_dan_iklan_yang_tidak_muat_di_database_ditolak(): void
    {
        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@uji.test', 'password' => 'rahasia123']);
        $forms = [
            fn () => Livewire::actingAs($admin, 'admin')->test('admin.vouchers')->call('open')->set('form.code', 'LAMA-SEKALI')->set('form.value', '10'),
            fn () => Livewire::actingAs($admin, 'admin')->test('admin.ads')->call('open')->set('form.advertiser', 'Grosir')->set('form.title', 'Promo')->set('form.url', 'https://a.test'),
        ];
        foreach ($forms as $form) {
            foreach (['form.starts_at', 'form.ends_at'] as $field) {
                foreach (['0002-01-01', '2040-01-01'] as $date) {
                    $form()->set($field, $date)->call('save')->assertHasErrors($field)->assertSee('Tahunnya harus antara 2000 dan 2037');
                }
            }
            $form()->set('form.starts_at', '2026-01-01')->set('form.ends_at', '2037-12-31')->call('save')->assertHasNoErrors();
        }
    }

    public function test_takaran_yang_dihapus_tidak_memindahkan_resep_ke_takaran_lain(): void
    {
        $this->warung();
        $gula = $this->gula();
        $menu = $this->product(['name' => 'Es Teh', 'track_stock' => false]);
        app(RecipeService::class)->saveRecipe($menu, [$gula->id => ['quantity' => 2, 'measure' => 'sdm']]);
        $row = fn () => $menu->recipeItems()->first()->only('measure', 'quantity');

        // Hapus "sdm" (13 g), lalu "sdt" (4 g) dinamai "sdm": resepnya tetap 26 gram
        $page = Livewire::test('fnb.ingredients')->call('openIngredient', $gula->id)->call('removeMeasure', 0)->set('measures.0.name', 'sdm')
            ->call('saveIngredient')->assertHasNoErrors()->assertDispatched('toast', message: 'Bahan disimpan');
        $this->assertSame(['measure' => null, 'quantity' => 26.0], $row());

        // Isi takaran diubah: orangnya diberi tahu berapa resep yang ikut berubah
        app(RecipeService::class)->saveRecipe($menu, [$gula->id => ['quantity' => 2, 'measure' => 'sdm']]);
        $page->call('openIngredient', $gula->id)->set('measures.0.size', '5')->call('saveIngredient')->assertDispatched('toast', message: 'Bahan disimpan. Jumlahnya di 1 resep ikut berubah');
        $this->assertSame(['measure' => 'sdm', 'quantity' => 10.0], $row());

        // Dihapus lalu ditulis lagi dengan nama yang sama: tetap takaran yang sama
        $page->call('openIngredient', $gula->id)->call('removeMeasure', 0)->call('addMeasure', 'sdm')->set('measures.0.size', '15')->call('saveIngredient')->assertHasNoErrors();
        $this->assertSame(['measure' => 'sdm', 'quantity' => 30.0], $row());

        // Terlalu kecil untuk disimpan (dua angka di belakang koma)
        $page->call('openIngredient', $gula->id)->set('measures.0.size', '0,004')->call('saveIngredient')->assertHasErrors('measures.0.size')->assertSee('Isi takaran minimal 0,01.')
            ->set('measures.0.size', '0,01')->call('saveIngredient')->assertHasNoErrors();
        $this->assertSame(0.01, $gula->fresh()->measureSize('sdm'));
    }
}
