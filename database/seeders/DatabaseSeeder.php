<?php

namespace Database\Seeders;

use App\Models\BusinessCost;
use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\LoyaltyProgram;
use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\BranchService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\BusinessType;
use App\Support\KitchenLibrary;
use App\Support\TenantContext;
use Database\Seeders\Demo\Catalog;
use Database\Seeders\Demo\Simulator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo lengkap yang menyerupai pemakaian nyata. Untuk database kosong:
 *   php artisan migrate:fresh --seed
 *
 * Semua akun memakai password "password".
 */
class DatabaseSeeder extends Seeder
{
    protected Carbon $now;
    protected Admin $admin;
    protected string $password = 'password';

    public function run(): void
    {
        // Data contoh berisi akun super-admin & pemilik dengan sandi "password"
        if (app()->isProduction()) {
            throw new RuntimeException('Data contoh tidak boleh dipasang di produksi. Untuk membuat admin: php artisan admin:create email@domain.com --name="Nama"');
        }
        if (Tenant::exists()) {
            throw new RuntimeException('Database sudah berisi data. Jalankan: php artisan migrate:fresh --seed');
        }

        mt_srand(20261029);
        $this->now = now()->copy();
        Cache::flush();

        try {
            $this->admins();
            $this->tokoBerkah();
            $this->warungBuSri();
            $this->otherStores();
            $this->landing();
            $this->ads();
        } finally {
            Simulator::at($this->now);
            Carbon::setTestNow();
            \Carbon\CarbonImmutable::setTestNow();
            TenantContext::clear();
        }
    }

    protected function ago(int $days, int $hour = 9, int $minute = 0): Carbon
    {
        return $this->now->copy()->subDays($days)->setTime($hour, $minute);
    }

    protected function admins(): void
    {
        Simulator::at($this->ago(200));
        $this->admin = Admin::create(['name' => 'Super Admin Tosellba', 'email' => 'admin@stoko.test', 'password' => 'password']);
        Admin::create(['name' => 'Nadia Putri (Support)', 'email' => 'support@stoko.test', 'password' => 'password']);
    }

    protected function user(string $name, string $email, ?string $phone, Carbon $at): User
    {
        Simulator::at($at);
        $u = User::create(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => $this->password]);
        $u->forceFill(['email_verified_at' => $at])->save();

        return $u;
    }

    protected function store(User $owner, array $data, Carbon $at, int $trialDays = 14): Tenant
    {
        Simulator::at($at);
        $tenant = Tenant::create($data + [
            'slug'                => Str::slug($data['name']).'-'.Str::lower(Str::random(4)),
            'owner_user_id'       => $owner->id,
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => $at->copy()->addDays($trialDays),
        ]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $owner->current_tenant_id ?? $tenant->id])->save();

        return $tenant;
    }

    protected function staff(Tenant $tenant, User $user, string $role): void
    {
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'role' => $role]);
        $user->forceFill(['current_tenant_id' => $user->current_tenant_id ?? $tenant->id])->save();
    }

    /** Pembayaran langganan bulanan lewat PaymentService (masa aktif ikut diperpanjang). */
    protected function pay(Tenant $tenant, array $daysAgo): void
    {
        TenantContext::clear();
        foreach ($daysAgo as $d) {
            Simulator::at($this->ago($d, 19, mt_rand(0, 59)));
            $payment = Payment::create([
                'tenant_id' => $tenant->id,
                'order_id'  => 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'plan'      => 'lengkap',
                'amount'    => \App\Support\PlanLimits::price('lengkap', $tenant),
                'status'    => 'pending',
                'gateway'   => 'midtrans',
            ]);
            Simulator::at(now()->addMinutes(mt_rand(2, 9)));
            app(PaymentService::class)->markPaid($payment);
            $tenant->refresh();
        }
    }

    /** Barang toko kelontong dari katalog. $only = indeks katalog yang dijual (null = semua). */
    protected function retailCatalog(Simulator $sim, ?array $only = null, int $jitter = 0, array $neglect = []): void
    {
        TenantContext::set($sim->tenant, 'owner');
        $categories = [];
        $seq = [];
        foreach (Catalog::RETAIL as $i => [$name, $cat, $unit, $buy, $sell, $w, $supplier, $life, $hasBarcode, $max]) {
            if ($only !== null && ! in_array($i, $only, true)) {
                continue;
            }
            $categories[$cat] ??= Category::create(['name' => $cat]);
            $code = Catalog::CATEGORIES[$cat];
            $seq[$code] = ($seq[$code] ?? 0) + 1;
            $sell += $jitter ? [-$jitter, 0, 0, $jitter][mt_rand(0, 3)] : 0;

            $p = Product::create([
                'category_id'    => $categories[$cat]->id,
                'sku'            => $code.'-'.str_pad((string) $seq[$code], 3, '0', STR_PAD_LEFT),
                'barcode'        => $hasBarcode ? Catalog::ean13($i + 1) : null,
                'name'           => $name,
                'unit'           => $unit,
                'purchase_price' => $buy,
                'selling_price'  => max($sell, $buy + 500),
                'stock'          => 0,
                'min_stock'      => max(3, (int) round($w * 1.2)),
                'has_expiry'     => $life !== null,
            ]);
            // Toko kecil punya supplier lebih sedikit: sembako/gas ke agen sembako, sisanya ke grosir
            $key = match (true) {
                (bool) $sim->supplierId($supplier) => $supplier,
                in_array($supplier, ['sembako', 'gas'], true) && $sim->supplierId('sembako') => 'sembako',
                default => $sim->supplierId('grosir') ? 'grosir' : null,
            };
            $sim->track($p->refresh(), $w, $max, $key, $life, in_array($name, $neglect, true));
        }
    }

    /** Menu F&B: warung mie & seblak + HPP supaya laporan untung terisi. */
    protected function sampleMenu(Simulator $sim): void
    {
        TenantContext::set($sim->tenant, 'owner');
        $groups = [];
        foreach (Catalog::WARUNG_MODIFIERS as $name => [$required, $max, $options]) {
            $groups[$name] = ModifierGroup::create([
                'name' => $name, 'is_required' => $required, 'min_select' => $required ? 1 : 0,
                'max_select' => $max, 'sort_order' => count($groups),
            ]);
            foreach ($options as $i => [$opt, $price]) {
                $groups[$name]->modifiers()->create(['name' => $opt, 'price' => $price, 'sort_order' => $i]);
            }
        }
        foreach (Catalog::WARUNG_MENU as $cat => $menu) {
            $category = Category::create([
                'name' => $cat, 'display_mode' => $cat === Catalog::WARUNG_PRASMANAN ? Category::MODE_PRASMANAN : Category::MODE_GRID,
            ]);
            foreach ($menu as [$name, $price, $mods]) {
                $p = Product::create([
                    'category_id' => $category->id, 'name' => $name, 'unit' => 'porsi',
                    'purchase_price' => 0, 'selling_price' => $price, 'stock' => 0, 'track_stock' => false,
                ]);
                foreach ($mods as $i => $g) {
                    $p->modifierGroups()->attach($groups[$g]->id, ['sort_order' => $i]);
                }
            }
        }

        $weights = [
            'Mie Ayam' => 10, 'Mie Ayam Bakso' => 8, 'Bakso Urat' => 6, 'Seblak Original' => 9, 'Ayam Geprek' => 9,
            'Es Teh Manis' => 14, 'Jeruk' => 6, 'Kopi Hitam' => 4, 'Nasi Putih' => 6, 'Kerupuk' => 5, 'Telur Ceplok' => 4,
        ];
        $this->trackMenu($sim, $weights, 0.4);
    }

    protected function coffeeMenu(Simulator $sim): void
    {
        TenantContext::set($sim->tenant, 'owner');
        $groups = [];
        $order = 0;
        foreach (Catalog::COFFEE_MODIFIERS as $key => [$name, $required, $max, $options]) {
            $g = ModifierGroup::create([
                'name' => $name, 'is_required' => $required, 'min_select' => $required ? 1 : 0,
                'max_select' => $max, 'sort_order' => $order++,
            ]);
            foreach ($options as $i => [$opt, $price]) {
                $g->modifiers()->create(['name' => $opt, 'price' => $price, 'sort_order' => $i]);
            }
            $groups[$key] = $g;
        }

        $categories = [];
        $weights = [];
        foreach (Catalog::COFFEE_MENU as [$name, $cat, $price, $hpp, $w, $mods]) {
            $categories[$cat] ??= Category::create(['name' => $cat, 'display_mode' => Category::MODE_GRID]);
            $p = Product::create([
                'category_id' => $categories[$cat]->id, 'name' => $name, 'unit' => 'cup',
                'purchase_price' => $hpp, 'selling_price' => $price, 'stock' => 0, 'track_stock' => false,
            ]);
            foreach ($mods as $i => $key) {
                $p->modifierGroups()->attach($groups[$key]->id, ['sort_order' => $i]);
            }
            $weights[$name] = $w;
        }
        $this->trackMenu($sim, $weights, null);
    }

    protected function trackMenu(Simulator $sim, array $weights, ?float $hppRatio): void
    {
        TenantContext::set($sim->tenant, 'owner');
        foreach (Product::with(['category', 'modifierGroups.modifiers'])->get() as $p) {
            if ($hppRatio !== null && ! $p->purchase_price) {
                $p->forceFill(['purchase_price' => (int) round($p->selling_price * $hppRatio, -2)])->save();
            }
            $sim->track($p, $weights[$p->name] ?? 3, 2);
        }
    }

    // ---------------------------------------------------------------------------------
    // Akun demo utama: Pak Madun — toko kelontong + cabang + kedai kopi
    // ---------------------------------------------------------------------------------

    protected function tokoBerkah(): void
    {
        $owner = $this->user('Madun Hidayat', 'owner@toko.test', '0812-3045-7781', $this->ago(122, 20));
        $rizal = $this->user('Rizal Firmansyah', 'rizal@toko.test', '0857-4412-0938', $this->ago(118, 10));
        $ana   = $this->user('Ana Lestari', 'kasir@toko.test', '0896-7012-5544', $this->ago(118, 10, 30));
        $dewi  = $this->user('Dewi Puspitasari', 'dewi@toko.test', '0813-9930-2217', $this->ago(90, 15));

        $main = $this->store($owner, [
            'name'           => 'Toko Berkah',
            'phone'          => '0812-3045-7781',
            'address'        => 'Jl. Kalijudan No. 45, Mulyorejo, Surabaya',
            'latitude'       => -7.2575160,
            'longitude'      => 112.7790450,
            'receipt_footer' => "Terima kasih sudah belanja di Toko Berkah.\nBarang yang sudah dibeli tidak dapat ditukar.",
        ], $this->ago(122, 20, 15));
        $this->staff($main, $rizal, 'admin');
        $this->staff($main, $ana, 'kasir');
        $this->staff($main, $dewi, 'kasir');
        $this->pay($main, [108, 78, 48, 18]);

        $sim = new Simulator($main, $owner, [[$ana, 6, 14], [$dewi, 14, 22]], $this->now);
        foreach (Catalog::SUPPLIERS as $key => $s) {
            $sim->addSupplier($key, $s);
        }
        $this->retailCatalog($sim, neglect: Catalog::NEGLECTED);
        // Barang lama yang sudah tidak dijual (tetap tersimpan untuk riwayat)
        Product::create([
            'name' => 'Frutang Jeruk 350 ml', 'sku' => 'MNM-099', 'barcode' => Catalog::ean13(500), 'unit' => 'botol',
            'purchase_price' => 2700, 'selling_price' => 3500, 'stock' => 0, 'is_active' => false,
            'category_id' => Category::where('name', 'Minuman')->value('id'),
        ]);
        $sim->addCustomers([
            ['Bu Rahayu', '0812-3311-0921', 'Rumah depan masjid, langganan beras'],
            ['Pak Darto', '0857-2290-1173', 'Tukang becak pangkalan, bon rokok'],
            ['Mbak Yuli', '0813-5567-8820', 'Kos Gang 3 nomor 12'],
            ['Pak RT Sugeng', '0821-4006-7731', 'Belanja kebutuhan pos ronda'],
            ['Bu Wati Catering', '0838-1129-6610', 'Ambil telur & minyak tiap minggu'],
            ['Mas Ferry', '0895-6631-2208', 'Ojol, sering bon kopi'],
            ['Bu Hartini', '0812-7743-1055', null],
            ['Ibu Sumi', '0856-3390-4471', 'Warung nasi sebelah'],
            ['Pak Bambang', '0811-3320-9987', null],
            ['Mbak Nisa', '0878-5521-3346', 'Bayar QRIS biasanya'],
            ['Koh Hendra', '0812-1188-7720', 'Toko bangunan seberang'],
            ['Bu Lastri', '0857-0662-1194', null],
            ['Dika', '0896-4410-2275', 'Anak kos teknik'],
            ['Pak Slamet', '0838-5712-0094', 'Juga supplier gas'],
        ], 6);
        $this->loyalty($main, 10000, 100, 20, $this->ago(61, 8));
        $sim->openingStock($this->ago(61, 7));
        $sim->run($this->ago(60, 0), [
            'per_day' => [26, 40], 'opname' => true, 'late_days' => 8, 'debt' => true,
        ]);
        $this->shiftHistory($main, [[$ana, 6, 14, 200000], [$dewi, 14, 22, 150000]], 21);
        // Hitung rak minuman & susu kemarin malam, dan draft pesanan untuk besok
        $sim->opname($this->now->copy()->subDay()->setTime(21, 40), 10, 'Cek rak minuman & susu');
        $sim->opname($this->now->copy()->subMinutes(20), 6, 'Hitung gudang belakang (belum selesai)', posted: false);
        $sim->purchase($this->now->copy()->subMinutes(35), 'sembako', array_filter([
            $this->productId('Telur Ayam Negeri') => 15,
            $this->productId('Minyakita 1 L') => 24,
            $this->productId('Gula Pasir Gulaku 1 kg') => 20,
        ]), 'draft', 'Tunggu konfirmasi harga telur dari UD Makmur');
        $this->costs($main, ['rent' => [12_000_000, 'year'], 'salary' => [1_800_000, 'month'], 'utilities' => [400_000, 'month'], 'internet' => [150_000, 'month'], 'Kantong plastik' => [50_000, 'week']], 35_000_000);
        $sim->finish();

        // Cabang Rungkut: katalog disalin dari pusat (tanpa stok), lalu stok awal sendiri
        Simulator::at($this->ago(50, 14));
        TenantContext::clear();
        $main->refresh();
        $branch = app(BranchService::class)->create($owner, $main, [
            'name' => 'Toko Berkah Rungkut', 'phone' => '0812-3045-7790',
            'address' => 'Jl. Rungkut Madya No. 120, Rungkut, Surabaya', 'latitude' => -7.3265210, 'longitude' => 112.7690830,
        ], copyCatalog: true);
        // Masa aktif saat cabang dibuat (data pusat di atas sudah berisi pembayaran sampai hari ini)
        $branch->forceFill([
            'receipt_footer'       => 'Terima kasih. Toko Berkah Rungkut buka 06.00–22.00.',
            'subscription_ends_at' => $this->ago(48, 19),
        ])->save();
        $rina = $this->user('Rina Wulandari', 'rina@toko.test', '0813-3378-6602', $this->ago(49, 9));
        $this->staff($branch, $rina, 'kasir');
        $this->staff($branch, $ana, 'kasir');
        $this->pay($branch, [48, 18]);

        $bsim = new Simulator($branch, $owner, [[$rina, 6, 15], [$ana, 15, 22]], $this->now);
        $bsim->addSupplier('sembako', ['UD Makmur Sentosa', '0813-3021-4477', 'Jl. Kapasan No. 112, Simokerto, Surabaya', 'Sama dengan pusat', [2, 5]]);
        $bsim->addSupplier('grosir', ['Grosir Rungkut Jaya', '0812-3060-1149', 'Jl. Rungkut Asri Timur No. 8, Surabaya', 'Semua barang selain sembako', [1, 3, 5]]);
        TenantContext::set($branch, 'owner');
        $weights = collect(Catalog::RETAIL)->mapWithKeys(fn ($r) => [$r[0] => $r]);
        foreach (Product::where('is_active', true)->get() as $p) {
            $r = $weights[$p->name] ?? null;
            $bsim->track($p, $r ? max(1, intdiv($r[5] * 2, 3)) : 1, $r[9] ?? 1, in_array($r[6] ?? '', ['sembako', 'gas'], true) ? 'sembako' : 'grosir', $r[7] ?? null);
        }
        $bsim->addCustomers([
            ['Bu Nanik', '0812-5590-3321', 'Perumahan Rungkut Asri'],
            ['Pak Yanto Satpam', '0857-1102-6645', 'Satpam kompleks, bon kopi'],
            ['Mbak Laras', '0813-2207-9930', null],
            ['Bu Endah', '0821-7745-1180', null],
        ], 2);
        $bsim->openingStock($this->ago(49, 7));
        $bsim->run($this->ago(48, 0), ['per_day' => [12, 20], 'opname' => true, 'debt' => true]);
        $bsim->finish();

        // Usaha kedua (bukan cabang): kedai kopi dengan menu & pilihan sendiri
        Simulator::at($this->ago(26, 13));
        TenantContext::clear();
        $main->refresh();
        $kedai = Tenant::create([
            'name' => 'Kedai Kopi Berkah', 'slug' => 'kedai-kopi-berkah-'.Str::lower(Str::random(4)),
            'business_type' => BusinessType::FNB, 'owner_user_id' => $owner->id,
            'phone' => '0812-3045-7795', 'address' => 'Jl. Manyar Kertoarjo No. 18, Gubeng, Surabaya',
            'latitude' => -7.2805330, 'longitude' => 112.7650470,
            'receipt_footer' => 'Follow IG @kedaikopiberkah. Wifi: berkah2026',
            'subscription_plan' => $main->subscription_plan, 'subscription_status' => $main->subscription_status,
            'trial_ends_at' => null, 'subscription_ends_at' => $this->ago(18, 19),
        ]);
        TenantUser::create(['tenant_id' => $kedai->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $fajar = $this->user('Fajar Nugroho', 'fajar@toko.test', '0895-3380-1267', $this->ago(25, 11));
        $sinta = $this->user('Sinta Maharani', 'sinta@toko.test', '0812-6610-2289', $this->ago(25, 11, 20));
        $this->staff($kedai, $fajar, 'kasir');
        $this->staff($kedai, $sinta, 'kasir');
        $this->pay($kedai, [18]);

        $ksim = new Simulator($kedai, $owner, [[$fajar, 7, 15], [$sinta, 15, 24]], $this->now);
        $this->coffeeMenu($ksim);
        $this->sampleRecipes($owner, $this->ago(24, 10));
        $ksim->run($this->ago(23, 0), ['per_day' => [28, 45], 'hours' => 'coffee']);
        $this->warungRestockHistory($owner, 23);
        $this->shiftHistory($kedai, [[$fajar, 7, 15, 300000], [$sinta, 15, 24, 300000]], 10);
        $ksim->finish();
    }

    protected function productId(string $name): ?int
    {
        return Product::where('name', $name)->value('id');
    }

    // ---------------------------------------------------------------------------------
    // Akun demo F&B: Bu Sri — warung mie & seblak
    // ---------------------------------------------------------------------------------

    protected function warungBuSri(): void
    {
        $owner = $this->user('Sri Wahyuni', 'warung@toko.test', '0812-2701-5530', $this->ago(76, 8));
        $tini  = $this->user('Tini Rahmawati', 'kasirwarung@toko.test', '0857-2266-0913', $this->ago(70, 10));
        $tenant = $this->store($owner, [
            'name' => 'Warung Bu Sri', 'business_type' => BusinessType::FNB, 'phone' => '0812-2701-5530',
            'address' => 'Jl. Kaliurang Km 5 No. 21, Caturtunggal, Sleman', 'latitude' => -7.7520470, 'longitude' => 110.3830120,
            'receipt_footer' => 'Matur nuwun. Pesan antar: WA 0812-2701-5530',
        ], $this->ago(76, 8, 20));
        $this->staff($tenant, $tini, 'kasir');
        $this->pay($tenant, [63, 33, 3]);

        $sim = new Simulator($tenant, $owner, [[$tini, 11, 21]], $this->now);
        $this->sampleMenu($sim);
        $this->warungOjol();
        $this->sampleRecipes($owner, $this->ago(46, 10));
        $sim->addCustomers([
            ['Dimas Pratama', '0812-6620-1145', 'Mahasiswa UGM, mie ayam tiap siang'],
            ['Bu Ratna', '0857-3301-2290', 'Pesan seblak level 5'],
            ['Mas Yoga', '0813-4470-8812', null],
            ['Nadia', '0896-1180-3327', 'Es teh tanpa gula'],
            ['Pak Harjo', '0821-5503-6614', 'Langganan bakso urat'],
            ['Salsa', '0878-2290-4418', null],
            ['Kevin', '0812-9033-1176', 'Anak kos sebelah'],
            ['Bu Endang', '0856-7712-0039', 'Ambil 10 bungkus tiap Jumat'],
        ], 0);
        $this->loyalty($tenant, 10000, 100, 10, $this->ago(46, 9));
        $sim->run($this->ago(45, 0), ['per_day' => [30, 48], 'hours' => 'fnb']);
        $this->warungRestockHistory($owner, 45);
        $this->shiftHistory($tenant, [[$tini, 11, 21, 150000]], 21);
        $this->warungTables($tenant, $tini);
        $this->costs($tenant, ['rent' => [15_000_000, 'year'], 'salary' => [4_000_000, 'month'], 'utilities' => [600_000, 'month'], 'gas' => [800_000, 'month'], 'internet' => [200_000, 'month']], 40_000_000);
        $sim->finish();
    }

    /**
     * Biaya rutin & modal awal untuk Analisa usaha.
     *
     * @param  array<string, array{0:int, 1:string}>  $costs  [jenis bawaan atau nama biaya => [jumlah, seberapa sering]]
     */
    protected function costs(Tenant $tenant, array $costs, int $capital): void
    {
        TenantContext::set($tenant, 'owner');
        $presets = BusinessCost::presets();
        $items = collect($costs)->map(fn ($c, $k) => ['kind' => isset($presets[$k]) ? $k : 'other', 'name' => $presets[$k] ?? $k, 'amount' => $c[0], 'period' => $c[1]])->values()->all();
        BusinessCost::updateOrCreate(['month' => $this->now->copy()->subMonthsNoOverflow(2)->format('Y-m')], ['items' => $items]);
        $tenant->forceFill(['startup_capital' => $capital])->save();
    }

    protected function loyalty(Tenant $tenant, int $earnPer, int $pointValue, int $minRedeem, Carbon $at): void
    {
        Simulator::at($at);
        TenantContext::set($tenant, 'owner');
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => $earnPer, 'point_value' => $pointValue, 'min_redeem' => $minRedeem]);
    }

    /**
     * Riwayat shift kasir: buka sesuai jam jaga, tutup dengan uang dihitung (sesekali selisih kecil).
     * Shift kasir yang sedang jaga sekarang dibiarkan terbuka.
     *
     * @param  list<array{0:User,1:int,2:int,3:int}>  $shifts  [kasir, jam mulai, jam selesai, uang awal]
     */
    protected function shiftHistory(Tenant $tenant, array $shifts, int $days): void
    {
        $service = app(ShiftService::class);
        for ($d = $days; $d >= 0; $d--) {
            foreach ($shifts as [$user, $from, $to, $cash]) {
                $open = $this->ago($d, $from)->subMinutes(mt_rand(3, 15));
                $close = $this->ago($d, min($to, 23), $to >= 24 ? 55 : mt_rand(5, 20));
                if ($open->gt($this->now) || ($d > 0 && mt_rand(1, 100) <= 8)) {
                    continue; // belum mulai, atau lupa buka shift
                }
                Simulator::at($open);
                TenantContext::set($tenant, 'kasir');
                $shift = CashierShift::create(['user_id' => $user->id, 'opened_at' => now(), 'opening_cash' => $cash]);
                if ($close->gt($this->now)) {
                    continue; // sedang jaga
                }
                Simulator::at($close);
                $expected = $service->summary($shift)['expected'];
                $diff = [0, 0, 0, 0, 0, 0, -2000, -5000, 1000, 500, -10000][mt_rand(0, 10)];
                $service->close($shift, max(0, $expected + $diff), $diff < -4000 ? ['Uang dipakai beli es batu, lupa dicatat', 'Kembalian salah hitung'][mt_rand(0, 1)] : null);
            }
        }
    }

    /**
     * Bahan, takaran, resep, dan kemasan dari contoh umum (config/fnb_library.php), sama seperti tombol "Isi dari contoh".
     * Dipasang sebelum simulasi penjualan supaya HPP dan stok bahan ikut berjalan. TenantContext sudah di warung.
     */
    protected function sampleRecipes(User $owner, Carbon $at): void
    {
        Simulator::at($at);
        Auth::guard('web')->setUser($owner);
        $service = app(RecipeService::class);

        KitchenLibrary::apply(Product::all(), perOrder: true);
        foreach (Ingredient::all() as $ing) {
            $service->adjust($ing, $ing->min_stock * 3, 'Stok awal');
        }
    }

    /**
     * Belanja bahan tiap 3 hari selama simulasi (jumlahnya mengikuti pemakaian), lalu hitung stok terakhir.
     * Dibuat setelah simulasi karena pemakaian baru diketahui setelah penjualan terjadi.
     */
    protected function warungRestockHistory(User $owner, int $days): void
    {
        $service = app(RecipeService::class);
        Auth::guard('web')->setUser($owner);
        $trips = range($days - 1, 1, 3);
        foreach (Ingredient::all() as $ing) {
            $used = -(int) IngredientMovement::where('ingredient_id', $ing->id)->where('type', 'out')->sum('quantity');
            $perTrip = (int) ceil($used / max(1, count($trips)) / $ing->pack_size) * $ing->pack_size;
            foreach ($trips as $i => $d) {
                if ($perTrip <= 0) {
                    break;
                }
                Simulator::at($this->ago($d, 7, mt_rand(0, 40)));
                // Harga pasar naik-turun sedikit; cabai paling liar
                $swing = $ing->name === 'Cabai rawit' ? mt_rand(85, 140) : mt_rand(96, 106);
                $price = (int) round($perTrip / $ing->pack_size * $ing->pack_price * $swing / 100, -2);
                $service->restock($ing->fresh(), $perTrip, $price, ['Pasar Demangan', 'Toko bahan Pak Joko', 'Grosir Sumber Rejeki'][$i % 3]);
            }
        }

        // Hitung stok kemarin malam: sebagian sengaja menipis supaya peringatan terlihat
        Simulator::at($this->now->copy()->subDay()->setTime(21, 30));
        foreach (Ingredient::all() as $ing) {
            $low = in_array($ing->name, ['Cabai rawit', 'Telur puyuh', 'Teh celup'], true);
            $target = $low ? (int) round($ing->min_stock * mt_rand(40, 90) / 100) : (int) round($ing->min_stock * mt_rand(150, 400) / 100);
            $service->adjust($ing->fresh(), $target, 'Hitung stok mingguan');
        }
    }

    /** Harga ojol Bu Sri: GoFood & GrabFood naik 25% (komisi ±20%), es teh dipatok pas. TenantContext sudah di warung. */
    protected function warungOjol(): void
    {
        $channels = SalesChannel::forTenant();
        $channels['gofood']->update(['is_active' => true, 'markup_percent' => 25, 'round_to' => 500]);
        $channels['grabfood']->update(['is_active' => true, 'markup_percent' => 25, 'round_to' => 1000]);
        Product::where('name', 'Es Teh Manis')->first()?->channelPrices()->createMany([
            ['channel' => 'gofood', 'price' => 6000],
            ['channel' => 'grabfood', 'price' => 6000],
        ]);
    }

    /** Meja + pesanan yang sedang berjalan saat demo dibuka (papan pesanan & tagihan tidak kosong). */
    protected function warungTables(Tenant $tenant, User $kasir): void
    {
        TenantContext::set($tenant, 'kasir');
        Simulator::at($this->ago(40, 10));
        $tables = collect(range(1, 8))->map(fn ($n) => DiningTable::create(['name' => 'Meja '.$n]));
        DiningTable::create(['name' => 'Lesehan A']);

        $menu = Product::with('modifierGroups.modifiers')->get()->keyBy('name');
        // Pilihan wajib (level, kuah, es/panas) diisi opsi pertama
        $line = function (string $name, int $qty = 1, ?string $note = null) use ($menu): array {
            $p = $menu[$name];
            $mods = $p->modifierGroups->filter(fn ($g) => $g->minRequired() > 0)
                ->mapWithKeys(fn ($g) => [$g->modifiers->first()->id => 1])->all();

            return ['product_id' => $p->id, 'qty' => $qty, 'note' => $note, 'modifiers' => $mods];
        };
        $at = fn (int $minutesAgo) => Simulator::at($this->now->copy()->subMinutes($minutesAgo));
        $orders = app(OrderService::class);
        $sales = app(SaleService::class);

        // Kasir: makan dulu bayar nanti, sudah diantar
        $at(32);
        Auth::guard('web')->setUser($kasir);
        $sales->checkout([$line('Ayam Geprek', 2), $line('Nasi Putih', 2), $line('Es Teh Manis', 2)], 0, [
            'order_type' => 'dine_in', 'dining_table_id' => $tables[2]->id, 'pay_later' => true, 'kitchen' => true,
        ])->forceFill(['fulfillment_status' => 'served'])->save();

        // Pembeli pesan dari QR meja: sedang dimasak & baru masuk (belum bayar)
        Auth::guard('web')->forgetUser();
        $at(14);
        $orders->placeSelfOrder($tables[4], [$line('Seblak Original', 1, 'pedas dipisah'), $line('Jeruk')], null)
            ->forceFill(['fulfillment_status' => 'preparing'])->save();

        // Kasir: bungkus, sudah bayar, siap diambil
        $at(9);
        Auth::guard('web')->setUser($kasir);
        $sales->checkout([$line('Mie Ayam', 3, 'satu tanpa sawi')], 50000, [
            'order_type' => 'takeaway', 'customer_label' => 'Bu Ani', 'kitchen' => true,
        ])->forceFill(['fulfillment_status' => 'ready'])->save();
        Auth::guard('web')->forgetUser();

        // Pesanan dari meja yang baru masuk
        $at(3);
        $orders->placeSelfOrder($tables[1], [$line('Mie Ayam Bakso', 2), $line('Es Teh Manis', 2)], 'Dimas');
    }

    // ---------------------------------------------------------------------------------
    // Pendaftar lain: variasi status langganan untuk panel Super Admin
    // ---------------------------------------------------------------------------------

    protected function otherStores(): void
    {
        $count = count(Catalog::RETAIL);
        $pick = function (int $n) use ($count): array {
            $ids = range(0, $count - 1);
            shuffle($ids);
            // Barang paling laku selalu ada
            return array_values(array_unique(array_merge([0, 8, 16, 18, 19, 28], array_slice($ids, 0, $n))));
        };

        // 1. Toko kelontong berbayar, 3 bulan
        $aminah = $this->user('Hj. Aminah Zahro', 'aminah@toko.test', '0813-3150-6672', $this->ago(95, 19));
        $t = $this->store($aminah, [
            'name' => 'Toko Sumber Rejeki', 'phone' => '0813-3150-6672',
            'address' => 'Jl. Raya Gedangan No. 7, Gedangan, Sidoarjo', 'latitude' => -7.3940550, 'longitude' => 112.7270330,
        ], $this->ago(95, 19, 30));
        $lukman = $this->user('Lukman Hakim', 'lukman@toko.test', '0857-3318-2240', $this->ago(80, 10));
        $this->staff($t, $lukman, 'kasir');
        $this->pay($t, [81, 51, 21]);
        $this->smallRetail($t, $aminah, [[$lukman, 7, 15]], $pick(34), 32, [10, 16], ['Grosir Gedangan', 'UD Sido Makmur']);

        // 2. Warung seblak berbayar
        $nia = $this->user('Nia Kurniasih', 'nia@toko.test', '0821-1844-9031', $this->ago(64, 21));
        $t = $this->store($nia, [
            'name' => 'Warung Seblak Teh Nia', 'business_type' => BusinessType::FNB, 'phone' => '0821-1844-9031',
            'address' => 'Jl. Dipatiukur No. 33, Coblong, Bandung', 'latitude' => -6.8920110, 'longitude' => 107.6170270,
        ], $this->ago(64, 21, 10));
        $euis = $this->user('Euis Komalasari', 'euis@toko.test', '0838-2201-7765', $this->ago(60, 9));
        $this->staff($t, $euis, 'kasir');
        $this->pay($t, [50, 20]);
        $sim = new Simulator($t, $nia, [[$euis, 11, 20]], $this->now);
        $this->sampleMenu($sim);
        $sim->run($this->ago(30, 0), ['per_day' => [18, 28], 'hours' => 'fnb']);
        $sim->finish();

        // 3. Toko Madura 24 jam, pelanggan lama
        $holil = $this->user('Holil Rahman', 'holil@toko.test', '0819-0566-3312', $this->ago(140, 22));
        $t = $this->store($holil, [
            'name' => 'Toko Madura Barokah', 'phone' => '0819-0566-3312',
            'address' => 'Jl. Raya Bekasi Km 18, Cakung, Jakarta Timur', 'latitude' => -6.1990340, 'longitude' => 106.9370180,
            'receipt_footer' => 'Buka 24 jam. Terima kasih.',
        ], $this->ago(140, 22, 5));
        $fauzi = $this->user('Ahmad Fauzi', 'fauzi@toko.test', '0878-1123-0459', $this->ago(130, 12));
        $this->staff($t, $fauzi, 'kasir');
        $this->pay($t, [126, 96, 66, 36, 6]);
        $this->smallRetail($t, $holil, [[$fauzi, 0, 12]], $pick(48), 30, [20, 32], ['Agen Sembako Cakung', 'Grosir Pulogadung']);

        // 4. Trial yang diperpanjang admin, tinggal 2 hari
        $joko = $this->user('Joko Susilo', 'joko@toko.test', '0812-2750-4418', $this->ago(19, 16));
        $t = $this->store($joko, [
            'name' => 'Toko Sembako Pak Joko', 'phone' => '0812-2750-4418',
            'address' => 'Jl. Parangtritis Km 6 No. 88, Sewon, Bantul', 'latitude' => -7.8550260, 'longitude' => 110.3600410,
        ], $this->ago(19, 16, 20));
        Simulator::at($this->ago(5, 10, 12));
        $t->forceFill(['trial_ends_at' => $this->now->copy()->addDays(2)->setTime(16, 20)])->save();
        $this->log('tenant.extend_trial', $t->name, ['hari' => 7, 'berakhir' => $t->trial_ends_at->toDateString()], $t);
        $this->smallRetail($t, $joko, [], $pick(20), 17, [5, 9], ['Toko Grosir Sewon']);

        // 5. Warung mie baru coba trial
        $cakri = $this->user('Riyanto', 'cakri@toko.test', '0856-4870-2213', $this->ago(4, 9));
        $t = $this->store($cakri, [
            'name' => 'Mie Ayam Cak Ri', 'business_type' => BusinessType::FNB, 'phone' => '0856-4870-2213',
            'address' => 'Jl. Soekarno Hatta No. 12, Lowokwaru, Malang', 'latitude' => -7.9420150, 'longitude' => 112.6200370,
        ], $this->ago(4, 9, 15));
        $sim = new Simulator($t, $cakri, [], $this->now);
        $this->sampleMenu($sim);
        $sim->run($this->ago(3, 0), ['per_day' => [14, 22], 'hours' => 'fnb']);
        $sim->finish();

        // 6. Langganan habis, turun ke Paket Gratis (dengan iklan), coba upgrade tapi gagal bayar
        $endang = $this->user('Endang Sulistyowati', 'endang@toko.test', '0815-6602-3390', $this->ago(62, 18));
        $t = $this->store($endang, [
            'name' => 'Toko Kelontong Bu Endang', 'phone' => '0815-6602-3390',
            'address' => 'Jl. Pandanaran No. 50, Semarang Tengah, Semarang', 'latitude' => -6.9840210, 'longitude' => 110.4170550,
        ], $this->ago(62, 18, 30));
        $this->pay($t, [48]);
        $sim = $this->smallRetail($t, $endang, [], $pick(26), 44, [8, 12], ['Grosir Johar']);
        TenantContext::clear();
        Simulator::at($this->ago(17, 6));
        $t->refresh()->lapse();
        Simulator::at($this->ago(3, 20, 14));
        Payment::create([
            'tenant_id' => $t->id, 'order_id' => 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'plan' => 'lengkap', 'amount' => \App\Support\PlanLimits::price('lengkap', $t), 'status' => 'failed', 'gateway' => 'midtrans',
        ]);

        // 7. Trial habis 2 hari lalu (turun ke Gratis), sedang checkout Paket Lengkap
        $made = $this->user('Made Wirawan', 'made@toko.test', '0817-3390-5521', $this->ago(16, 14));
        $t = $this->store($made, [
            'name' => 'Kopi Senja', 'business_type' => BusinessType::FNB, 'phone' => '0817-3390-5521',
            'address' => 'Jl. Teuku Umar No. 21, Denpasar Barat, Denpasar', 'latitude' => -8.6780330, 'longitude' => 115.2050120,
        ], $this->ago(16, 14, 10));
        // Transaksi berhenti saat trial berakhir (2 hari lalu)
        $sim = new Simulator($t, $made, [], $t->trial_ends_at->copy());
        $this->coffeeMenu($sim);
        $sim->run($this->ago(15, 0), ['per_day' => [10, 18], 'hours' => 'coffee']);
        $sim->finish();
        Simulator::at($t->trial_ends_at->copy()->addHour());
        $t->refresh()->lapse();
        Simulator::at($this->now->copy()->subHours(2));
        Payment::create([
            'tenant_id' => $t->id, 'order_id' => 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'plan' => 'lengkap', 'amount' => \App\Support\PlanLimits::price('lengkap', $t), 'status' => 'pending',
            'gateway' => 'midtrans', 'snap_token' => Str::uuid()->toString(),
        ]);

        // 8. Pendaftar mencurigakan: akun ditangguhkan & toko disuspend
        $rudi = $this->user('Rudi Hartono', 'rudi.abadi@toko.test', '0812-0000-1234', $this->ago(9, 2, 40));
        $t = $this->store($rudi, [
            'name' => 'Toko Abadi Jaya', 'phone' => '0812-0000-1234',
            'address' => 'Jl. Perintis Kemerdekaan Km 9, Tamalanrea, Makassar', 'latitude' => -5.1350440, 'longitude' => 119.4900210,
        ], $this->ago(9, 2, 45));
        $this->smallRetail($t, $rudi, [], [0, 8, 16], 0, [0, 0], []);
        Simulator::at($this->ago(7, 11, 5));
        $rudi->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Pendaftaran ganda dengan data palsu, terindikasi spam'])->save();
        $this->log('user.suspend', $rudi->email, ['alasan' => $rudi->suspended_reason], $rudi);
        Simulator::at($this->ago(7, 11, 6));
        $t->forceFill(['subscription_status' => Tenant::SUSPENDED])->save();
        $this->log('tenant.suspend', $t->name, null, $t);

        // 9. Baru daftar tadi pagi, belum isi barang
        $siska = $this->user('Siska Amelia', 'siska@toko.test', '0822-7701-3346', $this->now->copy()->subHours(5));
        $this->store($siska, [
            'name' => 'Toko Lancar Jaya', 'phone' => '0822-7701-3346',
            'address' => 'Jl. Gatot Subroto No. 5, Medan Petisah, Medan', 'latitude' => -3.5900120, 'longitude' => 98.6500330,
        ], $this->now->copy()->subHours(5)->addMinutes(4));

        // 10. Sudah daftar akun tapi belum membuat toko
        $this->user('Budi Santoso', 'budi.santoso@toko.test', '0813-4455-6677', $this->ago(1, 20, 33));
    }

    /**
     * Toko kelontong kecil: katalog sebagian, 1–2 supplier, beberapa pelanggan.
     *
     * @param  int  $days  lama riwayat transaksi
     * @param  int|null  $until  hari terakhir berjualan (hari lalu), null = sampai sekarang
     */
    protected function smallRetail(Tenant $t, User $owner, array $shifts, array $only, int $days, array $perDay, array $suppliers, ?int $until = null): Simulator
    {
        $sim = new Simulator($t, $owner, $shifts, $until ? $this->ago($until, 21) : $this->now);
        foreach (array_slice($suppliers, 0, 2) as $i => $name) {
            $sim->addSupplier($i === 0 ? 'grosir' : 'sembako', [$name, '08'.mt_rand(11, 59).'-'.mt_rand(1000, 9999).'-'.mt_rand(1000, 9999), null, null, $i === 0 ? [1, 4] : [2, 5]]);
        }
        $this->retailCatalog($sim, $only, 500);
        if ($perDay[1] > 0) {
            $sim->addCustomers([
                ['Bu '.Catalog::FIRST_NAMES[mt_rand(0, 19)], '0812-'.mt_rand(1000, 9999).'-'.mt_rand(1000, 9999), 'Tetangga'],
                ['Pak '.Catalog::FIRST_NAMES[mt_rand(0, 19)], '0857-'.mt_rand(1000, 9999).'-'.mt_rand(1000, 9999), null],
                ['Mbak '.Catalog::FIRST_NAMES[mt_rand(0, 19)], null, null],
            ], 2);
            $start = ($until ?? 0) + $days;
            $sim->openingStock($this->ago($start + 1, 8));
            $sim->run($this->ago($start, 0), ['per_day' => $perDay, 'debt' => true]);
        }
        $sim->finish();

        return $sim;
    }

    protected function log(string $action, string $subject, ?array $changes, $target): void
    {
        AdminActivityLog::create([
            'admin_id' => $this->admin->id, 'action' => $action, 'subject' => $subject,
            'subject_type' => $target ? ($target instanceof Tenant ? 'tenant' : 'user') : null, 'subject_id' => $target?->getKey(),
            'changes' => $changes, 'ip' => '103.147.8.21', 'created_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------------------------
    // Testimoni landing page (FAQ & teks landing memakai bawaan aplikasi)
    // ---------------------------------------------------------------------------------

    /** Iklan contoh dari mitra fiktif (tayang di toko Paket Gratis). */
    protected function ads(): void
    {
        $rows = [
            ['Grosir Sinar Jaya', 'Minyak goreng 2 L lebih murah Rp 3.000', 'Khusus toko kelontong. Gratis antar untuk pesanan di atas Rp 500.000 se-Surabaya.', 'Pesan via WA', 'https://wa.me/6281252809913', ['dashboard', 'reports'], 'retail', 3, 21, null, 9420, 211],
            ['Printer Kasir Murah', 'Printer thermal Bluetooth 58 mm', 'Langsung terhubung ke HP, cocok untuk struk Tosellba. Garansi 1 tahun.', 'Lihat harga', 'https://example.com/printer-thermal-58mm', ['dashboard', 'more'], 'all', 2, 30, null, 12880, 164],
            ['Kemasan Warung', 'Cup & paper bowl sablon logo warung', 'Minimal 500 pcs, desain gratis. Bikin pesanan GoFood lebih rapi.', 'Konsultasi', 'https://example.com/kemasan-warung', ['dashboard', 'reports', 'more'], 'fnb', 2, 14, null, 4310, 96],
            ['Grosir Sinar Jaya', 'Promo gula 1 kg — bulan lalu', 'Promo sudah selesai.', 'Lihat', 'https://wa.me/6281252809913', ['dashboard'], 'retail', 1, 45, 16, 6120, 88],
        ];
        foreach ($rows as [$advertiser, $title, $body, $cta, $url, $placements, $audience, $weight, $startedAgo, $endedAgo, $impressions, $clicks]) {
            Simulator::at($this->ago($startedAgo, 10));
            $ad = \App\Models\Ad::create(compact('advertiser', 'title', 'body', 'cta', 'url', 'placements', 'audience', 'weight') + [
                'starts_at' => now()->startOfDay(),
                'ends_at'   => $endedAgo ? $this->ago($endedAgo)->endOfDay() : null,
                'is_active' => true,
            ]);
            $ad->forceFill(compact('impressions', 'clicks'))->save();
            $this->log('ad.create', $advertiser.' · '.$title, null, null);
        }
    }

    protected function landing(): void
    {
        TenantContext::clear();
        $tenant = fn (string $name) => Tenant::where('name', $name)->first();
        $rows = [
            ['Hj. Aminah', 'Toko Sumber Rejeki, Sidoarjo', 'Dulu tiap malam ngitung di buku sampai jam 11. Sekarang tutup toko langsung kelihatan untungnya. Anak saya yang jaga juga cepat bisa.', 5, '3 bulan pakai', 'Toko Sumber Rejeki', 40],
            ['Teh Nia', 'Warung Seblak Teh Nia, Bandung', 'Pesanan seblak prasmanan yang toppingnya macam-macam jadi rapi, nggak ada lagi salah hitung. Pembeli bayar QRIS juga gampang.', 5, '2 bulan pakai', 'Warung Seblak Teh Nia', 30],
            ['Pak Holil', 'Toko Madura Barokah, Jakarta Timur', 'Toko saya buka 24 jam, gantian jaga sama keponakan. Stok rokok dan gas sekarang ketahuan kalau ada yang selisih.', 5, '4 bulan pakai', 'Toko Madura Barokah', 25],
            ['Bu Sri', 'Warung Bu Sri, Sleman', 'Gampang dipakai di HP. Menu sama level pedasnya bisa saya atur sendiri tanpa minta tolong orang.', 4, '2 bulan pakai', 'Warung Bu Sri', 12],
        ];
        foreach ($rows as $i => [$name, $business, $quote, $rating, $since, $store, $daysAgo]) {
            Simulator::at($this->ago($daysAgo, 10));
            $t = Testimonial::invite($tenant($store));
            $this->log('testimonial.invite', $store, null, $t->tenant);
            Simulator::at($this->ago($daysAgo - 1, 20, 15));
            $t->forceFill(compact('name', 'business', 'quote', 'rating') + ['using_since' => $since, 'submitted_at' => now()])->save();
            Simulator::at($this->ago($daysAgo - 2, 9, 30));
            $t->forceFill(['status' => Testimonial::APPROVED, 'is_active' => true, 'sort_order' => $i])->save();
            $this->log('testimonial.approve', $name, null, $t->tenant);
        }

        // Sudah diisi pemilik, menunggu ditinjau
        Simulator::at($this->ago(2, 11));
        $t = Testimonial::invite($tenant('Toko Berkah'));
        Simulator::at($this->ago(1, 21, 5));
        $t->forceFill([
            'name' => 'Pak Madun', 'business' => 'Toko Berkah, Surabaya', 'rating' => 5, 'using_since' => '4 bulan pakai',
            'quote' => 'Buka cabang kedua jadi gampang, barang tinggal disalin. Saya bisa pantau dua toko dan kedai kopi dari satu HP.',
            'submitted_at' => now(),
        ])->save();

        // Undangan terkirim, belum diisi
        Simulator::at($this->ago(1, 9));
        Testimonial::invite($tenant('Toko Sembako Pak Joko'));
    }
}
