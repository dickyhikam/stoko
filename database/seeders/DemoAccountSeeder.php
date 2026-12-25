<?php

namespace Database\Seeders;

use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BranchService;
use App\Services\IngredientPurchaseService;
use App\Services\ReservationService;
use App\Services\SaleService;
use App\Services\StockControlService;
use App\Support\BusinessType;
use App\Support\Guide;
use App\Support\TenantContext;
use Database\Seeders\Demo\Catalog;
use Database\Seeders\Demo\Simulator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Satu akun demo lengkap (toko + cabang + warung, semua peran) di Paket Lengkap tanpa tanggal habis.
 * Berbeda dari DatabaseSeeder, ini aman dijalankan di database yang sudah berisi data.
 * Dipanggil lewat: php artisan demo:create
 */
class DemoAccountSeeder extends DatabaseSeeder
{
    public const OWNER = 'owner@demo.test';

    /** Email => [nama, HP, keterangan untuk ringkasan]. Hanya akun di daftar ini yang dihapus saat dibuat ulang. */
    public const USERS = [
        self::OWNER               => ['Hendra Wijaya', '0812-9000-1001', 'Pemilik · semua toko'],
        'admin@demo.test'         => ['Maya Anggraini', '0812-9000-1002', 'Admin · Toko Demo & Cabang'],
        'kasir@demo.test'         => ['Putri Ayuningtyas', '0812-9000-1003', 'Kasir pagi · Toko Demo'],
        'kasir2@demo.test'        => ['Bagas Pratama', '0812-9000-1004', 'Kasir sore · Toko Demo'],
        'kasir.cabang@demo.test'  => ['Intan Permata', '0812-9000-1005', 'Kasir · Toko Demo Cabang'],
        'admin.warung@demo.test'  => ['Yusuf Ramadhan', '0812-9000-1006', 'Admin · Warung Demo'],
        'kasir.warung@demo.test'  => ['Lina Marlina', '0812-9000-1007', 'Kasir siang · Warung Demo'],
        'kasir2.warung@demo.test' => ['Doni Saputra', '0812-9000-1008', 'Kasir malam · Warung Demo'],
    ];

    /** @var array<string, User> */
    private array $users = [];

    public static function exists(): bool
    {
        return User::whereIn('email', array_keys(self::USERS))->exists();
    }

    /** Hapus akun demo beserta tokonya. Data toko ikut terhapus lewat cascade. */
    public static function remove(): void
    {
        DB::transaction(function () {
            $owner = User::where('email', self::OWNER)->first();
            if ($owner) {
                Tenant::where('owner_user_id', $owner->id)->delete();
            }
            User::whereIn('email', array_keys(self::USERS))->delete();
        });
    }

    /** @param  int  $days  panjang riwayat penjualan (maks. 45 hari) */
    public function build(string $password, int $days = 45): void
    {
        mt_srand(20261213);
        $this->now = now()->copy();
        $this->password = $password;
        $days = max(2, min(45, $days));

        try {
            DB::transaction(function () use ($days) {
                foreach (self::USERS as $email => [$name, $phone]) {
                    $this->users[$email] = $this->user($name, $email, $phone, $this->ago(60, 8));
                    // Tanpa pop-up saat dipresentasikan: tur dianggap sudah dilihat (bisa diputar ulang di Panduan), tidak diminta menilai
                    $this->users[$email]->forceFill([
                        'guide'             => ['tours' => array_fill_keys(Guide::TOURS, $this->now->toIso8601String())],
                        'review_snoozed_at' => $this->now->copy()->addYears(10),
                    ])->save();
                }
                $main = $this->demoStore($days);
                $this->demoBranch($main, max(2, intdiv($days * 2, 3)));
                $this->demoWarung($main, $days);
            });
        } finally {
            Carbon::setTestNow();
            \Carbon\CarbonImmutable::setTestNow();
            TenantContext::clear();
            Auth::guard('web')->forgetUser();
        }
    }

    private function demoStore(int $days): Tenant
    {
        $owner = $this->users[self::OWNER];
        [$pagi, $sore] = [$this->users['kasir@demo.test'], $this->users['kasir2@demo.test']];

        $store = $this->store($owner, [
            'name' => 'Toko Demo', 'phone' => '0812-9000-1001',
            'address' => 'Jl. Contoh Raya No. 1, Gubeng, Surabaya', 'latitude' => -7.2756140, 'longitude' => 112.7507950,
            'receipt_footer'   => "Terima kasih sudah belanja di Toko Demo.\nBarang yang sudah dibeli tidak dapat ditukar.",
            'receipt_settings' => ['show_customer' => true, 'show_item_count' => true, 'header_note' => 'Buka setiap hari 06.00–22.00'],
            'payment_settings' => $this->demoPayments(),
        ], $this->ago(60, 9));
        // Paket Lengkap tanpa tanggal habis: tidak pernah turun ke Gratis dan tidak dikirimi pengingat perpanjang
        $store->forceFill([
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active',
            'trial_ends_at' => null, 'subscription_ends_at' => null,
        ])->save();
        $this->staff($store, $this->users['admin@demo.test'], 'admin');
        $this->staff($store, $pagi, 'kasir');
        $this->staff($store, $sore, 'kasir');

        $sim = new Simulator($store, $owner, [[$pagi, 6, 14], [$sore, 14, 22]], $this->now);
        foreach (Catalog::SUPPLIERS as $key => $s) {
            $sim->addSupplier($key, $s);
        }
        $this->retailCatalog($sim, neglect: Catalog::NEGLECTED);
        $sim->addCustomers([
            ['Bu Rahayu', '0812-9000-2001', 'Langganan beras tiap minggu'],
            ['Pak Darto', '0812-9000-2002', 'Bayar bon tiap gajian'],
            ['Mbak Yuli', '0812-9000-2003', 'Kos Gang 3 nomor 12'],
            ['Pak RT Sugeng', '0812-9000-2004', 'Belanja kebutuhan pos ronda'],
            ['Bu Wati Catering', '0812-9000-2005', 'Ambil telur & minyak tiap minggu'],
            ['Mas Ferry', '0812-9000-2006', null],
            ['Ibu Sumi', '0812-9000-2007', 'Warung nasi sebelah'],
            ['Koh Hendra', '0812-9000-2008', 'Toko bangunan seberang'],
        ], 4);
        $this->loyalty($store, 10000, 100, 20, $this->ago($days + 1, 6));
        $sim->openingStock($this->ago($days + 1, 7));
        $sim->run($this->ago($days, 0), ['per_day' => [24, 36], 'opname' => true, 'late_days' => min(8, $days - 1), 'debt' => true]);
        $this->shiftHistory($store, [[$pagi, 6, 14, 200000], [$sore, 14, 22, 150000]], min(21, $days));
        $this->demoDeliveries($owner);
        $sim->opname($this->now->copy()->subDay()->setTime(21, 40), 10, 'Cek rak minuman & susu');
        $sim->opname($this->now->copy()->subMinutes(20), 6, 'Hitung gudang belakang (belum selesai)', posted: false);
        $sim->purchase($this->now->copy()->subMinutes(35), 'sembako', array_filter([
            $this->productId('Telur Ayam Negeri') => 15, $this->productId('Minyakita 1 L') => 24,
        ]), 'draft', 'Tunggu konfirmasi harga telur');
        $this->costs($store, ['rent' => [12_000_000, 'year'], 'salary' => [1_500_000, 'month'], 'utilities' => [350_000, 'month'], 'internet' => [150_000, 'month'], 'Kantong plastik' => [40_000, 'week']], 30_000_000);
        $sim->finish();

        return $store;
    }

    /** Pesanan pelanggan dengan jadwal kirim & catatan: satu untuk tiap status. */
    private function demoDeliveries(User $owner): void
    {
        Auth::guard('web')->setUser($owner);
        $sales = app(SaleService::class);
        $rows = [
            ['delivered', -1, 10, 'Titip ke satpam kalau rumah kosong.'],
            ['shipped', 0, 10, 'Telur dibungkus terpisah.'],
            ['ready', 0, 16, null],
            ['preparing', 1, 9, 'Antar sebelum jam 10, untuk acara arisan.'],
        ];
        $latest = Sale::completed()->whereNotNull('customer_id')->latest('id')->take(count($rows))->get()->reverse()->values();
        foreach ($latest as $i => $sale) {
            [$status, $day, $hour, $note] = $rows[$i];
            Simulator::at($this->now->copy()->subMinutes(60 - $i * 10));
            $sales->updateOrderInfo($sale, $note, $this->now->copy()->addDays($day)->setTime($hour, 0)->format('Y-m-d H:i'));
            $sales->setDeliveryStatus($sale, $status);
        }
    }

    private function demoBranch(Tenant $main, int $days): void
    {
        $owner = $this->users[self::OWNER];
        $kasir = $this->users['kasir.cabang@demo.test'];
        Simulator::at($this->ago($days + 2, 14));
        TenantContext::clear();
        $branch = app(BranchService::class)->create($owner, $main->refresh(), [
            'name' => 'Toko Demo Cabang', 'phone' => '0812-9000-1005',
            'address' => 'Jl. Contoh Madya No. 25, Rungkut, Surabaya', 'latitude' => -7.3265210, 'longitude' => 112.7690830,
        ], copyCatalog: true);
        $branch->forceFill(['receipt_footer' => 'Terima kasih sudah belanja di Toko Demo Cabang.', 'payment_settings' => $this->demoPayments()])->save();
        $this->staff($branch, $this->users['admin@demo.test'], 'admin');
        $this->staff($branch, $kasir, 'kasir');

        $sim = new Simulator($branch, $owner, [[$kasir, 7, 21]], $this->now);
        $sim->addSupplier('sembako', ['UD Makmur Sentosa', '0812-9000-3001', 'Jl. Kapasan No. 112, Surabaya', 'Sama dengan pusat', [2, 5]]);
        $sim->addSupplier('grosir', ['Grosir Rungkut Jaya', '0812-9000-3002', 'Jl. Rungkut Asri Timur No. 8, Surabaya', 'Semua barang selain sembako', [1, 3, 5]]);
        TenantContext::set($branch, 'owner');
        $catalog = collect(Catalog::RETAIL)->keyBy(0);
        foreach (Product::where('is_active', true)->get() as $p) {
            $r = $catalog[$p->name] ?? null;
            $sim->track($p, $r ? max(1, intdiv($r[5] * 2, 3)) : 1, $r[9] ?? 1, in_array($r[6] ?? '', ['sembako', 'gas'], true) ? 'sembako' : 'grosir', $r[7] ?? null);
        }
        $sim->addCustomers([['Bu Nanik', '0812-9000-2101', 'Perumahan Rungkut Asri'], ['Pak Yanto', '0812-9000-2102', 'Satpam kompleks, bon kopi']], 1);
        $sim->openingStock($this->ago($days + 1, 7));
        $sim->run($this->ago($days, 0), ['per_day' => [10, 18], 'opname' => true, 'debt' => true]);
        $this->shiftHistory($branch, [[$kasir, 7, 21, 150000]], min(14, $days));
        $this->costs($branch, ['rent' => [9_000_000, 'year'], 'salary' => [1_200_000, 'month'], 'utilities' => [250_000, 'month'], 'internet' => [150_000, 'month']], 20_000_000);
        $sim->finish();
    }

    private function demoWarung(Tenant $main, int $days): void
    {
        $owner = $this->users[self::OWNER];
        [$siang, $malam] = [$this->users['kasir.warung@demo.test'], $this->users['kasir2.warung@demo.test']];
        Simulator::at($this->ago(50, 9));
        TenantContext::clear();
        $warung = app(BranchService::class)->createBusiness($owner, $main->refresh(), [
            'name' => 'Warung Demo', 'business_type' => BusinessType::FNB, 'phone' => '0812-9000-1006',
            'address' => 'Jl. Contoh Kuliner No. 7, Tegalsari, Surabaya', 'latitude' => -7.2629740, 'longitude' => 112.7370530,
        ]);
        $warung->forceFill([
            'receipt_footer'   => 'Terima kasih, selamat menikmati!',
            'receipt_settings' => ['show_customer' => true, 'header_note' => 'Mie ayam · Seblak · Geprek'],
            'payment_settings' => $this->demoPayments(),
        ])->save();
        $this->staff($warung, $this->users['admin.warung@demo.test'], 'admin');
        $this->staff($warung, $siang, 'kasir');
        $this->staff($warung, $malam, 'kasir');

        $sim = new Simulator($warung, $owner, [[$siang, 7, 15], [$malam, 15, 22]], $this->now);
        $this->sampleMenu($sim);
        $this->warungOjol();
        $this->sampleRecipes($owner, $this->ago($days + 1, 10));
        $sim->addCustomers([
            ['Dimas Pratama', '0812-9000-2201', 'Mie ayam tiap siang'],
            ['Bu Ratna', '0812-9000-2202', 'Pesan seblak level 5'],
            ['Nadia', '0812-9000-2203', 'Es teh tanpa gula'],
            ['Pak Harjo', '0812-9000-2204', 'Langganan bakso urat'],
            ['Kevin', '0812-9000-2205', null],
        ], 0);
        $this->loyalty($warung, 10000, 100, 10, $this->ago($days + 1, 9));
        $sim->run($this->ago($days, 0), ['per_day' => [28, 44], 'hours' => 'fnb']);
        $sim->fnbDebt($this->ago(1, 12), 'Pak Harjo', 5);
        $this->warungRestockHistory($owner, $days);
        $this->shiftHistory($warung, [[$siang, 7, 15, 150000], [$malam, 15, 22, 150000]], min(21, $days));
        $this->warungTables($warung, $siang);
        $this->demoIngredientControl($warung, $owner);
        $this->demoReservations($warung, $owner);
        $this->costs($warung, ['rent' => [18_000_000, 'year'], 'salary' => [4_500_000, 'month'], 'utilities' => [650_000, 'month'], 'gas' => [850_000, 'month'], 'internet' => [200_000, 'month'], 'Iuran kebersihan' => [25_000, 'week']], 45_000_000);
        $sim->finish();
    }

    /** Hitung sisa, belanja pasar, dan pesanan supplier dengan status berbeda. */
    private function demoIngredientControl(Tenant $warung, User $owner): void
    {
        TenantContext::set($warung, 'owner');
        Auth::guard('web')->setUser($owner);
        $ing = Ingredient::all()->keyBy('name');

        Simulator::at($this->now->copy()->subDay()->setTime(22, 5));
        app(StockControlService::class)->recordCount([
            $ing['Mie basah']->id    => max(0, $ing['Mie basah']->stock - 250),
            $ing['Daging ayam']->id  => max(0, $ing['Daging ayam']->stock - 120),
            $ing['Kopi bubuk']->id   => $ing['Kopi bubuk']->stock,
            $ing['Telur ayam']->id   => max(0, $ing['Telur ayam']->stock - 2),
        ], 'Tutup warung');

        $lines = fn (array $packs) => collect($packs)->map(fn ($n, $name) => [
            'ingredient_id' => $ing[$name]->id, 'packs' => $n, 'pack_size' => $ing[$name]->pack_size, 'pack_price' => $ing[$name]->pack_price,
        ])->values()->all();
        $supplier = Supplier::create(['name' => 'CV Bahan Segar', 'phone' => '0812-9000-3101', 'address' => 'Jl. Pasar Keputran No. 4, Surabaya', 'note' => 'Antar pagi. Bayar tempo 7 hari.']);
        $service = app(IngredientPurchaseService::class);

        Simulator::at($this->now->copy()->subMinutes(150));
        $today = $this->now->toDateString();
        $service->record(['purchased_on' => $today, 'source' => 'pasar', 'place' => 'Pasar Keputran', 'note' => 'Belanja pagi'],
            $lines(['Sawi hijau' => 2, 'Jeruk peras' => 2]));
        $service->order(['purchased_on' => $today, 'place' => '', 'supplier_id' => $supplier->id, 'note' => 'Kirim besok pagi'],
            $lines(['Daging ayam' => 5, 'Telur puyuh' => 2]), send: true);
        $service->order(['purchased_on' => $today, 'place' => '', 'supplier_id' => $supplier->id],
            $lines(['Cabai rawit' => 2, 'Teh celup' => 3]), send: false);
    }

    private function demoReservations(Tenant $warung, User $owner): void
    {
        TenantContext::set($warung, 'owner');
        Auth::guard('web')->setUser($owner);
        $tables = DiningTable::active()->get()->keyBy('name');
        $tables['Lesehan A']->update(['area' => 'Lesehan', 'seats' => 8, 'shape' => 'rect']);
        $service = app(ReservationService::class);
        $next = $this->now->hour < 17 ? 0 : 1;

        Simulator::at($this->ago(2, 10));
        $done = $service->save(['guest_name' => 'Pak Harjo', 'phone' => '0812-9000-2204', 'party_size' => 4,
            'reserved_at' => $this->ago(1, 19)->toDateTimeString(), 'dining_table_id' => $tables['Meja 6']->id]);
        $late = $service->save(['guest_name' => 'Mbak Rere', 'party_size' => 2,
            'reserved_at' => $this->ago(1, 12)->toDateTimeString(), 'dining_table_id' => $tables['Meja 7']->id]);
        Simulator::at($this->ago(1, 13));
        $service->setStatus($late, 'no_show');
        Simulator::at($this->ago(1, 19, 5));
        $service->seat($done);
        Simulator::at($this->ago(1, 20, 30));
        $service->setStatus($done->refresh(), 'done');

        Simulator::at($this->now->copy()->subMinutes(45));
        foreach ([
            ['Bu Ratna', '0812-9000-2202', 4, $next, 19, 'Meja 6', 'Ulang tahun anak, minta kursi bayi'],
            ['Kantor Pak Andre', '0812-9000-2206', 8, $next + 1, 12, 'Lesehan A', 'Makan siang tim, pesan prasmanan'],
            ['Nadia', '0812-9000-2203', 2, $next + 2, 18, null, null],
        ] as [$name, $phone, $size, $day, $hour, $table, $note]) {
            $service->save(['guest_name' => $name, 'phone' => $phone, 'party_size' => $size, 'note' => $note,
                'reserved_at' => $this->now->copy()->addDays($day)->setTime($hour, 0)->toDateTimeString(),
                'dining_table_id' => $table ? $tables[$table]->id : null]);
        }
    }

    private function demoPayments(): array
    {
        return ['qris' => true, 'transfer' => true, 'kartu' => false, 'accounts' => [
            ['bank' => 'Bank Contoh', 'number' => '000-000-0001', 'name' => 'Rekening Demo (jangan ditransfer)'],
        ]];
    }
}
