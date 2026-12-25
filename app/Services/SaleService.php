<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemModifier;
use App\Models\SalesChannel;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\BusinessType;
use App\Support\PaymentMethods;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Satu jalur simpan transaksi untuk POS retail dan kasir F&B.
 */
class SaleService
{
    public const PAYMENT_METHODS = ['tunai', 'qris', 'transfer', 'kartu'];

    /** Batas total & uang dibayar satu transaksi (kolomnya menampung sampai ±4,29 miliar). */
    public const MAX_AMOUNT = 4_000_000_000;

    /** Nomor invoice bentrok dengan transaksi yang masuk bersamaan: diulang sebanyak ini sebelum menyerah. */
    private const INVOICE_TRIES = 10;

    /**
     * Simpan transaksi dari cart. Harga dan subtotal SELALU dihitung ulang
     * dari database — angka dari client (cart Livewire/Alpine) tidak dipercaya.
     *
     * @param  array<int, array{product_id:int, qty:int, note?:?string, group_no?:?int, modifiers?:array<int,int>}>  $items
     *         `modifiers` = [modifier_id => qty]
     * @param  array{customer_id?:?int, allow_debt?:bool, discount?:int, discount_note?:?string,
     *               payment_method?:string, order_type?:?string, customer_label?:?string,
     *               dining_table_id?:?int, pay_later?:bool, source?:string, kitchen?:bool, channel?:?string,
     *               redeem_points?:int, order_note?:?string, delivery_at?:?string}  $meta
     *         `pay_later` = simpan sebagai tagihan terbuka (dibayar lewat settle());
     *         `kitchen`   = masuk papan pesanan dapur
     *         `channel`   = pesanan ojol (gofood/grabfood/shopeefood): harga ojol, dibayar lewat aplikasi
     *         `redeem_points` = poin member yang ditukar jadi potongan (butuh customer_id)
     *         `order_note`  = catatan pesanan; `delivery_at` = jadwal kirim 'Y-m-d H:i' (keduanya opsional)
     *         `client_uuid` = ID transaksi dari HP kasir; kiriman ulang mengembalikan transaksi yang sama
     *         `offline`     = transaksi sudah terjadi saat HP offline: stok boleh minus, bayar dianggap pas
     *         `occurred_at` = waktu transaksi terjadi (offline); bawaan sekarang
     *
     * @throws RuntimeException  pesan ramah untuk ditampilkan ke kasir
     */
    public function checkout(array $items, int $paidAmount, array $meta = []): Sale
    {
        // Koneksi putus setelah transaksi tersimpan, lalu HP mengirim ulang: jangan dicatat dua kali
        $uuid = $meta['client_uuid'] ?? null;
        if ($uuid && ($existing = Sale::where('client_uuid', $uuid)->first())) {
            return $existing;
        }

        $items = array_values(array_filter($items, fn ($i) => (int) ($i['qty'] ?? 0) > 0));
        if ($items === []) {
            throw new RuntimeException('Keranjang masih kosong');
        }
        if ($paidAmount < 0) {
            throw new RuntimeException('Nominal bayar tidak valid');
        }
        if ($paidAmount > self::MAX_AMOUNT) {
            throw new RuntimeException('Uang dibayar terlalu besar. Periksa lagi angkanya.');
        }

        // Pesanan ojol: harga mengikuti pengaturan kanal, uangnya masuk lewat aplikasi ojol
        $channel = null;
        if (! empty($meta['channel'])) {
            $channel = SalesChannel::active()->where('code', $meta['channel'])->first();
            if (! $channel) {
                throw new RuntimeException('Kanal ojol tidak aktif');
            }
            $meta['payment_method'] = $channel->code;
            $meta['order_type'] = 'takeaway';
            $meta['pay_later'] = false;
            $meta['dining_table_id'] = null;
        }

        $paymentMethod = $meta['payment_method'] ?? 'tunai';
        if (! $channel) {
            $this->assertMethod($paymentMethod);
        }

        $orderType = $meta['order_type'] ?? null;
        if ($orderType !== null && ! array_key_exists($orderType, Sale::ORDER_TYPES)) {
            throw new RuntimeException('Jenis pesanan tidak dikenal');
        }

        $customerId = $meta['customer_id'] ?? null;
        $payLater   = (bool) ($meta['pay_later'] ?? false);
        $tableId    = (int) ($meta['dining_table_id'] ?? 0) ?: null;
        $label      = mb_substr(trim((string) ($meta['customer_label'] ?? '')), 0, 60) ?: null;

        $source = $meta['source'] ?? Sale::SOURCE_CASHIER;
        if (! in_array($source, [Sale::SOURCE_CASHIER, Sale::SOURCE_SELF_ORDER], true)) {
            throw new RuntimeException('Sumber pesanan tidak dikenal');
        }

        // customer_id datang dari state client (properti Livewire) — pastikan milik toko ini
        $unknownCustomer = $customerId && ! Customer::whereKey($customerId)->exists();
        if ($unknownCustomer && ($meta['offline'] ?? false) && ! ($meta['allow_debt'] ?? false)) {
            // Pelanggan dihapus selagi HP offline: penjualannya tetap dicatat, tanpa nama pelanggan
            $customerId = $meta['customer_id'] = null;
        } elseif ($unknownCustomer) {
            throw new RuntimeException('Pelanggan tidak ditemukan');
        }
        if ($tableId && ! DiningTable::active()->whereKey($tableId)->exists()) {
            throw new RuntimeException('Meja tidak ditemukan');
        }
        // Tagihan terbuka harus bisa dicari lagi oleh kasir: lewat meja atau nama
        if ($payLater && ! $tableId && ! $label) {
            throw new RuntimeException('Pilih meja atau isi nama untuk bayar nanti');
        }

        $meta['order_note'] = $this->cleanNote($meta['order_note'] ?? null);
        $meta['delivery_at'] = $channel ? null : $this->parseDelivery($meta['delivery_at'] ?? null, (bool) ($meta['offline'] ?? false));

        // Nomor invoice melanjutkan nomor terakhir hari itu; kalau dua pesanan masuk
        // bersamaan (kasir + pembeli dari meja), yang kalah bentrok cukup diulang.
        for ($attempt = 1; ; $attempt++) {
            try {
                $sale = $this->store($items, $paidAmount, [
                    'payment_method' => $paymentMethod, 'order_type' => $orderType, 'source' => $source,
                    'pay_later' => $payLater, 'dining_table_id' => $tableId, 'customer_label' => $label,
                    'channel' => $channel,
                ] + $meta);
                break;
            } catch (UniqueConstraintViolationException $e) {
                // Dua kiriman transaksi yang sama masuk bersamaan: yang kalah memakai yang sudah tersimpan
                if ($uuid && ($existing = Sale::where('client_uuid', $uuid)->first())) {
                    return $existing;
                }
                if ($attempt >= self::INVOICE_TRIES) {
                    throw $e;
                }
                usleep(random_int(2, 10) * 1000 * $attempt);   // beri jeda acak supaya tidak bentrok lagi dengan lawan yang sama
            }
        }

        if ($sale->customer_id && $sale->debt_amount > 0) {
            Customer::find($sale->customer_id)?->recalculateDebtBalance();
        }

        return $sale;
    }

    /**
     * Isi keranjang ini sama dengan transaksi yang sudah tersimpan? Dipakai saat ID kiriman sudah pernah tersimpan:
     * sama = kiriman ulang; beda = keranjangnya diubah setelah tersimpan, jadi pengguna harus diberi tahu.
     */
    public function sameItems(Sale $sale, array $items): bool
    {
        $line = function (int $product, int $qty, ?string $note, ?int $group, array $modifiers): string {
            ksort($modifiers);

            return json_encode([$product, $qty, $note, $group, $modifiers]);
        };
        $sent = collect($items)->filter(fn ($i) => (int) ($i['qty'] ?? 0) > 0)->map(fn ($i) => $line(
            (int) $i['product_id'], (int) $i['qty'], $this->lineNote($i['note'] ?? null), $this->groupNo($i['group_no'] ?? null),
            array_map(fn ($q) => min($q, 99), array_filter(array_map('intval', $i['modifiers'] ?? []), fn ($q) => $q > 0)),
        ));
        $saved = $sale->items()->with('modifiers')->get()->map(fn ($i) => $line(
            (int) $i->product_id, (int) $i->quantity, $i->note, $i->group_no === null ? null : (int) $i->group_no,
            $i->modifiers->mapWithKeys(fn ($m) => [(int) $m->modifier_id => (int) $m->quantity])->all(),
        ));

        return $sent->sort()->values()->all() === $saved->sort()->values()->all();
    }

    /**
     * INV-20261224-0001, dan seterusnya. Melanjutkan nomor terakhir, bukan jumlah transaksi hari itu: jumlahnya bisa berubah
     * kalau zona waktu usaha diganti, lalu nomornya bentrok terus dengan yang sudah ada.
     */
    private function nextInvoice(Carbon $at): string
    {
        $prefix = 'INV-'.$at->format('Ymd').'-';
        $last = Sale::where('invoice_number', 'like', $prefix.'%')->orderByRaw('LENGTH(invoice_number) DESC, invoice_number DESC')->value('invoice_number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function lineNote(mixed $note): ?string
    {
        return mb_substr(trim((string) ($note ?? '')), 0, 150) ?: null;
    }

    private function groupNo(mixed $no): ?int
    {
        return $no === null ? null : max(1, min(99, (int) $no));
    }

    /** @param  array  $meta  sudah divalidasi di checkout() */
    private function store(array $items, int $paidAmount, array $meta): Sale
    {
        return DB::transaction(function () use ($items, $paidAmount, $meta) {
            $customerId = $meta['customer_id'] ?? null;
            $allowDebt  = (bool) ($meta['allow_debt'] ?? false);
            $payLater   = $meta['pay_later'];
            /** @var SalesChannel|null $channel */
            $channel    = $meta['channel'];
            $offline    = (bool) ($meta['offline'] ?? false);
            $at         = $meta['occurred_at'] ?? now();

            // Kunci produk supaya stok tidak minus saat dua kasir menjual barang yang sama
            $products = Product::with('modifierGroups.modifiers')
                ->whereIn('id', array_column($items, 'product_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            // Harga pas per menu untuk kanal ini (menimpa hitungan persen)
            $channelPrices = $channel
                ? \App\Models\ProductChannelPrice::whereIn('product_id', $products->keys())->where('channel', $channel->code)->pluck('price', 'product_id')
                : collect();

            $lines = [];
            $subtotal = 0;
            $qtyPerProduct = [];
            foreach ($items as $item) {
                $p = $products->get((int) $item['product_id']);
                if (! $p || ! $p->is_active) {
                    throw new RuntimeException('Menu/barang tidak ditemukan atau sudah nonaktif');
                }
                $qty = (int) $item['qty'];
                $modifiers = $this->resolveModifiers($p, $item['modifiers'] ?? [], $channel);
                $basePrice = $channel ? ($channelPrices[$p->id] ?? $channel->markup((int) $p->selling_price)) : (int) $p->selling_price;
                $unitPrice = $basePrice + array_sum(array_map(fn ($m) => $m['price'] * $m['quantity'], $modifiers));

                $qtyPerProduct[$p->id] = ($qtyPerProduct[$p->id] ?? 0) + $qty;
                $lines[] = [
                    'product'   => $p,
                    'qty'       => $qty,
                    'unit'      => $unitPrice,
                    'modifiers' => $modifiers,
                    'note'      => $this->lineNote($item['note'] ?? null),
                    'group_no'  => $this->groupNo($item['group_no'] ?? null),
                ];
                $subtotal += $unitPrice * $qty;
            }

            // Cek stok per produk (bukan per baris): menu yang sama bisa muncul di beberapa baris.
            // Transaksi offline sudah terjadi, jadi stok boleh minus dan dicatat apa adanya.
            foreach ($qtyPerProduct as $productId => $qty) {
                $p = $products->get($productId);
                if ($p->track_stock && $p->stock < $qty && ! $offline) {
                    throw new RuntimeException('Stok '.$p->name.' tidak cukup');
                }
            }

            if ($subtotal > self::MAX_AMOUNT) {
                throw new RuntimeException('Total transaksi terlalu besar. Periksa lagi jumlah barangnya.');
            }

            $discount = $payLater ? 0 : (int) max(0, min((int) ($meta['discount'] ?? 0), $subtotal));
            $discountNote = $discount > 0 ? $this->lineNote($meta['discount_note'] ?? null) : null;

            // Tukar poin member → potongan (tidak untuk tagihan terbuka & pesanan ojol)
            $redeemed = 0;
            if ($customerId && (int) ($meta['redeem_points'] ?? 0) > 0 && ! $payLater && ! $channel) {
                $customer = Customer::whereKey($customerId)->lockForUpdate()->firstOrFail();
                [$redeemed, $pointsDiscount] = app(LoyaltyService::class)->quote($customer, (int) $meta['redeem_points'], $subtotal - $discount);
                if ($redeemed > 0) {
                    $discount += $pointsDiscount;
                    $discountNote = trim(($discountNote ? $discountNote.' · ' : '').'Tukar '.$redeemed.' poin');
                }
            }
            $total = $subtotal - $discount;

            $debt = 0;
            if ($payLater) {
                $paidAmount = 0;
            } elseif ($channel) {
                $paidAmount = $total;
            } elseif ($paidAmount < $total && $offline && ! ($allowDebt && $customerId)) {
                // Harga diubah selagi HP offline: uang sudah diterima dengan harga lama, catat lunas
                $paidAmount = $total;
            } elseif ($paidAmount < $total) {
                if (! $customerId || ! $allowDebt) {
                    throw new RuntimeException('Bayar belum cukup');
                }
                $debt = $total - $paidAmount;
            }

            $invoice = $this->nextInvoice($at);
            // Pesanan dari meja belum punya kasir, walau HP pembelinya sedang masuk ke akun Tosellba. Diisi saat dibayar (settle)
            $cashierId = $meta['source'] === Sale::SOURCE_SELF_ORDER ? null : Auth::id();

            $sale = new Sale([
                'invoice_number'  => $invoice,
                'client_uuid'     => $meta['client_uuid'] ?? null,
                'user_id'         => $cashierId,
                'customer_id'     => $customerId,
                'order_type'      => $meta['order_type'],
                'customer_label'  => $meta['customer_label'],
                'dining_table_id' => $meta['dining_table_id'],
                'source'          => $meta['source'],
                'channel'         => $channel?->code,
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discount,
                'discount_note'   => $discountNote,
                'total_amount'    => $total,
                'paid_amount'     => $paidAmount,
                'change_amount'   => ($debt > 0 || $payLater) ? 0 : $paidAmount - $total,
                // Tagihan terbuka: metode diisi saat dibayar (settle)
                'payment_method'  => $payLater ? 'belum' : ($debt > 0 ? 'hutang' : $meta['payment_method']),
                'debt_amount'     => $debt,
                'is_paid_off'     => ! $payLater && $debt === 0,
                'paid_at'         => $payLater ? null : $at,
                'paid_by'         => $payLater ? null : Auth::id(),
                'status'          => $payLater ? Sale::STATUS_OPEN : Sale::STATUS_COMPLETED,
                // Pesanan offline yang sudah lama ditangani dapur tanpa papan: jangan muncul lagi di antrean
                'fulfillment_status' => ($meta['kitchen'] ?? false) ? ($at->lt(now()->subMinutes(15)) ? 'served' : 'waiting') : null,
                'order_note'         => $meta['order_note'],
                'delivery_at'        => $meta['delivery_at'],
                'delivery_status'    => $meta['delivery_at'] ? 'preparing' : null,
                'delivery_status_at' => $meta['delivery_at'] ? $at : null,
            ]);
            // Offline: tanggal transaksi = saat terjadi di HP (laporan & shift), bukan saat terkirim
            $sale->created_at = $at;
            $sale->save();
            if ($offline && ! $payLater) {
                app(ShiftService::class)->placeOfflineSale($sale);
            }

            // Pesanan bungkus: biaya kemasan ikut masuk modal, supaya untungnya tidak kelihatan lebih besar dari sebenarnya.
            // Modal menunya sendiri masih kosong → tetap 0 (belum diketahui), jangan sampai harga kotaknya dikira modal menunya
            $packaging = $sale->order_type === 'takeaway' && BusinessType::allows('recipes');
            if ($packaging) {
                $products->load('recipeItems.ingredient');
            }

            foreach ($lines as $line) {
                $p = $line['product'];

                $saleItem = SaleItem::create([
                    'sale_id'        => $sale->id,
                    'product_id'     => $p->id,
                    'product_name'   => $p->name,
                    'purchase_price' => (int) $p->purchase_price + ($packaging && $p->purchase_price > 0 ? app(RecipeService::class)->takeawayCostOf($p) : 0),
                    // Harga satuan sudah termasuk modifier, supaya laporan untung tetap benar
                    'selling_price'  => $line['unit'],
                    'quantity'       => $line['qty'],
                    'subtotal'       => $line['unit'] * $line['qty'],
                    'note'           => $line['note'],
                    'group_no'       => $line['group_no'],
                ]);

                foreach ($line['modifiers'] as $m) {
                    SaleItemModifier::create(['sale_item_id' => $saleItem->id] + $m);
                }

                // Menu F&B (track_stock = false) dibuat saat dipesan — stoknya tidak disentuh
                if (! $p->track_stock) {
                    continue;
                }

                $p->decrement('stock', $line['qty']);

                StockMovement::create([
                    'product_id'   => $p->id,
                    'type'         => 'out',
                    'quantity'     => $line['qty'],
                    'note'         => 'Penjualan '.$sale->invoice_number,
                    'reference_id' => $sale->id,
                    'user_id'      => $cashierId,
                ]);
            }

            // Bahan warung terpakai sesuai resep (juga untuk tagihan terbuka: makanannya tetap dibuat)
            app(RecipeService::class)->consume($sale);
            app(LoyaltyService::class)->applySale($sale, $redeemed);

            return $sale;
        });
    }

    /**
     * Bayar satu atau beberapa tagihan terbuka sekaligus (mis. semua pesanan satu meja).
     * Kembalian dicatat di tagihan terakhir supaya jumlah per transaksi tetap = totalnya.
     *
     * Uang kurang hanya boleh kalau ada $debtCustomerId: sisanya jadi hutang pelanggan itu. Uangnya melunasi tagihan
     * dari yang paling lama, jadi yang berhutang hanya tagihan yang belum tertutup.
     *
     * @param  list<int>  $saleIds
     * @return Collection<int, Sale>
     */
    public function settle(array $saleIds, string $paymentMethod, int $paidAmount, User $by, ?int $debtCustomerId = null): Collection
    {
        $this->assertMethod($paymentMethod);
        $saleIds = array_values(array_unique(array_map('intval', $saleIds)));
        if ($saleIds === []) {
            throw new RuntimeException('Tidak ada tagihan yang dipilih');
        }

        if ($paidAmount < 0) {
            throw new RuntimeException('Nominal bayar tidak valid');
        }
        if ($debtCustomerId) {
            if (! PlanLimits::can(TenantContext::current(), 'customer_debt')) {
                throw new RuntimeException(PlanLimits::featureMessage(TenantContext::current(), 'customer_debt'));
            }
            // Uang muka hutang selalu tunai (dihitung ke laci shift)
            $paymentMethod = 'tunai';
        }

        return DB::transaction(function () use ($saleIds, $paymentMethod, $paidAmount, $by, $debtCustomerId) {
            $customer = $debtCustomerId ? Customer::whereKey($debtCustomerId)->lockForUpdate()->first() : null;
            if ($debtCustomerId && ! $customer) {
                throw new RuntimeException('Pelanggan tidak ditemukan');
            }
            $sales = Sale::whereIn('id', $saleIds)->open()->orderBy('id')->lockForUpdate()->get();
            if ($sales->count() !== count($saleIds)) {
                throw new RuntimeException('Sebagian tagihan sudah dibayar atau dibatalkan. Muat ulang halaman.');
            }

            $total = (int) $sales->sum('total_amount');
            if ($paidAmount < $total && ! $customer) {
                throw new RuntimeException('Bayar belum cukup');
            }

            $last = $sales->last();
            $left = $paidAmount;
            foreach ($sales as $sale) {
                $change = $sale->is($last) ? max(0, $paidAmount - $total) : 0;
                $applied = min($left, (int) $sale->total_amount);
                $left -= $applied;
                $debt = (int) $sale->total_amount - $applied;
                $sale->forceFill([
                    'status'         => Sale::STATUS_COMPLETED,
                    'payment_method' => $debt > 0 ? 'hutang' : $paymentMethod,
                    'paid_amount'    => $applied + $change,
                    'change_amount'  => $change,
                    'debt_amount'    => $debt,
                    'is_paid_off'    => $debt === 0,
                    'customer_id'    => $debt > 0 ? $customer->id : $sale->customer_id,
                    'paid_at'        => now(),
                    'paid_by'        => $by->id,
                    // Pesanan dari meja belum punya kasir: dicatat atas nama yang menerima uang
                    'user_id'        => $sale->user_id ?? $by->id,
                ])->save();
                app(LoyaltyService::class)->earn($sale);
            }
            $customer?->recalculateDebtBalance();

            return $sales;
        });
    }

    /**
     * Ubah catatan & jadwal kirim setelah transaksi tersimpan. Jadwal kosong = bukan pesanan kirim.
     *
     * @throws RuntimeException
     */
    public function updateOrderInfo(Sale $sale, ?string $note, ?string $deliveryAt): void
    {
        $this->assertNotVoid($sale);
        $at = $this->parseDelivery($deliveryAt);

        $sale->fill(['order_note' => $this->cleanNote($note), 'delivery_at' => $at]);
        if (! $at) {
            $sale->fill(['delivery_status' => null, 'delivery_status_at' => null]);
        } elseif (! $sale->delivery_status) {
            $sale->fill(['delivery_status' => 'preparing', 'delivery_status_at' => now()]);
        }
        $sale->save();
    }

    /** @throws RuntimeException */
    public function setDeliveryStatus(Sale $sale, string $status): void
    {
        $this->assertNotVoid($sale);
        if (! $sale->delivery_at || ! array_key_exists($status, Sale::DELIVERY)) {
            throw new RuntimeException('Status kirim tidak dikenal');
        }
        if ($sale->delivery_status !== $status) {
            $sale->update(['delivery_status' => $status, 'delivery_status_at' => now()]);
        }
    }

    private function assertNotVoid(Sale $sale): void
    {
        if ($sale->isVoid()) {
            throw new RuntimeException('Transaksi ini sudah dibatalkan');
        }
    }

    private function cleanNote(mixed $note): ?string
    {
        return is_string($note) ? (mb_substr(trim($note), 0, 300) ?: null) : null;
    }

    /** Transaksi offline sudah terjadi: jadwal yang rusak diabaikan, jangan sampai transaksinya ditolak. */
    private function parseDelivery(mixed $value, bool $lenient = false): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value) && preg_match('/^20\d{2}-/', $value) && Carbon::canBeCreatedFromFormat($value, 'Y-m-d H:i')) {
            $at = Carbon::createFromFormat('Y-m-d H:i', $value)->startOfMinute();
            // 31 Februari diam-diam jadi 3 Maret: tolak, jangan digeser
            if ($at->format('Y-m-d H:i') === $value) {
                return $at;
            }
        }
        if ($lenient) {
            return null;
        }
        throw new RuntimeException('Tanggal atau jam kirim tidak valid');
    }

    /**
     * Batalkan transaksi yang salah input. Transaksi tetap ada (untuk jejak),
     * tapi tidak dihitung di laporan. Stok barang yang dihitung stoknya dikembalikan.
     *
     * @param  int|string|null  $drawer  laci yang mengembalikan uang tunainya: ID shift, null/'' = bukan dari laci,
     *                                   'auto' = laci yang disarankan. Diabaikan selama shift transaksinya masih buka.
     */
    public function void(Sale $sale, string $reason, User $by, int|string|null $drawer = 'auto'): Sale
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new RuntimeException('Alasan pembatalan wajib diisi');
        }

        DB::transaction(function () use ($sale, $reason, $by, $drawer) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->isVoid()) {
                throw new RuntimeException('Transaksi ini sudah dibatalkan');
            }
            $refund = $this->refundFrom($sale, $by, $drawer);

            $sale->forceFill([
                'status'      => Sale::STATUS_VOID,
                'void_reason' => mb_substr($reason, 0, 200),
                'voided_by'   => $by->id,
                'voided_at'   => now(),
            ] + $refund)->save();

            foreach ($sale->items()->with('product')->get() as $item) {
                $p = $item->product;
                if (! $p || ! $p->track_stock) {
                    continue;
                }
                $p->increment('stock', $item->quantity);
                StockMovement::create([
                    'product_id'   => $p->id,
                    'type'         => 'in',
                    'quantity'     => $item->quantity,
                    'note'         => 'Void '.$sale->invoice_number,
                    'reference_id' => $sale->id,
                ]);
            }

            app(RecipeService::class)->restore($sale);
            app(LoyaltyService::class)->reverse($sale);
        });

        $sale->refresh();
        if ($sale->customer_id) {
            Customer::find($sale->customer_id)?->recalculateDebtBalance();
        }

        return $sale;
    }

    /**
     * Uang tunai yang dikembalikan & laci asalnya. Kosong kalau tidak ada tunai, atau toko tidak memakai shift.
     *
     * @return array{refund_cash?:int, refund_shift_id?:?int}
     */
    private function refundFrom(Sale $sale, User $by, int|string|null $drawer): array
    {
        $shifts = app(ShiftService::class);
        ['cash' => $cash, 'source' => $source] = $shifts->refundFor($sale);
        if ($cash <= 0) {
            return [];
        }

        if ($source?->isOpen()) {
            $from = $source;   // salah input / batal di shift yang sama: keluar dari laci yang menerimanya
        } elseif ($drawer === 'auto') {
            $from = $source ? $shifts->suggestedDrawer($by) : null;
        } else {
            $from = $drawer ? CashierShift::open()->lockForUpdate()->find((int) $drawer) : null;
            if ($drawer && ! $from) {
                throw new RuntimeException('Shift yang dipilih sudah ditutup. Pilih laci lain.');
            }
        }

        return $source || $from ? ['refund_cash' => $cash, 'refund_shift_id' => $from?->id] : [];
    }

    /**
     * Validasi pilihan modifier terhadap grup yang ditempel ke produk,
     * lalu kembalikan snapshot [modifier_id, name, price, quantity].
     *
     * @param  array<int|string, int>  $chosen  [modifier_id => qty]
     * @return list<array{modifier_id:int, name:string, price:int, quantity:int}>
     */
    private function resolveModifiers(Product $p, array $chosen, ?SalesChannel $channel = null): array
    {
        $chosen = array_filter(
            array_map('intval', $chosen),
            fn ($qty) => $qty > 0
        );

        $result = [];
        $countPerGroup = [];
        $byId = $p->modifierGroups->flatMap(fn ($g) => $g->modifiers->where('is_active', true))->keyBy('id');

        foreach ($chosen as $modifierId => $qty) {
            $m = $byId->get((int) $modifierId);
            if (! $m) {
                throw new RuntimeException('Pilihan untuk '.$p->name.' tidak valid');
            }
            $countPerGroup[$m->modifier_group_id] = ($countPerGroup[$m->modifier_group_id] ?? 0) + 1;
            $result[] = [
                'modifier_id' => $m->id,
                'name'        => $m->name,
                // Pesanan ojol: harga pilihan ikut naik sesuai persen kanal
                'price'       => $channel ? $channel->markup((int) $m->price) : (int) $m->price,
                'quantity'    => min($qty, 99),
            ];
        }

        foreach ($p->modifierGroups as $g) {
            $count = $countPerGroup[$g->id] ?? 0;
            if ($count < $g->minRequired($g->modifiers->where('is_active', true)->count())) {
                throw new RuntimeException($g->name.' untuk '.$p->name.' belum dipilih');
            }
            if ($g->max_select !== null && $count > $g->max_select) {
                throw new RuntimeException($g->name.' untuk '.$p->name.' maksimal '.$g->max_select.' pilihan');
            }
        }

        return $result;
    }

    /** Metode bayar harus dikenal dan dinyalakan toko (Lainnya → Metode pembayaran). */
    private function assertMethod(string $method): void
    {
        if (! in_array($method, self::PAYMENT_METHODS, true)) {
            throw new RuntimeException('Metode bayar tidak dikenal');
        }
        if (! PaymentMethods::isEnabled(TenantContext::current(), $method)) {
            throw new RuntimeException('Metode bayar '.PaymentMethods::LABELS[$method].' belum diaktifkan di toko ini');
        }
    }
}
