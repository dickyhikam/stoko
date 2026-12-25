<?php

namespace Database\Seeders\Demo;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SaleService;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Menjalankan hari-hari operasional satu toko: jualan lewat SaleService (jalur kasir asli),
 * belanja ke supplier, opname, hutang & cicilan pelanggan. Waktu "sekarang" dimajukan
 * per transaksi, jadi semua timestamp, nomor invoice, dan laporan sesuai tanggalnya.
 */
final class Simulator
{
    /** Jam ramai toko (bobot per jam 0–23). */
    private const RETAIL_HOURS = [0, 0, 0, 0, 0, 1, 4, 8, 7, 5, 4, 5, 6, 4, 3, 4, 6, 8, 9, 8, 6, 3, 1, 0];
    private const FNB_HOURS = [0, 0, 0, 0, 0, 0, 0, 1, 2, 3, 4, 8, 10, 8, 4, 3, 4, 6, 9, 10, 7, 4, 1, 0];
    private const COFFEE_HOURS = [0, 0, 0, 0, 0, 0, 0, 2, 5, 6, 5, 4, 5, 6, 6, 7, 8, 8, 6, 7, 8, 7, 4, 1];

    private const VOID_REASONS = ['Salah input jumlah', 'Pelanggan batal beli', 'Salah pilih barang', 'Dobel input'];

    /** @var array<int, Product> */
    public array $products = [];
    /** @var array<int, int> stok berjalan (cermin kolom stock) */
    private array $stock = [];
    /** @var array<int, array{w:int, max:int, supplier:?int, min:int, target:int, life:?int, neglect:bool}> */
    private array $meta = [];
    /** @var array<int, array{0:int, 1:list<int>}> supplier_id => [id, hari kirim] */
    private array $suppliers = [];
    /** @var list<Customer> */
    public array $customers = [];
    /** @var list<int> pelanggan yang suka ngebon */
    private array $debtors = [];

    private SaleService $sales;

    /**
     * @param  list<array{0:User, 1:int, 2:int}>  $shifts  [kasir, jam mulai, jam selesai]
     */
    public function __construct(
        public Tenant $tenant,
        private User $owner,
        private array $shifts,
        private Carbon $realNow,
    ) {
        $this->sales = app(SaleService::class);
    }

    /** @var list<string>|null kanal ojol aktif warung ini */
    private ?array $ojol = null;

    /** Pelanggan dengan poin cukup kadang menukarnya (dibayar tunai supaya kembalian wajar). */
    private function maybeRedeem(array &$meta): void
    {
        $program = \App\Models\LoyaltyProgram::where('tenant_id', $this->tenant->id)->where('is_active', true)->first();
        $points = (int) Customer::whereKey($meta['customer_id'])->value('points');
        if ($program && $points >= $program->min_redeem && mt_rand(1, 100) <= 30) {
            $meta['redeem_points'] = $points;
            $meta['payment_method'] = 'tunai';
        }
    }

    public static function at(Carbon $time): void
    {
        Carbon::setTestNow($time);
        \Carbon\CarbonImmutable::setTestNow($time);
    }

    private function enter(?User $as = null): void
    {
        TenantContext::set($this->tenant, 'owner');
        Auth::guard('web')->setUser($as ?? $this->owner);
    }

    public function addSupplier(string $key, array $s, ?float $lat = null, ?float $lng = null): Supplier
    {
        $this->enter();
        [$name, $phone, $address, $note, $days] = $s;
        $sup = Supplier::create(compact('name', 'phone', 'address', 'note') + ['latitude' => $lat, 'longitude' => $lng]);
        $this->suppliers[$key] = [$sup->id, $days];

        return $sup;
    }

    public function supplierId(string $key): ?int
    {
        return $this->suppliers[$key][0] ?? null;
    }

    public function track(Product $p, int $weight, int $maxQty = 2, ?string $supplier = null, ?int $life = null, bool $neglect = false): void
    {
        $this->products[$p->id] = $p;
        $this->stock[$p->id] = (int) $p->stock;
        $this->meta[$p->id] = [
            'w' => max(1, $weight), 'max' => max(1, $maxQty), 'supplier' => $supplier,
            'min' => (int) $p->min_stock, 'target' => max(10, $weight * 5), 'life' => $life, 'neglect' => $neglect,
        ];
    }

    public function addCustomers(array $rows, int $debtorCount): void
    {
        $this->enter();
        foreach ($rows as [$name, $phone, $note]) {
            $this->customers[] = Customer::create(compact('name', 'phone', 'note'));
        }
        $this->debtors = array_map(fn ($c) => $c->id, array_slice($this->customers, 0, $debtorCount));
    }

    /** Stok awal: satu pembelian terposting per supplier. */
    public function openingStock(Carbon $at): void
    {
        $groups = [];
        foreach ($this->meta as $id => $m) {
            if ($this->products[$id]->track_stock) {
                $groups[$m['supplier'] ?? ''][$id] = $m['target'];
            }
        }
        foreach ($groups as $key => $lines) {
            $this->purchase($at->copy()->addMinutes(count($this->suppliers)), $key ?: null, $lines, 'posted', 'Stok awal toko');
        }
    }

    /** @param  array<int, int>  $lines  product_id => qty */
    public function purchase(Carbon $at, ?string $supplierKey, array $lines, string $status = 'posted', ?string $note = null): Purchase
    {
        self::at($at);
        $this->enter();

        return DB::transaction(function () use ($supplierKey, $lines, $status, $note) {
            $ref = 'PO-'.now()->format('Ymd').'-'.str_pad((string) (Purchase::whereDate('created_at', today())->count() + 1), 4, '0', STR_PAD_LEFT);
            $total = 0;
            $rows = [];
            foreach ($lines as $id => $qty) {
                $p = $this->products[$id];
                $price = (int) $p->purchase_price;
                // Sesekali harga dari supplier naik sedikit (tetap di bawah harga jual)
                if ($status === 'posted' && mt_rand(1, 100) <= 6) {
                    $price = (int) min(round($price * (1 + mt_rand(1, 3) / 100), -2), $p->selling_price * 0.93);
                }
                $rows[] = [$p, $price, $qty];
                $total += $price * $qty;
            }

            $purchase = Purchase::create([
                'reference_number' => $ref,
                'supplier_id'      => $supplierKey ? $this->supplierId($supplierKey) : null,
                'user_id'          => $this->owner->id,
                'total_amount'     => $total,
                'note'             => $note,
                'status'           => $status,
                'posted_at'        => $status === 'posted' ? now() : null,
            ]);

            foreach ($rows as [$p, $price, $qty]) {
                PurchaseItem::create([
                    'purchase_id' => $purchase->id, 'product_id' => $p->id, 'product_name' => $p->name,
                    'purchase_price' => $price, 'quantity' => $qty, 'subtotal' => $price * $qty,
                ]);
                if ($status !== 'posted') {
                    continue;
                }
                $fill = ['purchase_price' => $price];
                if ($life = $this->meta[$p->id]['life']) {
                    $fill['expiry_date'] = now()->addDays($life)->toDateString();
                }
                $p->forceFill($fill)->save();
                $p->increment('stock', $qty);
                $this->stock[$p->id] += $qty;
                StockMovement::create([
                    'product_id' => $p->id, 'type' => 'in', 'quantity' => $qty,
                    'note' => 'Pembelian '.$ref, 'reference_id' => $purchase->id,
                ]);
            }

            return $purchase;
        });
    }

    /** Pesan ulang barang yang menipis ke supplier yang jadwal kirimnya hari ini. */
    private function restock(Carbon $day, bool $late): void
    {
        foreach ($this->suppliers as $key => [, $days]) {
            if (! in_array($day->dayOfWeekIso, $days, true)) {
                continue;
            }
            $lines = [];
            foreach ($this->meta as $id => $m) {
                if ($m['supplier'] !== $key || ! $this->products[$id]->is_active || ($late && $m['neglect'])) {
                    continue;
                }
                if ($this->stock[$id] <= max($m['min'] * 1.5, $m['target'] * 0.35)) {
                    $lines[$id] = $m['target'] - $this->stock[$id] + mt_rand(0, 3);
                }
            }
            if ($lines) {
                $this->purchase($day->copy()->setTime(7, mt_rand(5, 50)), $key, $lines);
            }
        }
    }

    /**
     * Opname: hitung fisik beberapa barang. $posted = stok disesuaikan.
     */
    public function opname(Carbon $at, int $count, string $note, bool $posted = true): StockOpname
    {
        self::at($at);
        $this->enter();
        $ids = array_keys(array_filter($this->meta, fn ($id) => $this->products[$id]->track_stock && $this->products[$id]->is_active, ARRAY_FILTER_USE_KEY));
        shuffle($ids);

        return DB::transaction(function () use ($ids, $count, $note, $posted) {
            $ref = 'SO-'.now()->format('Ymd').'-'.str_pad((string) (StockOpname::whereDate('created_at', today())->count() + 1), 4, '0', STR_PAD_LEFT);
            $opname = StockOpname::create([
                'reference_number' => $ref, 'user_id' => $this->owner->id, 'note' => $note,
                'status' => $posted ? 'posted' : 'draft', 'posted_at' => $posted ? now() : null,
            ]);
            foreach (array_slice($ids, 0, $count) as $id) {
                $expected = $this->stock[$id];
                $roll = mt_rand(1, 100);
                $diff = $roll <= 70 ? 0 : ($roll <= 90 ? -1 : ($roll <= 96 ? -2 : 1));
                $actual = max(0, $expected + $diff);
                $diff = $actual - $expected;
                StockOpnameItem::create([
                    'stock_opname_id' => $opname->id, 'product_id' => $id, 'product_name' => $this->products[$id]->name,
                    'expected_stock' => $expected, 'actual_stock' => $actual, 'difference' => $diff,
                ]);
                if ($posted && $diff !== 0) {
                    $this->products[$id]->forceFill(['stock' => $actual])->save();
                    $this->stock[$id] = $actual;
                    StockMovement::create([
                        'product_id' => $id, 'type' => 'adjust', 'quantity' => $diff, 'stock_after' => $actual,
                        'note' => 'Opname '.$ref, 'reference_id' => $opname->id,
                    ]);
                }
            }

            return $opname;
        });
    }

    /**
     * Jalankan hari $from s.d. hari ini.
     *
     * @param  array{per_day:array{0:int,1:int}, hours?:string, opname?:bool, late_days?:int, debt?:bool, restock?:bool}  $o
     */
    public function run(Carbon $from, array $o): void
    {
        $hours = match ($o['hours'] ?? 'retail') {
            'fnb' => self::FNB_HOURS, 'coffee' => self::COFFEE_HOURS, default => self::RETAIL_HOURS,
        };
        $isFnb = ($o['hours'] ?? 'retail') !== 'retail';
        $lateFrom = $this->realNow->copy()->startOfDay()->subDays($o['late_days'] ?? 0);

        for ($day = $from->copy()->startOfDay(); $day->lte($this->realNow); $day->addDay()) {
            if (($o['restock'] ?? true) && ! $isFnb) {
                $this->restock($day, ($o['late_days'] ?? 0) > 0 && $day->gte($lateFrom));
            }

            [$lo, $hi] = $o['per_day'];
            $factor = match ($day->dayOfWeekIso) { 5 => 1.1, 6 => 1.3, 7 => 1.25, default => 1.0 };
            $n = (int) round(mt_rand($lo, $hi) * $factor);

            foreach ($this->times($day, $n, $hours) as $t) {
                $isFnb ? $this->fnbSale($t) : $this->retailSale($t, $o['debt'] ?? false);
            }

            if (($o['debt'] ?? false) && mt_rand(1, 100) <= 30) {
                $this->repayment($day->copy()->setTime(mt_rand(16, 20), mt_rand(0, 59)));
            }

            // Opname rutin tiap tanggal 1 (cek sebagian rak)
            if (($o['opname'] ?? false) && $day->day === 1 && $day->lt($this->realNow->copy()->startOfDay())) {
                $this->opname($day->copy()->setTime(21, 30), 14, 'Opname rutin awal bulan');
            }
        }
    }

    /** @return list<Carbon> */
    private function times(Carbon $day, int $n, array $weights): array
    {
        $total = array_sum($weights);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $r = mt_rand(1, $total);
            $h = 12;
            foreach ($weights as $h => $w) {
                if (($r -= $w) <= 0) {
                    break;
                }
            }
            $t = $day->copy()->setTime($h, mt_rand(0, 59), mt_rand(0, 59));
            if ($t->lt($this->realNow->copy()->subMinutes(3))) {
                $out[] = $t;
            }
        }
        usort($out, fn ($a, $b) => $a <=> $b);

        return $out;
    }

    private function cashier(Carbon $t): User
    {
        foreach ($this->shifts as [$user, $from, $to]) {
            if ($t->hour >= $from && $t->hour < $to) {
                return $user;
            }
        }

        return $this->owner;
    }

    private function pickWeighted(array $ids): int
    {
        $total = 0;
        foreach ($ids as $id) {
            $total += $this->meta[$id]['w'];
        }
        $r = mt_rand(1, max(1, $total));
        foreach ($ids as $id) {
            if (($r -= $this->meta[$id]['w']) <= 0) {
                return $id;
            }
        }

        return $ids[array_key_last($ids)];
    }

    private function retailSale(Carbon $t, bool $debtEnabled): void
    {
        $available = array_values(array_filter(array_keys($this->meta), fn ($id) => $this->products[$id]->is_active && $this->stock[$id] > 0));
        if (! $available) {
            return;
        }

        $lineCount = [1, 1, 1, 2, 2, 2, 3, 3, 4, 5, 6][mt_rand(0, 10)];
        $cart = [];
        for ($i = 0; $i < $lineCount; $i++) {
            $id = $this->pickWeighted($available);
            $max = $this->meta[$id]['max'];
            $qty = mt_rand(1, 100) <= 70 ? 1 : mt_rand(1, $max);
            $cart[$id] = min(($cart[$id] ?? 0) + $qty, $this->stock[$id]);
        }

        $total = 0;
        foreach ($cart as $id => $qty) {
            $total += $this->products[$id]->selling_price * $qty;
        }

        $meta = ['payment_method' => mt_rand(1, 100) <= 28 ? 'qris' : 'tunai'];
        if ($total >= 25000 && mt_rand(1, 100) <= 4) {
            $meta['discount'] = [500, 1000, 1000, 2000][mt_rand(0, 3)];
            $meta['discount_note'] = ['Pelanggan langganan', 'Pembulatan', 'Promo minggu ini'][mt_rand(0, 2)];
        }
        $due = $total - ($meta['discount'] ?? 0);

        $paid = $meta['payment_method'] === 'qris' ? $due : self::cash($due);
        if ($this->customers && mt_rand(1, 100) <= 9) {
            $isDebt = $debtEnabled && $this->debtors && mt_rand(1, 100) <= 45;
            $meta['customer_id'] = $isDebt ? $this->debtors[array_rand($this->debtors)] : $this->customers[array_rand($this->customers)]->id;
            if ($isDebt) {
                $meta['allow_debt'] = true;
                $meta['payment_method'] = 'tunai';
                $paid = mt_rand(1, 100) <= 55 ? 0 : (int) (floor($due / 2 / 5000) * 5000);
            } else {
                $this->maybeRedeem($meta);
            }
        }

        $this->checkout($t, array_map(fn ($id, $qty) => ['product_id' => $id, 'qty' => $qty], array_keys($cart), $cart), $paid, $meta);
    }

    private function fnbSale(Carbon $t): void
    {
        $ids = array_values(array_filter(array_keys($this->meta), fn ($id) => $this->products[$id]->is_active));
        $prasmanan = array_values(array_filter($ids, fn ($id) => $this->products[$id]->category?->isPrasmanan()));
        $regular = array_values(array_diff($ids, $prasmanan));

        $items = [];
        $base = array_values(array_filter($prasmanan, fn ($id) => $this->products[$id]->modifierGroups->isNotEmpty()));
        if ($base && mt_rand(1, 100) <= 30) {
            // Seblak prasmanan: per mangkuk satu racikan + topping yang diambil sendiri
            $toppings = array_values(array_diff($prasmanan, $base));
            for ($bowl = 1, $bowls = mt_rand(1, 2); $bowl <= $bowls; $bowl++) {
                $items[] = ['product_id' => $base[0], 'qty' => 1, 'group_no' => $bowl, 'modifiers' => $this->chooseModifiers($this->products[$base[0]])];
                $picked = array_rand(array_flip($toppings), min(count($toppings), mt_rand(3, 6)));
                foreach ((array) $picked as $id) {
                    $items[] = ['product_id' => $id, 'qty' => mt_rand(1, 100) <= 75 ? 1 : 2, 'group_no' => $bowl];
                }
            }
        }
        $lines = $items ? mt_rand(0, 1) : [1, 1, 2, 2, 2, 3, 3, 4][mt_rand(0, 7)];
        for ($i = 0; $i < $lines && $regular; $i++) {
            $id = $this->pickWeighted($regular);
            $note = mt_rand(1, 100) <= 6 ? ['Tidak pakai sayur', 'Pisah sambal', 'Bungkus terpisah', 'Pedas sedikit'][mt_rand(0, 3)] : null;
            $items[] = ['product_id' => $id, 'qty' => mt_rand(1, 100) <= 75 ? 1 : 2, 'note' => $note, 'modifiers' => $this->chooseModifiers($this->products[$id])];
        }
        if (! $items) {
            return;
        }

        $dineIn = mt_rand(1, 100) <= 60;
        $label = $dineIn
            ? (mt_rand(1, 100) <= 70 ? 'Meja '.mt_rand(1, 12) : null)
            : (mt_rand(1, 100) <= 50 ? Catalog::FIRST_NAMES[array_rand(Catalog::FIRST_NAMES)] : (mt_rand(0, 1) ? 'GoFood' : 'GrabFood'));
        $meta = [
            'order_type' => $dineIn ? 'dine_in' : 'takeaway',
            'customer_label' => $label,
            'payment_method' => mt_rand(1, 100) <= 40 ? 'qris' : 'tunai',
        ];
        // Warung yang sudah mengatur harga ojol: pesanan GoFood/GrabFood dicatat sebagai kanal ojol
        $this->ojol ??= \App\Models\SalesChannel::where('tenant_id', $this->tenant->id)->active()->pluck('code')->all();
        $code = strtolower((string) $label);
        if (in_array($code, $this->ojol, true)) {
            $meta['channel'] = $code;
            $meta['customer_label'] = null;
        } elseif ($this->customers && mt_rand(1, 100) <= 14) {
            // Member warung: dapat poin, sesekali ditukar
            $member = $this->customers[array_rand($this->customers)];
            $meta['customer_id'] = $member->id;
            $meta['customer_label'] ??= $member->name;
            $this->maybeRedeem($meta);
        }

        $due = 0;
        foreach ($items as $it) {
            $p = $this->products[$it['product_id']];
            $extra = $p->modifierGroups->flatMap->modifiers->whereIn('id', array_keys($it['modifiers'] ?? []))->sum('price');
            $due += ($p->selling_price + $extra) * $it['qty'];
        }

        $this->checkout($t, $items, $meta['payment_method'] === 'qris' ? $due : self::cash($due), $meta);
    }

    /** Pelanggan warung makan dulu, bayar belakangan: tercatat sebagai hutang atas namanya. */
    public function fnbDebt(Carbon $at, string $customer, int $qty): void
    {
        $p = collect($this->products)->first(fn (Product $p) => $p->modifierGroups->isEmpty() && ! $p->track_stock);
        if ($p) {
            $this->checkout($at, [['product_id' => $p->id, 'qty' => $qty]], 0, [
                'order_type' => 'dine_in', 'customer_label' => $customer, 'payment_method' => 'tunai', 'allow_debt' => true,
                'customer_id' => Customer::where('name', $customer)->value('id'),
            ]);
        }
    }

    /** @return array<int, int> modifier_id => qty */
    private function chooseModifiers(Product $p): array
    {
        $chosen = [];
        foreach ($p->modifierGroups as $g) {
            $options = $g->modifiers->where('is_active', true)->values();
            if ($options->isEmpty()) {
                continue;
            }
            if ($g->minRequired() > 0) {
                $chosen[$options[mt_rand(0, $options->count() - 1)]->id] = 1;
            } elseif (mt_rand(1, 100) <= 30) {
                $picks = mt_rand(1, min($options->count(), $g->max_select ?? 2));
                foreach ($options->shuffle()->take($picks) as $m) {
                    $chosen[$m->id] = 1;
                }
            }
        }

        return $chosen;
    }

    /** Uang tunai yang biasa diserahkan pembeli (pas, atau dibulatkan ke pecahan uang). */
    private static function cash(int $due): int
    {
        if (mt_rand(1, 100) <= 30) {
            return $due;
        }
        foreach ([2000, 5000, 10000, 20000, 50000, 100000] as $note) {
            if ($due <= $note && mt_rand(1, 100) <= 65) {
                return $note;
            }
        }

        return (int) (ceil($due / 50000) * 50000);
    }

    private function checkout(Carbon $t, array $items, int $paid, array $meta): void
    {
        self::at($t);
        $this->enter($this->cashier($t));

        try {
            $sale = $this->sales->checkout($items, $paid, $meta);
        } catch (RuntimeException) {
            return;
        }

        foreach ($sale->items as $item) {
            if (isset($this->stock[$item->product_id]) && $this->products[$item->product_id]->track_stock) {
                $this->stock[$item->product_id] -= $item->quantity;
            }
        }

        // Sesekali salah input lalu dibatalkan beberapa menit kemudian
        if (mt_rand(1, 1000) <= 6) {
            self::at($t->copy()->addMinutes(mt_rand(2, 15)));
            $this->sales->void($sale, self::VOID_REASONS[array_rand(self::VOID_REASONS)], $this->owner);
            foreach ($sale->items as $item) {
                if (isset($this->stock[$item->product_id]) && $this->products[$item->product_id]->track_stock) {
                    $this->stock[$item->product_id] += $item->quantity;
                }
            }
        }
    }

    /** Pelanggan datang mencicil/melunasi bon (FIFO, sama seperti halaman Pelanggan). */
    private function repayment(Carbon $at): void
    {
        self::at($at);
        $this->enter();
        $customer = Customer::whereIn('id', $this->debtors)->where('debt_balance', '>', 0)->inRandomOrder()->first();
        if (! $customer) {
            return;
        }
        $amount = mt_rand(1, 100) <= 50
            ? $customer->debt_balance
            : max(5000, (int) (floor($customer->debt_balance * mt_rand(30, 70) / 100 / 5000) * 5000));
        $amount = min($amount, $customer->debt_balance);
        $this->payDebt($customer, $amount, mt_rand(0, 2) ? null : 'Bayar pas gajian');
    }

    public function payDebt(Customer $customer, int $remaining, ?string $note = null): void
    {
        DB::transaction(function () use ($customer, $remaining, $note) {
            foreach ($customer->sales()->completed()->where('is_paid_off', false)->orderBy('created_at')->get() as $sale) {
                if ($remaining <= 0) {
                    break;
                }
                $apply = min($remaining, (int) $sale->debt_amount);
                CustomerPayment::create([
                    'customer_id' => $customer->id, 'sale_id' => $sale->id, 'user_id' => $this->owner->id,
                    'amount' => $apply, 'note' => $note,
                ]);
                $newDebt = (int) $sale->debt_amount - $apply;
                $sale->forceFill([
                    'debt_amount' => $newDebt, 'paid_amount' => $sale->paid_amount + $apply, 'is_paid_off' => $newDebt <= 0,
                ])->save();
                app(\App\Services\LoyaltyService::class)->earn($sale);
                $remaining -= $apply;
            }
            $customer->recalculateDebtBalance();
        });
    }

    public function finish(): void
    {
        TenantContext::clear();
        Auth::guard('web')->forgetUser();
    }
}
