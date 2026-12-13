<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVisual;
use App\Models\Sale;
use App\Services\SaleService;
use App\Services\VisualMatcher;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app', ['wide' => true])]
#[Title('Jual')]
class extends Component
{
    public string $search = '';
    public ?int $categoryId = null;
    /** Ukuran kartu barang (s | m | l), diingat selama sesi login */
    #[Session]
    public string $cardSize = 'm';
    /** @var array<int, array{product_id:int, name:string, price:int, purchase:int, qty:int, stock:int}> */
    public array $cart = [];
    public int $paid = 0;
    /** tunai | qris | transfer | kartu — yang aktif diatur di Metode pembayaran */
    public string $method = 'tunai';
    public int $discount = 0;
    public string $discountNote = '';

    // Opsional: jadwal kirim & catatan pesanan (tampil di invoice)
    public bool $deliver = false;
    public ?string $deliveryDate = null;
    public string $deliveryTime = '09:00';
    public string $orderNote = '';

    // Pelanggan / hutang
    public ?int $customerId = null;
    public bool $payAsDebt = false;
    public bool $usePoints = false;
    public bool $showCustomerPicker = false;
    public string $customerSearch = '';
    // Tambah pelanggan baru langsung dari kasir (semua peran)
    public bool $showNewCustomer = false;
    public string $newCustomerName = '';
    public string $newCustomerPhone = '';

    // Barcode belum terdaftar: tambah barang cepat dari kasir (owner/admin)
    public bool $showQuickAdd = false;
    public string $newBarcode = '';
    public string $newName = '';
    public int $newPrice = 0;
    public int $newPurchase = 0;
    public int $newStock = 1;

    // Success state
    public bool $showSuccess = false;
    public ?array $lastSale = null;

    public function selectCustomer(int $id): void
    {
        $c = Customer::find($id);
        if ($c) {
            $this->customerId = $c->id;
            $this->showCustomerPicker = false;
            $this->customerSearch = '';
        }
    }

    /** Tutup/buka pemilih pelanggan selalu kembali ke mode cari. */
    public function updatedShowCustomerPicker(): void
    {
        $this->showNewCustomer = false;
    }

    public function startNewCustomer(): void
    {
        // Kata yang sedang dicari jadi isian awal: nama, atau nomor HP kalau isinya angka
        $q = trim($this->customerSearch);
        $isPhone = $q !== '' && preg_match('/^[\d\s+\-]+$/', $q);
        $this->newCustomerName = $isPhone ? '' : $q;
        $this->newCustomerPhone = $isPhone ? $q : '';
        $this->resetErrorBag(['newCustomerName', 'newCustomerPhone']);
        $this->showNewCustomer = true;
    }

    public function createCustomer(): void
    {
        abort_unless($this->canDebt(), 403);

        $data = $this->validate([
            'newCustomerName'  => ['required', 'string', 'min:2', 'max:100'],
            'newCustomerPhone' => ['nullable', 'string', 'max:20', 'regex:/^[\d\s+\-]+$/'],
        ], ['newCustomerPhone.regex' => 'Nomor HP hanya boleh angka.'], [
            'newCustomerName'  => 'Nama pelanggan',
            'newCustomerPhone' => 'Nomor HP',
        ]);

        $phone = trim((string) $data['newCustomerPhone']) ?: null;
        if ($phone && ($dup = Customer::where('phone', $phone)->first())) {
            $this->addError('newCustomerPhone', "Nomor ini sudah dipakai {$dup->name}.");
            return;
        }

        $c = Customer::create(['name' => trim($data['newCustomerName']), 'phone' => $phone]);

        $this->reset(['showNewCustomer', 'newCustomerName', 'newCustomerPhone']);
        $this->selectCustomer($c->id);
        $this->dispatch('toast', message: "{$c->name} ditambahkan");
    }

    public function clearCustomer(): void
    {
        $this->customerId = null;
        $this->payAsDebt = false;
        $this->usePoints = false;
    }

    public function togglePayAsDebt(): void
    {
        if (! $this->canDebt()) {
            $this->dispatch('toast', message: 'Fitur hutang tidak tersedia di paket Anda', type: 'warning');
            return;
        }
        if (! $this->customerId) {
            $this->showCustomerPicker = true;
            return;
        }
        $this->payAsDebt = ! $this->payAsDebt;
        if ($this->payAsDebt) {
            $this->paid = 0; // hutang penuh secara default
        }
    }

    public function canDebt(): bool
    {
        $tenant = TenantContext::current();
        return $tenant && PlanLimits::can($tenant, 'customer_debt');
    }

    /** Kode yang berbentuk barcode (angka panjang) — tidak boleh dicocokkan ke nama barang. */
    protected static function looksLikeBarcode(string $q): bool
    {
        return (bool) preg_match('/^\d{6,}$/', $q);
    }

    protected function canManageProducts(): bool
    {
        return TenantContext::hasRole(['owner', 'admin']);
    }

    /**
     * Coba tambahkan barang via barcode (atau nama). Dipanggil saat Enter di kolom cari
     * (ketik manual). Hasil scanner/kamera lewat scan() supaya tidak pernah cocok ke nama.
     */
    public function addByBarcodeOrSearch(): void
    {
        $q = trim($this->search);
        if ($q === '') return;

        // 1. Exact barcode match
        $p = Product::active()->where('barcode', $q)->first();

        if (! $p && self::looksLikeBarcode($q)) {
            $this->unknownBarcode($q);
            return;
        }

        // 2. Fallback: exact name (case-insensitive)
        $p ??= Product::active()->whereRaw('LOWER(name) = ?', [strtolower($q)])->first();
        // 3. Fallback: hasil pertama dari pencarian
        $p ??= Product::active()->where('name', 'like', '%'.$q.'%')->orderBy('name')->first();

        if (! $p) {
            $this->dispatch('toast', message: 'Barang tidak ditemukan: '.$q, type: 'warning');
            return;
        }

        $this->addToCart($p->id);
    }

    /**
     * Hasil scanner fisik / kamera: hanya cocok ke barcode. Barang yang sama menambah jumlah.
     *
     * @return array{status:string, code:string, name?:string, qty?:int, canAdd?:bool}
     */
    public function scan(string $code): array
    {
        $code = trim(mb_substr($code, 0, 64));
        if ($code === '') {
            return ['status' => 'empty', 'code' => ''];
        }

        $p = Product::active()->where('barcode', $code)->first();
        if (! $p) {
            $this->unknownBarcode($code, toast: false);
            return ['status' => 'unknown', 'code' => $code, 'canAdd' => $this->canManageProducts()];
        }

        $this->search = '';
        return $this->pushToCart($p) + ['code' => $code];
    }

    /**
     * Mode "Barang" di kamera: tebak barang dari sidik jari visual (tanpa barcode).
     *
     * @return array{matches: array<int, array{product_id:int, name:string, price:int, score:float}>, empty?:bool}
     */
    public function recognize(string $vector): array
    {
        abort_unless(PlanLimits::can(TenantContext::current(), 'visual_scan'), 403, PlanLimits::featureMessage(TenantContext::current(), 'visual_scan'));
        $tenantId = TenantContext::id();
        if (! ProductVisual::exists()) {
            return ['matches' => [], 'empty' => true];
        }

        return ['matches' => app(VisualMatcher::class)->match($tenantId, VisualMatcher::decode($vector))];
    }

    /**
     * Kasir memilih tebakan: masuk keranjang (barang sama → jumlah +1), dan foto itu
     * ikut jadi sidik jari supaya pengenalan makin akurat.
     *
     * @return array{status:string, name?:string, qty?:int}
     */
    public function pickVisual(int $productId, ?string $vector = null): array
    {
        abort_unless(PlanLimits::can(TenantContext::current(), 'visual_scan'), 403);
        $p = Product::active()->find($productId);
        if (! $p) {
            return ['status' => 'unknown', 'code' => '', 'canAdd' => false];
        }

        $r = $this->pushToCart($p);
        if ($vector !== null && $r['status'] === 'added') {
            try {
                app(VisualMatcher::class)->store($p, [VisualMatcher::decode($vector)], 'confirm');
            } catch (\Illuminate\Validation\ValidationException) {
                // data kamera rusak: barang tetap masuk keranjang, hanya tidak dipelajari
            }
        }

        return $r;
    }

    protected function unknownBarcode(string $code, bool $toast = true): void
    {
        if ($this->canManageProducts()) {
            $this->openQuickAdd($code);
        } elseif ($toast) {
            $this->dispatch('toast', message: "Barcode $code belum terdaftar. Minta owner/admin menambahkannya.", type: 'warning');
        }
        $this->search = '';
    }

    public function openQuickAdd(string $code): void
    {
        if (! $this->canManageProducts()) return;
        $this->resetErrorBag();
        $this->newBarcode = trim(mb_substr($code, 0, 64));
        $this->newName = '';
        $this->newPrice = 0;
        $this->newPurchase = 0;
        $this->newStock = 1;
        $this->showQuickAdd = true;
    }

    /** Simpan barang baru dari barcode tak dikenal, lalu langsung masuk keranjang. */
    public function saveQuickAdd(): void
    {
        abort_unless($this->canManageProducts(), 403);

        $data = $this->validate([
            'newBarcode'  => ['required', 'string', 'max:64'],
            'newName'     => ['required', 'string', 'min:2', 'max:120'],
            'newPrice'    => ['required', 'integer', 'min:1', 'max:100000000'],
            'newPurchase' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'newStock'    => ['required', 'integer', 'min:1', 'max:1000000'],
        ], [], ['newName' => 'Nama barang', 'newPrice' => 'Harga jual', 'newPurchase' => 'Harga beli', 'newStock' => 'Stok awal']);

        $tenant = TenantContext::current();
        if (PlanLimits::isLimitReached($tenant, 'products', Product::count())) {
            $this->dispatch('toast', message: PlanLimits::limitMessage($tenant, 'products'), type: 'warning');
            return;
        }
        // Barcode sudah dipakai barang lain (mis. barang nonaktif) — jangan buat ganda
        if ($existing = Product::where('barcode', $data['newBarcode'])->first()) {
            $this->addError('newBarcode', "Barcode ini sudah dipakai \"{$existing->name}\"".($existing->is_active ? '' : ' (nonaktif)').'.');
            return;
        }

        $p = Product::create([
            'barcode'        => $data['newBarcode'],
            'name'           => trim($data['newName']),
            'unit'           => 'pcs',
            'selling_price'  => $data['newPrice'],
            'purchase_price' => (int) ($data['newPurchase'] ?? 0),
            'stock'          => $data['newStock'],
            'min_stock'      => 0,
            'is_active'      => true,
        ]);

        $this->showQuickAdd = false;
        $r = $this->pushToCart($p->fresh());
        $this->dispatch('pos-scanned', ...$r);
        $this->dispatch('toast', message: "{$p->name} ditambahkan & masuk keranjang");
    }

    public function addToCart(int $productId): void
    {
        $p = Product::find($productId);
        if (! $p) return;

        $r = $this->pushToCart($p);
        if ($r['status'] === 'out_of_stock') {
            $this->dispatch('toast', message: 'Stok '.$p->name.' habis', type: 'warning');
        } elseif ($r['status'] === 'not_enough') {
            $this->dispatch('toast', message: 'Stok '.$p->name.' tidak cukup', type: 'warning');
        }
    }

    /**
     * Satu-satunya jalan barang masuk keranjang: barang yang sudah ada → jumlah +1.
     *
     * @return array{status:string, name:string, qty?:int}
     */
    protected function pushToCart(Product $p): array
    {
        // Menu F&B (track_stock = false) tidak dibatasi stok
        if ($p->track_stock && $p->stock <= 0) {
            return ['status' => 'out_of_stock', 'name' => $p->name];
        }

        foreach ($this->cart as $i => $row) {
            if ($row['product_id'] === $p->id) {
                if ($p->track_stock && $row['qty'] + 1 > $p->stock) {
                    return ['status' => 'not_enough', 'name' => $p->name, 'qty' => $row['qty']];
                }
                $this->cart[$i]['qty']++;
                $this->cart[$i]['stock'] = (int) $p->stock;
                $this->search = '';
                return ['status' => 'added', 'name' => $p->name, 'qty' => $this->cart[$i]['qty']];
            }
        }

        $this->cart[] = [
            'product_id' => $p->id,
            'name'       => $p->name,
            'price'      => (int) $p->selling_price,
            'purchase'   => (int) $p->purchase_price,
            'qty'        => 1,
            'stock'      => (int) $p->stock,
            'track'      => (bool) $p->track_stock,
            'image'      => $p->image_url,
        ];
        $this->search = '';

        return ['status' => 'added', 'name' => $p->name, 'qty' => 1];
    }

    public function inc(int $idx): void
    {
        if (! isset($this->cart[$idx])) return;
        $row = $this->cart[$idx];
        if (($row['track'] ?? true) && $row['qty'] + 1 > $row['stock']) {
            $this->dispatch('toast', message: 'Stok tidak cukup', type: 'warning');
            return;
        }
        $this->cart[$idx]['qty']++;
    }

    public function dec(int $idx): void
    {
        if (! isset($this->cart[$idx])) return;
        $this->cart[$idx]['qty']--;
        if ($this->cart[$idx]['qty'] <= 0) {
            array_splice($this->cart, $idx, 1);
            $this->cart = array_values($this->cart);
        }
    }

    /** Tombol − di kartu barang: kurangi qty barang tsb di keranjang. */
    public function decProduct(int $productId): void
    {
        foreach ($this->cart as $i => $row) {
            if ($row['product_id'] === $productId) {
                $this->dec($i);
                return;
            }
        }
    }

    public function remove(int $idx): void
    {
        if (! isset($this->cart[$idx])) return;
        array_splice($this->cart, $idx, 1);
        $this->cart = array_values($this->cart);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->paid = 0;
        $this->method = 'tunai';
        $this->discount = 0;
        $this->discountNote = '';
        $this->customerId = null;
        $this->payAsDebt = false;
        $this->reset(['deliver', 'deliveryDate', 'deliveryTime', 'orderNote']);
    }

    /** Sisa hutang bila bayar < total dan ada pelanggan. */
    public function getDebtAmountProperty(): int
    {
        // Non-tunai selalu dibayar penuh sesuai total
        if ($this->method !== 'tunai') return 0;
        if (! $this->customerId || ! $this->canDebt()) return 0;
        if (! $this->payAsDebt && $this->paid >= $this->total) return 0;
        return (int) max(0, $this->total - $this->paid);
    }

    /** Subtotal sebelum diskon. */
    public function getSubtotalProperty(): int
    {
        $sub = 0;
        foreach ($this->cart as $r) {
            $sub += $r['price'] * $r['qty'];
        }
        return (int) $sub;
    }

    /** Diskon final — dibatasi ≤ subtotal. */
    public function getEffectiveDiscountProperty(): int
    {
        if (! $this->canDiscount()) return 0;
        return (int) max(0, min($this->discount, $this->subtotal));
    }

    /**
     * Tukar poin member: [poin dipakai, potongan]. Server menghitung ulang di SaleService,
     * ini hanya supaya total di layar sama dengan yang akan tersimpan.
     *
     * @return array{0:int,1:int}
     */
    public function getPointsRedeemProperty(): array
    {
        $program = \App\Models\LoyaltyProgram::active();
        $c = $this->customerId ? Customer::find($this->customerId) : null;
        if (! $this->usePoints || ! $program || ! $c || $c->points < $program->min_redeem) {
            return [0, 0];
        }
        $points = min($c->points, intdiv(max(0, $this->subtotal - $this->effectiveDiscount), max(1, $program->point_value)));

        return [$points, $points * $program->point_value];
    }

    /** Total setelah diskon & tukar poin. */
    public function getTotalProperty(): int
    {
        return (int) max(0, $this->subtotal - $this->effectiveDiscount - $this->pointsRedeem[1]);
    }

    public function getChangeProperty(): int
    {
        return max(0, $this->paid - $this->total);
    }

    public function canDiscount(): bool
    {
        $tenant = TenantContext::current();
        return $tenant && PlanLimits::can($tenant, 'discount');
    }

    public function save(): void
    {
        if (empty($this->cart)) {
            $this->dispatch('toast', message: 'Keranjang masih kosong', type: 'warning');
            return;
        }

        // Validasi: kalau bayar < total, harus dengan pelanggan + fitur hutang aktif
        $hasDebt = $this->debtAmount > 0;
        if ($hasDebt && (! $this->customerId || ! $this->canDebt())) {
            $this->dispatch('toast', message: 'Bayar belum cukup. Pilih pelanggan untuk dijadikan hutang.', type: 'warning');
            return;
        }
        $cash = $this->method === 'tunai';
        if ($cash && ! $hasDebt && $this->paid < $this->total) {
            $this->dispatch('toast', message: 'Bayar belum cukup', type: 'warning');
            return;
        }

        if ($this->deliver && (! $this->deliveryDate || ! $this->deliveryTime)) {
            $this->dispatch('toast', message: 'Isi tanggal dan jam kirim dulu', type: 'warning');
            return;
        }

        try {
            $sale = app(SaleService::class)->checkout(
                items: array_map(fn ($r) => ['product_id' => $r['product_id'], 'qty' => $r['qty']], $this->cart),
                // QRIS/transfer/kartu: dibayar pas sesuai total
                paidAmount: ! $cash ? $this->total : ($hasDebt ? min($this->paid, $this->total) : $this->paid),
                meta: [
                    'payment_method' => $this->method,
                    'customer_id'   => $this->customerId,
                    'allow_debt'    => $hasDebt && $this->canDebt(),
                    'discount'      => $this->effectiveDiscount,
                    'discount_note' => $this->discountNote,
                    'redeem_points' => $this->pointsRedeem[0],
                    'order_note'    => $this->orderNote,
                    'delivery_at'   => $this->deliver ? $this->deliveryDate.' '.$this->deliveryTime : null,
                ],
            );
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }

        $this->lastSale = [
            'id'      => $sale->id,
            'invoice' => $sale->invoice_number,
            'total'   => $sale->total_amount,
            'paid'    => $sale->paid_amount,
            'change'  => $sale->change_amount,
            'debt'    => $sale->debt_amount,
            'items'   => count($this->cart),
            'escpos'  => \App\Support\ReceiptEscPos::base64($sale, TenantContext::current()),   // printer Bluetooth (RawBT)
        ];
        $this->showSuccess = true;
        $this->dispatch('toast', message: $sale->debt_amount > 0 ? 'Transaksi tersimpan (hutang)' : 'Transaksi tersimpan');

        $this->cart = [];
        $this->paid = 0;
        $this->method = 'tunai';
        $this->discount = 0;
        $this->discountNote = '';
        $this->customerId = null;
        $this->payAsDebt = false;
        $this->reset(['deliver', 'deliveryDate', 'deliveryTime', 'orderNote']);
        $this->usePoints = false;
    }

    public function with(): array
    {
        $q = trim($this->search);
        $productQuery = Product::active()
            ->with('category:id,name')
            ->when($this->categoryId, fn ($qq) => $qq->where('category_id', $this->categoryId))
            ->when($q !== '', fn ($qq) => $qq->where(function ($w) use ($q) {
                $w->where('name', 'like', '%'.$q.'%')
                  ->orWhere('barcode', $q)
                  ->orWhere('sku', 'like', '%'.$q.'%');
            }));

        $productTotal = (clone $productQuery)->count();
        // Stok habis ditaruh paling bawah (menu tanpa hitung stok tidak pernah "habis")
        $products = $productQuery->orderByRaw('(track_stock = 1 AND stock <= 0)')->orderBy('name')->limit(60)->get();

        $categories = Category::whereHas('products', fn ($qq) => $qq->active())
            ->orderBy('name')
            ->get(['id', 'name']);

        $recentSales = Sale::with('customer:id,name')
            ->withCount('items')
            ->latest()
            ->limit(10)
            ->get();

        $cartQty = collect($this->cart)->pluck('qty', 'product_id');

        // Pelanggan
        $customer = $this->customerId ? Customer::find($this->customerId) : null;
        $customerResults = collect();
        if ($this->canDebt() && $this->showCustomerPicker) {
            $cq = Customer::query()->orderBy('name')->limit(8);
            if ($this->customerSearch !== '') {
                $cq->where(function ($qq) {
                    $qq->where('name', 'like', '%'.$this->customerSearch.'%')
                       ->orWhere('phone', 'like', '%'.$this->customerSearch.'%');
                });
            }
            $customerResults = $cq->get();
        }

        $tenant = TenantContext::current();
        $payMethods = \App\Support\PaymentMethods::enabled($tenant);
        $payAccounts = \App\Support\PaymentMethods::accounts($tenant);
        $qrisUrl = \App\Support\PaymentMethods::qrisUrl($tenant);

        // Kenali barang dari kamera: tanpa barang yang diajarkan, mode Barang menampilkan ajakan mengajari
        $canVisual = PlanLimits::can($tenant, 'visual_scan');
        $hasVisuals = $canVisual && ProductVisual::exists();
        $canTeach = TenantContext::hasRole(['owner', 'admin']);

        return compact('products', 'productTotal', 'categories', 'recentSales', 'cartQty', 'customer', 'customerResults', 'payMethods', 'payAccounts', 'qrisUrl', 'canVisual', 'hasVisuals', 'canTeach');
    }
};
?>

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
@endpush

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    // Monogram barang (belum ada foto produk): inisial + warna stabil per id
    $tones = [
        'bg-zest-soft text-forest-800',
        'bg-amber-100 text-amber-800',
        'bg-sky-100 text-sky-800',
        'bg-rose-100 text-rose-800',
        'bg-violet-100 text-violet-800',
        'bg-emerald-100 text-emerald-800',
    ];
    $tone = fn ($id) => $tones[$id % count($tones)];
    // Ambil kata yang diawali huruf ("Aqua 600ml" -> "A", bukan "A6")
    $initials = function ($name) {
        $words = collect(preg_split('/\s+/', trim($name)))->filter(fn ($w) => preg_match('/^\p{L}/u', $w));
        $letters = $words->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
        return mb_strtoupper($letters !== '' ? $letters : mb_substr(trim($name), 0, 2));
    };
    $itemCount = collect($cart)->sum('qty');
    $isCash = $this->method === 'tunai';
    $canSave = count($cart) > 0 && (! $isCash || $this->paid >= $this->total || ($this->customerId && $this->canDebt() && $this->debtAmount > 0));
    $isDebtSale = $this->debtAmount > 0;
    // Uang dibayar belum cukup & tidak dicatat hutang → tandai merah supaya kasir tahu kenapa belum bisa diproses
    $shortBy = $isCash && ! $isDebtSale ? max(0, $this->total - $this->paid) : 0;
    $isShort = count($cart) > 0 && $this->paid > 0 && $shortBy > 0;
@endphp

{{-- Segarkan stok tiap 30 detik saat halaman terlihat (dulu tiap 2,5 detik, juga di latar belakang) --}}
<div class="font-display text-forest-900" wire:poll.30s.visible
     x-data="{ sheet: false }"
     x-effect="if ($wire.showSuccess) sheet = false"
     @keydown.escape.window="sheet = false">

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_350px] xl:grid-cols-[minmax(0,1fr)_380px] lg:gap-5 lg:items-start">

        {{-- ================= KIRI: katalog ================= --}}
        <section class="min-w-0 {{ count($cart) > 0 ? 'pb-24 lg:pb-0' : '' }}">

            {{-- Judul + cari + riwayat --}}
            {{-- Judul & cari berdampingan kalau kolom katalog cukup lebar (lihat .sell-head di app.css) --}}
            <div class="sell-head"><div class="sell-head-row">
                <div class="min-w-0">
                    <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Kasir</h1>
                    <div class="mt-0.5 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <p class="text-[13px] text-forest-900/50 whitespace-nowrap">{{ now()->translatedFormat('l, j F Y') }}</p>
                        @include('partials.shift-status')
                        @include('partials.offline.status')
                    </div>
                </div>
                <div class="sell-tools flex items-center gap-2">
                    <div class="relative flex-1 min-w-0" data-tour="sell-search">
                        <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                        <input type="text"
                               wire:model.live.debounce.200ms="search"
                               wire:keydown.enter.prevent="addByBarcodeOrSearch"
                               placeholder="Cari atau scan barcode…"
                               autofocus
                               autocomplete="off"
                               class="sell-search-input auth-input !h-12 pl-12 pr-[104px] !text-[16px]">
                        {{-- Status scanner fisik + tombol kamera --}}
                        <div class="absolute right-1.5 top-1/2 -translate-y-1/2 flex items-center gap-1">
                            <span class="sell-scan-status h-9 px-2 rounded-xl bg-canvas text-forest-900/50 flex items-center gap-1 text-[10px] font-semibold" title="Scanner siap — scan kapan saja, tidak perlu klik kolom ini">
                                <span wire:loading.remove wire:target="search,addByBarcodeOrSearch,scan" class="relative flex w-1.5 h-1.5"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-1.5 h-1.5 rounded-full bg-emerald-500"></span></span>
                                <svg wire:loading wire:target="search,addByBarcodeOrSearch,scan" class="w-3.5 h-3.5 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 5h2v14H3zM7 5h1v14H7zM10 5h2v14h-2zM14 5h1v14h-1zM17 5h2v14h-2z"/></svg>
                            </span>
                            <button type="button" @click="$dispatch('pos-camera')" title="Scan pakai kamera"
                                    class="tap h-9 w-9 rounded-xl bg-forest-900 text-zest flex items-center justify-center" aria-label="Scan pakai kamera">
                                <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/></svg>
                            </button>
                        </div>
                    </div>

                    {{-- Transaksi terakhir: daftar ringkas di balik tombol, supaya katalog langsung terlihat --}}
                    @if($recentSales->isNotEmpty())
                        <div x-data="{ open: false }" class="relative shrink-0" @keydown.escape="open = false">
                            <button type="button" @click="open = ! open" :aria-expanded="open" title="Transaksi terakhir" aria-label="Transaksi terakhir"
                                    class="sell-btn tap h-12 w-12 xl:w-auto xl:px-4 rounded-full bg-white border border-forest-900/10 hover:border-forest-900/25 text-[13px] font-semibold flex items-center justify-center gap-2 transition">
                                <x-icon name="history" class="w-[18px] h-[18px] text-forest-900/70" />
                                <span class="sell-label hidden xl:inline">Riwayat</span>
                            </button>
                            <div x-show="open" x-cloak @click.outside="open = false"
                                 x-transition:enter="transition ease-out-soft duration-200"
                                 x-transition:enter-start="opacity-0 -translate-y-1"
                                 x-transition:enter-end="opacity-100 translate-y-0"
                                 class="absolute right-0 mt-2 w-[min(20rem,calc(100vw-2rem))] rounded-[22px] bg-white border border-forest-900/5 shadow-2xl shadow-forest-950/15 p-2 z-30">
                                <div class="px-3 pt-1.5 pb-2 flex items-center justify-between">
                                    <span class="text-[14px] font-bold">Transaksi Terakhir</span>
                                    <span class="text-[11px] text-forest-900/45">{{ $recentSales->count() }} terbaru</span>
                                </div>
                                <ul class="max-h-80 overflow-y-auto">
                                    @foreach($recentSales as $s)
                                        @php $isDebt = $s->debt_amount > 0 && ! $s->is_paid_off; @endphp
                                        <li wire:key="recent-{{ $s->id }}">
                                            <a href="{{ route('sales.detail', $s->id) }}" wire:navigate
                                               class="flex items-center gap-3 px-3 py-2.5 rounded-2xl hover:bg-canvas transition">
                                                <span class="min-w-0 flex-1">
                                                    <span class="block font-semibold text-[13px] truncate">{{ $s->customer?->name ?? 'Pelanggan umum' }}</span>
                                                    <span class="block text-[11px] text-forest-900/45">#{{ \Illuminate\Support\Str::afterLast($s->invoice_number, '-') }} · {{ $s->items_count }} barang · {{ $s->created_at->format('H:i') }}</span>
                                                </span>
                                                <span class="text-right shrink-0">
                                                    <span class="block text-[13px] font-bold">{{ $rp($s->total_amount) }}</span>
                                                    <span class="inline-block mt-0.5 text-[10px] font-semibold px-1.5 py-px rounded-full {{ $isDebt ? 'bg-amber-100 text-amber-700' : 'bg-zest-soft text-forest-800' }}">{{ $isDebt ? 'Hutang' : 'Lunas' }}</span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    @include('partials.cashier-mode-button')
                </div>
            </div></div>

            {{-- Kategori --}}
            @if($categories->isNotEmpty())
                <div class="mt-5 md:mt-6 -mx-4 px-4 sm:mx-0 sm:px-0 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <div class="inline-flex sm:flex min-w-full gap-1 p-1 rounded-full bg-white border border-forest-900/5">
                        @foreach(collect([['id' => null, 'name' => 'Semua']])->concat($categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])) as $cat)
                            @php $on = $categoryId === $cat['id']; @endphp
                            <button type="button" wire:click="$set('categoryId', {{ $cat['id'] ?? 'null' }})"
                                    class="sm:flex-1 shrink-0 h-10 px-5 rounded-full text-[13px] font-semibold whitespace-nowrap transition-colors
                                           {{ $on ? 'bg-forest-900 text-white shadow-md shadow-forest-900/15' : 'text-forest-900/55 hover:text-forest-900 hover:bg-canvas' }}">
                                {{ $cat['name'] }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Daftar barang --}}
            @php
                // Kelas ditulis utuh supaya terbaca Tailwind
                $size = [
                    's' => ['grid' => 'grid-cols-[repeat(auto-fill,minmax(100px,1fr))] gap-2', 'img' => 'aspect-[2/1]', 'mono' => 'text-[15px]', 'btn' => 'w-7 h-7 min-w-7 rounded-lg text-[12px]', 'name' => 'text-[12px]', 'price' => 'text-[13px]'],
                    'm' => ['grid' => 'grid-cols-[repeat(auto-fill,minmax(124px,1fr))] gap-2.5', 'img' => 'aspect-[16/10]', 'mono' => 'text-[20px]', 'btn' => 'w-8 h-8 min-w-8 rounded-[10px] text-[13px]', 'name' => 'text-[13px]', 'price' => 'text-[15px]'],
                    'l' => ['grid' => 'grid-cols-[repeat(auto-fill,minmax(168px,1fr))] gap-3', 'img' => 'aspect-[4/3]', 'mono' => 'text-[28px]', 'btn' => 'w-9 h-9 min-w-9 rounded-xl text-[14px]', 'name' => 'text-[14px]', 'price' => 'text-[17px]'],
                ][$cardSize] ?? null;
                $size ??= ['grid' => 'grid-cols-[repeat(auto-fill,minmax(124px,1fr))] gap-2.5', 'img' => 'aspect-[16/10]', 'mono' => 'text-[20px]', 'btn' => 'w-8 h-8 min-w-8 rounded-[10px] text-[13px]', 'name' => 'text-[13px]', 'price' => 'text-[15px]'];
            @endphp
            <div class="mt-5 md:mt-6 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-[17px] font-bold">{{ BusinessType::term('product') }}</h2>
                    <span class="block text-[12px] text-forest-900/45 truncate">
                        Menampilkan {{ $products->count() }}@if($productTotal > $products->count()) dari {{ $productTotal }}@endif {{ mb_strtolower(BusinessType::term('product')) }}
                    </span>
                </div>
                {{-- Ukuran kartu: kecil (lebih banyak terlihat) sampai besar (lebih mudah ditekan) --}}
                <div class="shrink-0 flex items-center gap-0.5 p-1 rounded-full bg-white border border-forest-900/5" role="radiogroup" aria-label="Ukuran kartu">
                    @foreach(['s' => ['Kecil', 'M4 4h4v4H4zM10 4h4v4h-4zM16 4h4v4h-4zM4 10h4v4H4zM10 10h4v4h-4zM16 10h4v4h-4zM4 16h4v4H4zM10 16h4v4h-4zM16 16h4v4h-4z'],
                              'm' => ['Sedang', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z'],
                              'l' => ['Besar', 'M4 4h16v16H4z']] as $key => [$label, $path])
                        <button type="button" wire:click="$set('cardSize', '{{ $key }}')" role="radio" aria-checked="{{ $cardSize === $key ? 'true' : 'false' }}" aria-label="Kartu {{ mb_strtolower($label) }}" title="{{ $label }}"
                                class="tap w-9 h-9 rounded-full flex items-center justify-center transition-colors {{ $cardSize === $key ? 'bg-forest-900 text-zest' : 'text-forest-900/45 hover:text-forest-900 hover:bg-canvas' }}">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="{{ $path }}"/></svg>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="mt-3 grid {{ $size['grid'] }}" wire:loading.class="opacity-60" wire:target="search,categoryId" data-tour="sell-items">
                @forelse($products as $p)
                    @php
                        $qty = (int) ($cartQty[$p->id] ?? 0);
                        $out = $p->track_stock && $p->stock <= 0;
                        $atMax = $qty > 0 && $p->track_stock && $qty >= $p->stock;
                    @endphp
                    {{-- Kartu bergambar: tap kartu = tambah 1, tombol − di bawah untuk mengurangi --}}
                    <div wire:key="prod-{{ $p->id }}"
                         class="relative flex flex-col rounded-[20px] bg-white p-2 border transition-all duration-200
                                {{ $qty > 0 ? 'border-forest-900/80 shadow-lg shadow-forest-900/10' : 'border-forest-900/5 hover:border-forest-900/15 hover:shadow-lg hover:shadow-forest-900/5' }}
                                {{ $out ? 'opacity-55' : '' }}">
                        <button type="button" wire:click="addToCart({{ $p->id }})" @disabled($out || $atMax) aria-label="Tambah {{ $p->name }}" @if($atMax) title="Sudah sebanyak stok" @endif
                                class="group block w-full text-left disabled:cursor-not-allowed">
                            <span class="relative block {{ $size['img'] }} rounded-[14px] overflow-hidden {{ $p->image_path ? 'bg-canvas' : $tone($p->id) }}">
                                @if($p->image_path)
                                    <img src="{{ $p->image_url }}" alt="" loading="lazy" class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-[1.03]">
                                @else
                                    <span class="w-full h-full flex items-center justify-center {{ $size['mono'] }} font-extrabold tracking-tight">{{ $initials($p->name) }}</span>
                                @endif
                                @if($qty > 0)
                                    <span class="absolute top-1.5 right-1.5 {{ $size['btn'] }} px-1.5 font-extrabold flex items-center justify-center shadow-md transition-colors {{ $atMax ? 'bg-white text-forest-900/40' : 'bg-zest text-forest-900' }}">{{ $qty }}</span>
                                @elseif(! $out)
                                    <span class="absolute top-1.5 right-1.5 {{ $size['btn'] }} bg-forest-900 text-zest flex items-center justify-center shadow-md transition-transform group-active:scale-90">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                    </span>
                                @endif
                                @if($out)
                                    <span class="absolute bottom-1.5 left-1.5 px-2 py-0.5 rounded-full bg-forest-900 text-white text-[10px] font-bold">HABIS</span>
                                @endif
                            </span>
                            <span class="mt-2 px-1 block font-semibold {{ $size['name'] }} leading-snug line-clamp-2">{{ $p->name }}</span>
                            <span class="mt-0.5 px-1 block text-[11px] truncate {{ $p->track_stock && $p->stock > 0 && $p->stock <= $p->min_stock ? 'text-amber-600 font-medium' : 'text-forest-900/45' }}">
                                {{ $p->unit }}@if($p->track_stock) · Stok {{ number_format($p->stock, 0, ',', '.') }}@endif
                            </span>
                        </button>

                        <div class="mt-auto pt-1.5 px-1 flex items-center justify-between gap-2">
                            <div class="{{ $size['price'] }} font-extrabold tracking-tight whitespace-nowrap">
                                <span class="text-[11px] font-bold text-forest-600 align-top mr-0.5">Rp</span>{{ number_format($p->selling_price, 0, ',', '.') }}
                            </div>
                            @if($qty > 0)
                                <button type="button" wire:click="decProduct({{ $p->id }})" aria-label="Kurangi {{ $p->name }}"
                                        class="tap w-8 h-8 shrink-0 rounded-full bg-canvas text-forest-900 flex items-center justify-center hover:bg-forest-900/10 transition">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14" stroke-linecap="round"/></svg>
                                </button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="col-span-full rounded-[22px] bg-white border border-dashed border-forest-900/15 px-6 py-12 text-center">
                        <span class="mx-auto w-14 h-14 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center">
                            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5 12 12l9-4.5 M12 12v9" stroke-linejoin="round"/></svg>
                        </span>
                        @if($search !== '' || $categoryId)
                            <div class="mt-4 font-semibold">Tidak ada {{ mb_strtolower(BusinessType::term('product')) }} cocok</div>
                            <p class="mt-1 text-sm text-forest-900/50">Coba kata lain atau pilih kategori "Semua".</p>
                        @else
                            <div class="mt-4 font-semibold">Belum ada {{ mb_strtolower(BusinessType::term('product')) }}</div>
                            <p class="mt-1 text-sm text-forest-900/50">
                                @if(in_array($currentRole ?? null, ['owner', 'admin'], true))
                                    <a href="{{ route('products') }}" class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">Tambah {{ mb_strtolower(BusinessType::term('product')) }}</a> dulu untuk mulai jualan.
                                @else
                                    Minta owner atau admin menambahkan barang.
                                @endif
                            </p>
                        @endif
                    </div>
                @endforelse
            </div>
        </section>

        {{-- Backdrop sheet (HP) --}}
        <div x-show="sheet" x-cloak x-transition.opacity @click="sheet = false"
             class="lg:hidden fixed inset-0 z-[35] bg-forest-950/50 backdrop-blur-[2px]"></div>

        {{-- ================= KANAN: panel pesanan (sheet di HP) ================= --}}
        <aside data-tour="sell-cart" class="fixed inset-x-0 bottom-0 z-40 max-h-[90vh] flex flex-col rounded-t-[28px] bg-white shadow-2xl shadow-black/20
                      translate-y-full transition-transform duration-300 ease-out
                      lg:sticky lg:top-[var(--pos-top,4.5rem)] lg:z-auto lg:max-h-[var(--pos-max,calc(100vh-10rem))] lg:rounded-[28px] lg:border lg:border-forest-900/5 lg:shadow-xl lg:shadow-forest-900/5 lg:!translate-y-0"
               :class="sheet && '!translate-y-0'">

            {{-- Grab handle (HP) --}}
            <button type="button" @click="sheet = false" class="lg:hidden pt-3 pb-1 flex justify-center" aria-label="Tutup">
                <span class="w-10 h-1.5 rounded-full bg-forest-900/15"></span>
            </button>

            {{-- Kepala --}}
            <div class="px-4 pt-2 lg:pt-4 pb-3 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h2 class="text-[17px] font-bold">Pesanan</h2>
                    @if($itemCount > 0)
                        <span class="min-w-6 h-6 px-2 rounded-full bg-zest text-forest-900 text-[12px] font-bold flex items-center justify-center">{{ $itemCount }}</span>
                    @endif
                </div>
                @if(count($cart) > 0)
                    <button type="button" wire:click="clearCart" wire:confirm="Kosongkan semua barang di keranjang?"
                            class="text-[13px] font-semibold text-rose-600 hover:text-rose-700">Kosongkan</button>
                @endif
            </div>

            <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 pb-3 space-y-4">

                {{-- Pelanggan --}}
                <div>
                    <div class="text-[12px] font-semibold text-forest-900/50 mb-1.5">Pelanggan</div>
                    @if($this->canDebt())
                        @if($customer)
                            <div class="rounded-2xl border border-forest-900/10 p-3">
                                <div class="flex items-center gap-3">
                                    <span class="w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center font-bold">{{ $initials($customer->name) }}</span>
                                    <div class="min-w-0 flex-1">
                                        <div class="font-semibold text-[14px] truncate">{{ $customer->name }}</div>
                                        <div class="text-[12px] text-forest-900/45 truncate">
                                            {{ $customer->phone ?: 'Tanpa nomor HP' }}
                                            @if($customer->debt_balance > 0)
                                                · <span class="text-amber-600 font-medium">hutang {{ $rp($customer->debt_balance) }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    <button type="button" wire:click="clearCustomer" class="text-[12px] font-semibold text-forest-900/50 hover:text-rose-600">Lepas</button>
                                </div>
                                @php $program = \App\Models\LoyaltyProgram::active(); @endphp
                                @if($program)
                                    <label class="mt-3 pt-3 border-t border-forest-900/5 flex items-center justify-between gap-3 {{ $customer->points >= $program->min_redeem ? 'cursor-pointer' : 'opacity-50' }}">
                                        <span>
                                            <span class="block text-[13px] font-semibold">Pakai poin <span class="text-forest-900/50 font-medium">· {{ number_format($customer->points, 0, ',', '.') }} poin</span></span>
                                            <span class="block text-[11px] text-forest-900/45">
                                                {{ $customer->points >= $program->min_redeem ? '1 poin = '.$rp($program->point_value).($this->pointsRedeem[1] ? ' · potong '.$rp($this->pointsRedeem[1]) : '') : 'Minimal '.$program->min_redeem.' poin untuk ditukar' }}
                                            </span>
                                        </span>
                                        <span class="relative shrink-0">
                                            <input type="checkbox" wire:model.live="usePoints" class="peer sr-only" @disabled($customer->points < $program->min_redeem)>
                                            <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors"></span>
                                            <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                                        </span>
                                    </label>
                                @endif
                                <label class="mt-3 pt-3 border-t border-forest-900/5 flex items-center justify-between gap-3 cursor-pointer">
                                    <span>
                                        <span class="block text-[13px] font-semibold">Bayar nanti (hutang)</span>
                                        <span class="block text-[11px] text-forest-900/45">Sisa pembayaran dicatat sebagai hutang.</span>
                                    </span>
                                    <span class="relative shrink-0">
                                        <input type="checkbox" wire:model.live="payAsDebt" class="peer sr-only">
                                        <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors"></span>
                                        <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                                    </span>
                                </label>
                            </div>
                        @else
                            <button type="button" wire:click="$set('showCustomerPicker', true)"
                                    class="w-full h-11 px-3.5 rounded-2xl border border-forest-900/10 hover:border-forest-900/25 flex items-center justify-between text-[13px] transition">
                                <span class="flex items-center gap-2.5 text-forest-900/50">
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.2"/><path d="M4 21c0-4 3.5-6 8-6s8 2 8 6"/></svg>
                                    Pilih pelanggan <span class="text-forest-900/35">(opsional)</span>
                                </span>
                                <svg class="w-4 h-4 text-forest-900/40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                        @endif
                    @else
                        <div class="h-12 px-4 rounded-2xl bg-canvas flex items-center justify-between text-[13px]">
                            <span class="text-forest-900/55">Pelanggan umum</span>
                            <span class="text-[11px] text-forest-900/40">Pilih pelanggan & hutang di Paket Lengkap</span>
                        </div>
                    @endif
                </div>

                {{-- Detail pesanan --}}
                <div>
                    <div class="text-[12px] font-semibold text-forest-900/50 mb-1.5">Detail Pesanan</div>
                    @if(count($cart) === 0)
                        <div class="rounded-2xl border border-dashed border-forest-900/15 px-5 py-8 text-center">
                            <span class="mx-auto w-12 h-12 rounded-full bg-canvas text-forest-900/40 flex items-center justify-center">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 1.95-1.55L21 8H6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/></svg>
                            </span>
                            <div class="mt-3 text-[14px] font-semibold">Keranjang masih kosong</div>
                            <div class="mt-0.5 text-[12px] text-forest-900/45">Pilih barang atau scan barcode.</div>
                        </div>
                    @else
                        <ul class="divide-y divide-forest-900/5">
                            @foreach($cart as $idx => $row)
                                @php $atMax = ($row['track'] ?? true) && $row['qty'] >= $row['stock']; @endphp
                                <li wire:key="cart-{{ $row['product_id'] }}" class="enter-rise py-2.5 first:pt-0 flex items-center gap-2.5">
                                    @if(! empty($row['image']))
                                        <img src="{{ $row['image'] }}" alt="" class="w-10 h-10 shrink-0 rounded-xl object-cover">
                                    @else
                                        <span class="w-10 h-10 shrink-0 rounded-xl flex items-center justify-center text-[12px] font-extrabold {{ $tone($row['product_id']) }}">{{ $initials($row['name']) }}</span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="font-semibold text-[13px] leading-snug truncate">{{ $row['name'] }}</span>
                                            <button type="button" wire:click="remove({{ $idx }})" aria-label="Hapus"
                                                    class="shrink-0 -mt-0.5 w-6 h-6 rounded-full text-forest-900/30 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                                            </button>
                                        </div>
                                        <div class="mt-1 flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-1">
                                                <button type="button" wire:click="dec({{ $idx }})" aria-label="Kurangi"
                                                        class="w-7 h-7 rounded-full bg-canvas hover:bg-forest-900/10 flex items-center justify-center transition">
                                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12h14" stroke-linecap="round"/></svg>
                                                </button>
                                                <span class="w-7 text-center text-[13px] font-bold">{{ $row['qty'] }}</span>
                                                <button type="button" wire:click="inc({{ $idx }})" aria-label="Tambah" @disabled($atMax) @if($atMax) title="Stok tinggal {{ $row['stock'] }}" @endif
                                                        class="w-7 h-7 rounded-full bg-forest-900 text-zest hover:bg-forest-800 flex items-center justify-center transition disabled:bg-canvas disabled:text-forest-900/25 disabled:cursor-not-allowed">
                                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                                </button>
                                            </div>
                                            <div class="text-right">
                                                <div class="text-[13px] font-bold">{{ $rp($row['price'] * $row['qty']) }}</div>
                                                <div class="text-[10px] {{ $atMax ? 'font-semibold text-amber-600' : 'text-forest-900/40' }}">{{ $atMax ? 'Stok tinggal '.$row['stock'] : '@ '.$rp($row['price']) }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                @if(count($cart) > 0)
                    {{-- Ringkasan --}}
                    <div>
                        <div class="text-[12px] font-semibold text-forest-900/50 mb-1.5">Ringkasan</div>
                        <div class="relative rounded-t-2xl bg-canvas px-3.5 pt-3 pb-3.5 space-y-2 text-[13px]">
                            <div class="flex justify-between">
                                <span class="text-forest-900/55">Subtotal</span>
                                <span class="font-semibold">{{ $rp($this->subtotal) }}</span>
                            </div>
                            @if($this->canDiscount())
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-forest-900/55 shrink-0">Diskon</span>
                                    <div class="w-36">
                                        <x-ui.rupiah-input wireModel="discount" :max="$this->subtotal" placeholder="0"
                                                           class="!h-9 !rounded-xl !border-forest-900/10 !bg-white !text-[13px] !text-right focus:!border-forest-700 focus:!ring-zest/50" />
                                    </div>
                                </div>
                                @if($this->effectiveDiscount > 0)
                                    <input type="text" wire:model.live="discountNote" placeholder="Catatan diskon (opsional)"
                                           class="w-full h-9 rounded-xl border-forest-900/10 bg-white text-[12px] focus:border-forest-700 focus:ring-zest/50">
                                @endif
                            @else
                                <a href="{{ route('more.plan') }}" class="flex justify-between text-forest-900/45 hover:text-forest-900">
                                    <span>+ Diskon</span>
                                    <span class="text-[11px]">tersedia di Paket Lengkap</span>
                                </a>
                            @endif
                            @if($this->pointsRedeem[1] > 0)
                                <div class="flex justify-between text-[13px]">
                                    <span class="text-forest-900/55">Tukar {{ $this->pointsRedeem[0] }} poin</span>
                                    <span class="font-semibold text-forest-700">−{{ $rp($this->pointsRedeem[1]) }}</span>
                                </div>
                            @endif
                            <div class="pt-2.5 border-t border-dashed border-forest-900/15 flex items-baseline justify-between">
                                <span class="font-bold text-[14px]">Total</span>
                                <span class="font-extrabold text-[20px] tracking-tight">{{ $rp($this->total) }}</span>
                            </div>
                        </div>
                        {{-- Sobekan struk --}}
                        <div class="h-2.5 bg-canvas [mask-image:linear-gradient(135deg,#000_50%,transparent_50%),linear-gradient(-135deg,#000_50%,transparent_50%)] [mask-size:10px_10px] [mask-repeat:repeat-x] [-webkit-mask-image:linear-gradient(135deg,#000_50%,transparent_50%),linear-gradient(-135deg,#000_50%,transparent_50%)] [-webkit-mask-size:10px_10px] [-webkit-mask-repeat:repeat-x]"></div>
                    </div>

                    {{-- Jadwal kirim & catatan: opsional, tampil di invoice --}}
                    <div>
                        <div class="text-[12px] font-semibold text-forest-900/50 mb-1.5">Pengiriman & catatan <span class="font-normal text-forest-900/35">(opsional)</span></div>
                        <div class="rounded-2xl border border-forest-900/10 px-3.5 py-3 space-y-3">
                            <label class="flex items-center justify-between gap-3 cursor-pointer">
                                <span class="flex items-center gap-2 text-[13px] font-semibold"><x-icon name="truck" class="w-[18px] h-[18px] text-forest-900/45" /> Pesanan dikirim</span>
                                <span class="relative shrink-0">
                                    <input type="checkbox" wire:model="deliver" class="peer sr-only">
                                    <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50"></span>
                                    <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                                </span>
                            </label>
                            <div x-show="$wire.deliver" x-cloak class="grid grid-cols-[minmax(0,1fr)_7rem] gap-2">
                                <x-ui.date wire:model="deliveryDate" placeholder="Tanggal kirim" ariaLabel="Tanggal kirim" :min="now()->toDateString()" class="!h-10 !px-3 !text-[13px]" />
                                <input type="time" wire:model="deliveryTime" aria-label="Jam kirim" class="w-full h-10 px-2.5 rounded-xl border-forest-900/10 bg-white text-[13px] focus:border-forest-700 focus:ring-zest/50">
                            </div>
                            <textarea wire:model="orderNote" rows="1" maxlength="300" aria-label="Catatan pesanan" placeholder="Catatan pesanan, mis. kirim ke lobi"
                                      class="block w-full rounded-xl border-forest-900/10 bg-white text-[13px] focus:border-forest-700 focus:ring-zest/50"></textarea>
                        </div>
                    </div>

                    {{-- Pembayaran --}}
                    <div>
                        <div class="text-[12px] font-semibold text-forest-900/50 mb-1.5">Pembayaran</div>
                        {{-- Pilih metode: hanya yang dinyalakan di Metode pembayaran --}}
                        @if(count($payMethods) > 1)
                            <div class="mb-2.5 grid {{ [2 => 'grid-cols-2', 3 => 'grid-cols-3'][count($payMethods)] ?? 'grid-cols-4' }} gap-1 p-1 rounded-2xl bg-canvas" role="radiogroup" aria-label="Metode bayar">
                                @foreach($payMethods as $key => $label)
                                    <button type="button" wire:click="$set('method', '{{ $key }}')" role="radio" aria-checked="{{ $this->method === $key ? 'true' : 'false' }}"
                                            class="h-9 rounded-xl text-[12px] font-semibold transition {{ $this->method === $key ? 'bg-white text-forest-900 shadow-sm' : 'text-forest-900/55 hover:text-forest-900' }}">{{ $label }}</button>
                                @endforeach
                            </div>
                        @endif

                        @if($isCash)
                            <div class="grid grid-cols-4 gap-1.5">
                                <button type="button" wire:click="$set('paid', {{ $this->total }})"
                                        class="h-9 rounded-xl text-[12px] font-semibold transition {{ $this->paid === $this->total ? 'bg-forest-900 text-zest' : 'bg-canvas hover:bg-forest-900/10' }}">Uang pas</button>
                                @foreach([20000, 50000, 100000] as $q)
                                    @php $val = max($this->total, $q); @endphp
                                    <button type="button" wire:click="$set('paid', {{ $val }})"
                                            class="h-9 rounded-xl text-[12px] font-semibold transition {{ $this->paid === $val && $val !== $this->total ? 'bg-forest-900 text-zest' : 'bg-canvas hover:bg-forest-900/10' }}">{{ $q / 1000 }}rb</button>
                                @endforeach
                            </div>
                            <label class="mt-2.5 block">
                                <span class="text-[12px] text-forest-900/55">Uang dibayar</span>
                                <div class="mt-1">
                                    <x-ui.rupiah-input wireModel="paid" placeholder="0" aria-describedby="pos-paid-status" :aria-invalid="$isShort ? 'true' : 'false'"
                                                       class="!h-11 !rounded-xl !text-[16px] !font-semibold {{ $isShort ? '!border-rose-400 !bg-rose-50/40 focus:!border-rose-500 focus:!ring-rose-100' : '!border-forest-900/10 focus:!border-forest-700 focus:!ring-zest/50' }}" />
                                </div>
                            </label>

                            @if($isDebtSale)
                                <div class="mt-3 flex items-center justify-between rounded-xl bg-amber-50 px-3.5 py-2.5 text-[13px]">
                                    <span class="text-amber-700">Dicatat sebagai hutang</span>
                                    <span class="font-bold text-amber-700">{{ $rp($this->debtAmount) }}</span>
                                </div>
                            @elseif($isShort)
                                <div id="pos-paid-status" role="status" class="enter-fade mt-3 rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 text-[13px]">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-1.5 font-semibold text-rose-700"><x-icon name="alert" class="w-4 h-4" stroke="2" /> Uang kurang</span>
                                        <span class="font-bold text-rose-700">{{ $rp($shortBy) }}</span>
                                    </div>
                                    @if($this->canDebt() && ! $this->customerId)
                                        <div class="mt-1 text-[11px] text-rose-700/70">Pilih pelanggan kalau sisanya mau dicatat sebagai hutang.</div>
                                    @endif
                                </div>
                            @elseif($this->paid <= 0)
                                <div id="pos-paid-status" class="mt-3 flex items-center justify-between rounded-xl bg-canvas px-3.5 py-2.5 text-[13px]">
                                    <span class="text-forest-900/55">Isi uang dibayar atau pilih <b class="font-semibold text-forest-900/70">Uang pas</b></span>
                                </div>
                            @else
                                <div id="pos-paid-status" role="status" class="mt-3 flex items-center justify-between rounded-xl px-3.5 py-2.5 text-[13px] {{ $this->change > 0 ? 'bg-zest-soft' : 'bg-canvas' }}">
                                    <span class="flex items-center gap-1.5 text-forest-900/60">
                                        <span class="w-4 h-4 rounded-full bg-forest-900 text-zest flex items-center justify-center"><svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5"><path class="draw-check" d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                                        {{ $this->change > 0 ? 'Kembalian' : 'Uang pas' }}
                                    </span>
                                    <span class="font-bold">{{ $rp($this->change) }}</span>
                                </div>
                            @endif
                        @else
                            {{-- Non-tunai: tunjukkan tujuan bayar, kasir proses setelah uang masuk --}}
                            <div class="enter-fade rounded-2xl border border-forest-900/10 p-3.5">
                                <div class="flex items-baseline justify-between">
                                    <span class="text-[12px] text-forest-900/55">Tagihan {{ $payMethods[$this->method] ?? '' }}</span>
                                    <span class="text-[18px] font-extrabold tracking-tight">{{ $rp($this->total) }}</span>
                                </div>
                                @if($this->method === 'qris')
                                    @if($qrisUrl)
                                        <img src="{{ $qrisUrl }}" alt="QRIS" class="mt-3 mx-auto w-full max-w-[180px] aspect-square object-contain rounded-xl border border-forest-900/10 bg-white">
                                    @else
                                        <div class="mt-3 rounded-xl bg-canvas px-3 py-2.5 text-[12px] text-forest-900/55">Gambar QRIS belum diunggah. Tunjukkan QRIS fisik di meja kasir.</div>
                                    @endif
                                    <p class="mt-2.5 text-[12px] text-forest-900/55">Minta pembeli scan, lalu tekan Proses setelah notifikasi uang masuk.</p>
                                @elseif($this->method === 'transfer')
                                    <ul class="mt-3 space-y-2">
                                        @forelse($payAccounts as $acc)
                                            <li x-data="{ copied: false }" class="rounded-xl bg-canvas px-3 py-2.5 flex items-center gap-3">
                                                <span class="min-w-0 flex-1">
                                                    <span class="block text-[11px] font-semibold text-forest-900/50">{{ $acc['bank'] }} · {{ $acc['name'] }}</span>
                                                    <span class="block text-[15px] font-bold tracking-wide">{{ $acc['number'] }}</span>
                                                </span>
                                                <button type="button" @click="navigator.clipboard?.writeText(@js($acc['number'])); copied = true; setTimeout(() => copied = false, 1500)"
                                                        class="h-8 px-3 rounded-full bg-white border border-forest-900/10 text-[12px] font-semibold transition" x-text="copied ? 'Tersalin' : 'Salin'">Salin</button>
                                            </li>
                                        @empty
                                            <li class="rounded-xl bg-canvas px-3 py-2.5 text-[12px] text-forest-900/55">Belum ada rekening. Tambahkan di Metode pembayaran.</li>
                                        @endforelse
                                    </ul>
                                    <p class="mt-2.5 text-[12px] text-forest-900/55">Cek mutasi atau bukti transfer, lalu tekan Proses.</p>
                                @else
                                    <p class="mt-2.5 text-[12px] text-forest-900/55">Masukkan nominal di mesin EDC, minta pembeli tap/gesek kartu, lalu tekan Proses setelah struk EDC keluar.</p>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Tombol proses --}}
            <div class="px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] border-t border-forest-900/5">
                @if(count($cart) > 0 && ! $canSave)
                    <p class="mb-2 text-center text-[12px] font-medium {{ $isShort ? 'text-rose-600' : 'text-forest-900/50' }}">
                        {{ $isShort ? 'Uang dibayar kurang '.$rp($shortBy).' dari total' : 'Isi uang dibayar dulu untuk memproses' }}
                    </p>
                @endif
                <button type="button" wire:click="save"
                        class="group tap relative w-full h-12 rounded-full font-semibold text-[15px] transition disabled:opacity-40 disabled:cursor-not-allowed
                               {{ $isDebtSale ? 'bg-amber-500 hover:bg-amber-600 text-white' : 'bg-forest-900 hover:bg-forest-800 text-white shadow-xl shadow-forest-900/15' }}"
                        wire:loading.attr="disabled" wire:target="save"
                        @disabled(! $canSave)>
                    {{-- Satu pembungkus: wire:loading menimpa display elemen yang ditandai --}}
                    <span wire:loading.remove wire:target="save">
                        {{ $isDebtSale ? 'Simpan sebagai Hutang' : 'Proses Transaksi' }}
                        <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full flex items-center justify-center {{ $isDebtSale ? 'bg-white text-amber-600' : 'bg-zest text-forest-900' }}">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </span>
                    <span wire:loading.flex wire:target="save" class="items-center gap-2">
                        <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                        Memproses…
                    </span>
                </button>
            </div>
        </aside>
    </div>

    {{-- Bar keranjang (HP) --}}
    @if(count($cart) > 0)
        <div class="lg:hidden fixed bottom-[4.75rem] inset-x-0 z-20 px-4 pb-safe">
            <button type="button" @click="sheet = true"
                    class="max-w-md mx-auto w-full h-14 rounded-full bg-forest-900 text-white pl-2 pr-2 flex items-center justify-between shadow-2xl shadow-forest-900/30">
                <span class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center text-[14px] font-extrabold">{{ $itemCount }}</span>
                    <span class="text-left leading-tight">
                        <span class="block text-[11px] text-white/55">Total belanja</span>
                        <span class="block text-[16px] font-bold">{{ $rp($this->total) }}</span>
                    </span>
                </span>
                <span class="h-10 px-5 rounded-full bg-white/10 text-[13px] font-semibold flex items-center gap-1.5">
                    Bayar
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
            </button>
        </div>
    @endif

    {{-- Modal pilih pelanggan --}}
    <div x-data x-show="$wire.showCustomerPicker" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 backdrop-blur-[2px]">
        <div x-show="$wire.showCustomerPicker"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showCustomerPicker = false"
             class="w-full sm:max-w-md bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl overflow-hidden">
            <div class="px-5 pt-5 pb-3 flex items-center justify-between">
                <div class="text-[18px] font-bold">{{ $showNewCustomer ? 'Pelanggan Baru' : 'Pilih Pelanggan' }}</div>
                <button wire:click="$set('showCustomerPicker', false)" class="w-9 h-9 rounded-full bg-canvas hover:bg-forest-900/10 flex items-center justify-center transition" aria-label="Tutup">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>
            @if($showNewCustomer)
                {{-- Form pelanggan baru: tersimpan lalu langsung dipilih untuk transaksi ini --}}
                <form novalidate wire:submit="createCustomer" class="enter-fade px-5 pb-5 space-y-3">
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Nama<x-ui.req /></span>
                        <input type="text" wire:model="newCustomerName" maxlength="100" placeholder="Mis. Bu Rina" autofocus
                               class="auth-input mt-1 !h-12 !text-[15px] {{ $errors->has('newCustomerName') ? '!border-rose-400' : '' }}">
                        @error('newCustomerName') <span data-error="newCustomerName" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Nomor HP <span class="font-normal text-forest-900/40">(opsional, untuk kirim struk WA)</span></span>
                        <input type="tel" inputmode="tel" wire:model="newCustomerPhone" maxlength="20" placeholder="08xx"
                               class="auth-input mt-1 !h-12 !text-[15px] {{ $errors->has('newCustomerPhone') ? '!border-rose-400' : '' }}">
                        @error('newCustomerPhone') <span data-error="newCustomerPhone" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <div class="pt-1 flex gap-2">
                        <button type="button" wire:click="$set('showNewCustomer', false)" class="tap flex-1 h-12 rounded-full bg-canvas hover:bg-forest-900/[0.06] font-semibold text-[14px] transition">Kembali</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="createCustomer"
                                class="tap flex-1 h-12 rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition disabled:opacity-60">Simpan & pilih</button>
                    </div>
                </form>
            @else
            <div class="px-5 pb-3 flex items-center gap-2">
                <div class="relative flex-1 min-w-0">
                    <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                    <input type="text" wire:model.live.debounce.300ms="customerSearch" placeholder="Cari nama / HP…"
                           class="auth-input !h-12 pl-12 !text-[15px]">
                </div>
                <button type="button" wire:click="startNewCustomer" title="Tambah pelanggan baru"
                        class="tap shrink-0 h-12 px-4 rounded-2xl bg-forest-900 hover:bg-forest-800 text-white text-[13px] font-semibold flex items-center gap-1.5 transition">
                    <x-icon name="user-plus" class="w-[18px] h-[18px] text-zest" /> Baru
                </button>
            </div>
            <ul class="max-h-80 overflow-y-auto px-3 pb-4">
                @forelse($customerResults as $c)
                    <li>
                        <button wire:click="selectCustomer({{ $c->id }})"
                                class="w-full text-left px-3 py-3 rounded-2xl hover:bg-canvas flex items-center gap-3 transition">
                            <span class="w-10 h-10 shrink-0 rounded-full flex items-center justify-center text-[13px] font-bold {{ $tone($c->id) }}">{{ $initials($c->name) }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold text-[14px] truncate">{{ $c->name }}</span>
                                <span class="block text-[12px] text-forest-900/45 truncate">{{ $c->phone ?: '—' }}</span>
                            </span>
                            @if($c->debt_balance > 0)
                                <span class="text-right shrink-0">
                                    <span class="block text-[10px] text-forest-900/40">Hutang</span>
                                    <span class="block text-[12px] font-bold text-amber-600">{{ $rp($c->debt_balance) }}</span>
                                </span>
                            @endif
                        </button>
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-forest-900/50 text-sm">
                        {{ $customerSearch !== '' ? 'Tidak ada pelanggan cocok.' : 'Belum ada pelanggan.' }}<br>
                        <button type="button" wire:click="startNewCustomer" class="mt-1 font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">
                            Tambah{{ $customerSearch !== '' ? ' "'.\Illuminate\Support\Str::limit($customerSearch, 24).'"' : '' }} sebagai pelanggan baru
                        </button>
                    </li>
                @endforelse
            </ul>
            @endif
        </div>
    </div>

    {{-- Modal sukses --}}
    {{-- ===== Scanner: penangkap scanner fisik + layar kamera ===== --}}
    <div x-data="posScanner()" @pos-camera.window="openCamera()" @keydown.escape.window="cam && closeCamera()">
        <div x-show="cam" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-[70] bg-black text-white">
            <video x-ref="video" class="absolute inset-0 w-full h-full object-cover" playsinline muted></video>
            <div class="absolute inset-0 bg-gradient-to-b from-black/70 via-transparent to-black/80 pointer-events-none"></div>

            {{-- Bingkai bidik + garis laser --}}
            <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
                {{-- Mode Barang memakai bingkai persegi: area ini yang dihitung sidik jarinya --}}
                <div class="relative w-[78vw] max-w-[360px] rounded-[28px] shadow-[0_0_0_9999px_rgba(0,0,0,0.45)] transition-all duration-300"
                     :class="mode === 'visual' ? 'aspect-square' : 'aspect-[1.6]'">
                    @foreach(['top-0 left-0 border-t-4 border-l-4 rounded-tl-[28px]', 'top-0 right-0 border-t-4 border-r-4 rounded-tr-[28px]', 'bottom-0 left-0 border-b-4 border-l-4 rounded-bl-[28px]', 'bottom-0 right-0 border-b-4 border-r-4 rounded-br-[28px]'] as $corner)
                        <span class="absolute w-10 h-10 border-zest {{ $corner }}"></span>
                    @endforeach
                    <span x-show="mode === 'barcode'" class="scan-laser absolute left-4 right-4 h-0.5 rounded-full bg-zest shadow-[0_0_18px_4px_rgba(205,240,101,0.6)]"></span>
                </div>
            </div>

            <div class="absolute top-0 inset-x-0 p-4 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="inline-flex p-1 rounded-full bg-white/15 backdrop-blur" role="tablist">
                        <button type="button" @click="setMode('barcode')" role="tab" :aria-selected="mode === 'barcode'"
                                class="h-9 px-4 rounded-full text-[13px] font-semibold transition" :class="mode === 'barcode' ? 'bg-zest text-forest-900' : 'text-white/80'">Barcode</button>
                        @if($canVisual)
                            <button type="button" @click="setMode('visual', {{ $hasVisuals ? 'true' : 'false' }}); $dispatch('visual-howto', { auto: true })" role="tab" :aria-selected="mode === 'visual'"
                                    class="h-9 px-4 rounded-full text-[13px] font-semibold transition" :class="mode === 'visual' ? 'bg-zest text-forest-900' : 'text-white/80'">Barang</button>
                        @else
                            <button type="button" @click="Alpine.store('toast').push('Kenali barang tanpa barcode ada di Paket Lengkap', 'warning')"
                                    class="h-9 px-4 rounded-full text-[13px] font-semibold text-white/50 inline-flex items-center gap-1.5">Barang <x-icon name="lock" class="w-3.5 h-3.5" /></button>
                        @endif
                    </div>
                    <div class="mt-2 text-[12px] text-white/70" x-text="mode === 'barcode'
                        ? 'Arahkan ke barcode. Scan lagi untuk menambah jumlah.'
                        : 'Taruh barang di tengah bingkai, lalu tekan Kenali.'"></div>
                    @if($canVisual)
                        <button type="button" x-show="mode === 'visual'" x-cloak @click="$dispatch('visual-howto')"
                                class="mt-1.5 text-[12px] font-semibold text-zest underline underline-offset-2">Cara pakai</button>
                    @endif
                </div>
                <button type="button" @click="closeCamera()" class="tap w-11 h-11 rounded-full bg-white/15 backdrop-blur flex items-center justify-center" aria-label="Tutup kamera">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12" stroke-linecap="round"/></svg>
                </button>
            </div>

            <div class="absolute bottom-0 inset-x-0 p-4 pb-safe space-y-3">
                <div x-show="camError" x-cloak class="rounded-2xl bg-rose-500/90 px-4 py-3 text-[13px] font-medium" x-text="camError"></div>

                {{-- Mode Barang: tebakan untuk dikonfirmasi kasir --}}
                <div x-show="mode === 'visual' && guesses.length" x-cloak class="rounded-2xl bg-white text-forest-900 p-2 shadow-2xl">
                    <div class="px-2 pt-1 pb-2 text-[12px] font-semibold text-forest-900/55">Ini barang apa? Pilih yang benar</div>
                    <template x-for="g in guesses" :key="g.product_id">
                        <button type="button" @click="pick(g)" class="tap w-full flex items-center gap-3 rounded-xl px-2.5 py-2.5 hover:bg-zest-soft text-left">
                            <span class="w-9 h-9 rounded-xl bg-forest-900 text-zest font-bold flex items-center justify-center shrink-0" x-text="g.name.charAt(0).toUpperCase()"></span>
                            <span class="flex-1 min-w-0">
                                <span class="block text-[14px] font-semibold truncate" x-text="g.name"></span>
                                <span class="block text-[12px] text-forest-900/50" x-text="'Rp ' + g.price.toLocaleString('id-ID')"></span>
                            </span>
                            <span class="text-[12px] font-bold px-2 py-0.5 rounded-full"
                                  :class="g.score >= 0.8 ? 'bg-emerald-100 text-emerald-800' : (g.score >= 0.68 ? 'bg-zest-soft text-forest-800' : 'bg-amber-100 text-amber-800')"
                                  x-text="Math.round(g.score * 100) + '%'"></span>
                        </button>
                    </template>
                    <button type="button" @click="guesses = []" class="w-full h-9 text-[12px] font-semibold text-forest-900/50">Bukan semuanya — coba lagi</button>
                </div>

                @unless($hasVisuals)
                    <div x-show="mode === 'visual'" x-cloak class="rounded-2xl bg-white text-forest-900 p-4 text-center shadow-2xl">
                        <div class="text-[15px] font-bold">Kamera belum kenal barang Anda</div>
                        <p class="mt-1 text-[13px] text-forest-900/60 leading-snug">{{ $canTeach
                            ? 'Ajari dulu di halaman Barang: ketuk ikon kamera di barang yang tidak punya barcode, lalu rekam beberapa detik.'
                            : 'Minta pemilik atau admin mengajari kamera di halaman Barang dulu.' }}</p>
                        @if($canTeach)
                            <a href="{{ route('products') }}" class="tap mt-3 h-11 px-5 rounded-full bg-forest-900 text-white text-[14px] font-semibold inline-flex items-center">Ajari di halaman Barang</a>
                        @endif
                    </div>
                @else
                    <div x-show="mode === 'visual' && ! guesses.length" class="flex justify-center">
                        <button type="button" @click="recognize()" :disabled="! visualReady || recognizing" aria-label="Kenali barang"
                                class="tap relative w-[76px] h-[76px] rounded-full bg-white/20 backdrop-blur ring-4 ring-white/70 flex items-center justify-center disabled:opacity-60">
                            <span class="w-[58px] h-[58px] rounded-full bg-zest text-forest-900 flex items-center justify-center text-[11px] font-extrabold">
                                <span x-show="visualReady && ! recognizing">Kenali</span>
                                <svg x-show="! visualReady || recognizing" class="w-6 h-6 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                            </span>
                        </button>
                    </div>
                @endunless
                <div x-show="mode === 'visual' && visualLoading" x-cloak class="text-center text-[12px] text-white/70">Memuat pengenal barang… (sekali saja, ±8 MB)</div>
                <div x-show="camLast" x-cloak class="rounded-2xl px-4 py-3 text-[14px] font-semibold flex items-center gap-2.5 backdrop-blur"
                     :class="camLast?.ok ? 'bg-zest text-forest-900' : 'bg-amber-400 text-forest-900'">
                    <span class="w-7 h-7 rounded-full bg-forest-900 text-zest flex items-center justify-center shrink-0">
                        <svg x-show="camLast?.ok" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6 9 17l-5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <svg x-show="! camLast?.ok" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 8v5M12 17h.01" stroke-linecap="round"/></svg>
                    </span>
                    <span class="flex-1 truncate" x-text="camLast?.text"></span>
                </div>
                <button type="button" @click="closeCamera()" class="tap w-full h-12 rounded-2xl bg-white text-forest-900 font-bold text-[15px]">
                    Selesai <span x-show="camCount" x-text="'· ' + camCount + ' scan'"></span> · lihat keranjang
                </button>
            </div>
        </div>
    </div>

    @if($canVisual)
        @include('partials.guide.visual-howto', ['canTeach' => $canTeach, 'fromPos' => true])
    @endif

    {{-- Internet putus: kasir darurat menggantikan layar ini (keranjang & antrian di HP) --}}
    @include('partials.offline.sell')
    @include('partials.offline.pending')

    {{-- ===== Barcode belum terdaftar: tambah barang cepat (owner/admin) ===== --}}
    <div x-data x-show="$wire.showQuickAdd" x-cloak x-transition.opacity.duration.200ms
         class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center bg-forest-950/50 backdrop-blur-sm sm:px-4"
         @keydown.escape.window="$wire.showQuickAdd = false">
        <form novalidate wire:submit="saveQuickAdd" @click.outside="$wire.showQuickAdd = false"
              class="w-full sm:max-w-md bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl ring-1 ring-forest-900/5 overflow-hidden">
            <div class="px-6 pt-5 pb-4 border-b border-forest-900/5 flex items-start gap-3">
                <span class="w-10 h-10 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 5h2v14H3zM7 5h1v14H7zM10 5h2v14h-2zM14 5h1v14h-1zM17 5h2v14h-2z"/></svg>
                </span>
                <div class="min-w-0">
                    <div class="text-[17px] font-bold">Barcode belum terdaftar</div>
                    <div class="text-[12px] text-forest-900/50">Tambahkan sekarang, langsung masuk keranjang. Detail lain bisa dilengkapi di menu Barang.</div>
                </div>
            </div>
            @php $qf = 'mt-1.5 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50'; @endphp
            <div class="px-6 py-5 space-y-4">
                <div class="rounded-xl bg-canvas px-3 py-2 font-mono text-[14px] flex items-center justify-between">
                    <span x-text="$wire.newBarcode"></span>
                    <span class="text-[10px] font-sans font-semibold text-forest-900/45">BARCODE</span>
                </div>
                @error('newBarcode') <div data-error="newBarcode" class="text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Nama barang<x-ui.req /></span>
                    <input type="text" wire:model="newName" maxlength="120" placeholder="Misal: Indomie Goreng" class="{{ $qf }}" x-init="$watch('$wire.showQuickAdd', v => v && $nextTick(() => $el.focus()))">
                    @error('newName') <span data-error="newName" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Harga jual<x-ui.req /></span>
                        <input type="number" min="1" inputmode="numeric" wire:model="newPrice" class="{{ $qf }}">
                        @error('newPrice') <span data-error="newPrice" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Harga beli <span class="text-forest-900/40 font-normal">(opsional)</span></span>
                        <input type="number" min="0" inputmode="numeric" wire:model="newPurchase" class="{{ $qf }}">
                    </label>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Stok awal<x-ui.req /></span>
                    <input type="number" min="1" inputmode="numeric" wire:model="newStock" class="{{ $qf }}">
                    @error('newStock') <span data-error="newStock" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
            </div>
            <div class="px-6 pb-5 flex gap-2">
                <button type="button" @click="$wire.showQuickAdd = false" class="tap flex-1 h-12 rounded-xl bg-canvas font-semibold">Batal</button>
                <button type="submit" class="tap flex-[2] h-12 rounded-xl bg-forest-900 text-white font-semibold" wire:loading.attr="disabled" wire:target="saveQuickAdd">
                    <span wire:loading.remove wire:target="saveQuickAdd">Simpan & masuk keranjang</span>
                    <span wire:loading wire:target="saveQuickAdd">Menyimpan…</span>
                </button>
            </div>
        </form>
    </div>

    <div x-data x-show="$wire.showSuccess" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-50 flex items-center justify-center bg-forest-950/50 backdrop-blur-[2px] px-4">
        <div x-show="$wire.showSuccess"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="scale-95 opacity-0"
             x-transition:enter-end="scale-100 opacity-100"
             class="w-full max-w-sm bg-white rounded-[28px] shadow-2xl p-6 text-center">
            <div class="relative mx-auto w-16 h-16">
                <span class="absolute inset-0 rounded-full bg-zest/40 animate-ping"></span>
                <span class="relative w-16 h-16 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" class="w-7 h-7"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
            </div>
            <div class="mt-4 text-[20px] font-bold">Transaksi Berhasil</div>
            @if($lastSale)
                <div class="text-[12px] text-forest-900/45 mt-1">{{ $lastSale['invoice'] }} · {{ $lastSale['items'] }} barang</div>
                <div class="mt-5 grid grid-cols-3 gap-2 text-left">
                    <div class="rounded-2xl bg-canvas p-3">
                        <div class="text-[10px] text-forest-900/45">Total</div>
                        <div class="text-[13px] font-bold">{{ $rp($lastSale['total']) }}</div>
                    </div>
                    <div class="rounded-2xl bg-canvas p-3">
                        <div class="text-[10px] text-forest-900/45">Bayar</div>
                        <div class="text-[13px] font-bold">{{ $rp($lastSale['paid']) }}</div>
                    </div>
                    @if(($lastSale['debt'] ?? 0) > 0)
                        <div class="rounded-2xl bg-amber-50 p-3">
                            <div class="text-[10px] text-amber-700">Hutang</div>
                            <div class="text-[13px] font-bold text-amber-700">{{ $rp($lastSale['debt']) }}</div>
                        </div>
                    @else
                        <div class="rounded-2xl bg-zest-soft p-3">
                            <div class="text-[10px] text-forest-800">Kembali</div>
                            <div class="text-[13px] font-bold">{{ $rp($lastSale['change']) }}</div>
                        </div>
                    @endif
                </div>
            @endif
            <div class="mt-6 flex gap-2">
                @if($lastSale && PlanLimits::can(TenantContext::current(), 'print_receipt'))
                    <a href="{{ route('sales.receipt', $lastSale['id']) }}" data-escpos="{{ $lastSale['escpos'] ?? '' }}" target="_blank"
                       class="tap flex-1 h-12 rounded-full border border-forest-900/15 hover:border-forest-900/30 font-semibold text-[14px] gap-1.5 transition">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-4 h-4"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Cetak
                    </a>
                @endif
                <button wire:click="$set('showSuccess', false)"
                        class="tap flex-1 h-12 rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition">
                    Transaksi Baru
                </button>
            </div>
        </div>
    </div>

    {{-- Panduan pertama kali membuka layar kasir --}}
    @include('partials.guide.sell-tour', ['tourId' => 'pos'])
</div>
