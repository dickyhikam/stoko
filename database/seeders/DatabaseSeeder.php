<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Super-admin (tim Stoko)
        User::firstOrCreate(
            ['email' => 'admin@stoko.test'],
            ['name' => 'Admin Stoko', 'password' => 'password', 'is_super_admin' => true],
        );

        // Owner toko demo
        $owner = User::firstOrCreate(
            ['email' => 'owner@toko.test'],
            ['name' => 'Pak Madun', 'password' => 'password', 'phone' => '0812-0000-0001'],
        );

        // Toko demo
        $tenant = Tenant::firstOrCreate(
            ['slug' => 'toko-berkah-demo'],
            [
                'name' => 'Toko Berkah',
                'owner_user_id' => $owner->id,
                'phone' => '0812-0000-0001',
                'address' => 'Jl. Mawar No. 12',
                'subscription_plan' => 'trial',
                'subscription_status' => 'trial',
                'trial_ends_at' => now()->addDays(config('plans.trial_days', 14)),
            ],
        );

        TenantUser::firstOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $owner->id],
            ['role' => 'owner'],
        );

        $owner->forceFill(['current_tenant_id' => $tenant->id])->save();

        // Kasir demo
        $kasir = User::firstOrCreate(
            ['email' => 'kasir@toko.test'],
            ['name' => 'Mbak Ana', 'password' => 'password'],
        );
        TenantUser::firstOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $kasir->id],
            ['role' => 'kasir'],
        );

        // Set tenant context untuk auto-fill
        TenantContext::set($tenant, 'owner');

        $catMakanan = Category::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'Makanan']);
        $catMinuman = Category::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'Minuman']);
        $catRumah   = Category::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'Kebutuhan Rumah']);

        $sample = [
            ['Indomie Goreng', $catMakanan, 2500, 3500, 60, 12, true, now()->addMonths(8)],
            ['Sarimi Ayam Bawang', $catMakanan, 2200, 3000, 40, 10, true, now()->addMonths(6)],
            ['Beng Beng Single', $catMakanan, 1500, 2000, 25, 10, true, now()->addDays(15)],
            ['Roti Sari Roti Coklat', $catMakanan, 7000, 9000, 4, 5, true, now()->addDays(5)],
            ['Teh Pucuk 350ml', $catMinuman, 3500, 5000, 24, 12, false, null],
            ['Aqua 600ml', $catMinuman, 2500, 4000, 50, 20, false, null],
            ['Kopi Kapal Api Sachet', $catMinuman, 1500, 2000, 0, 10, false, null],
            ['Sabun Lifebuoy', $catRumah, 3000, 4500, 18, 8, false, null],
            ['Sampo Clear 70ml', $catRumah, 12000, 16000, 9, 6, false, null],
            ['Pasta Gigi Pepsodent', $catRumah, 8000, 11000, 3, 5, false, null],
        ];

        foreach ($sample as [$name, $cat, $beli, $jual, $stok, $min, $exp, $expDate]) {
            Product::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => $name],
                [
                    'category_id' => $cat->id,
                    'sku' => Str::upper(Str::random(6)),
                    'unit' => 'pcs',
                    'purchase_price' => $beli,
                    'selling_price' => $jual,
                    'stock' => $stok,
                    'min_stock' => $min,
                    'has_expiry' => $exp,
                    'expiry_date' => $expDate?->toDateString(),
                ]
            );
        }

        // Sample transaksi hari ini (3 transaksi) supaya dashboard ada isinya
        $indomie = \App\Models\Product::where('name', 'Indomie Goreng')->first();
        $aqua    = \App\Models\Product::where('name', 'Aqua 600ml')->first();
        $teh     = \App\Models\Product::where('name', 'Teh Pucuk 350ml')->first();

        if ($indomie && $aqua && $teh) {
            $service = app(\App\Services\PaymentService::class);
            $transaksi = [
                [['p' => $indomie, 'qty' => 3], ['p' => $aqua, 'qty' => 2]],
                [['p' => $teh, 'qty' => 4]],
                [['p' => $indomie, 'qty' => 1], ['p' => $teh, 'qty' => 1], ['p' => $aqua, 'qty' => 1]],
            ];
            foreach ($transaksi as $i => $items) {
                $total = collect($items)->sum(fn($x) => $x['p']->selling_price * $x['qty']);
                $sale = \App\Models\Sale::create([
                    'invoice_number' => 'INV-' . now()->format('Ymd') . '-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'user_id' => $kasir->id,
                    'total_amount' => $total,
                    'paid_amount' => $total,
                    'change_amount' => 0,
                    'payment_method' => 'tunai',
                ]);
                foreach ($items as $it) {
                    \App\Models\SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $it['p']->id,
                        'product_name' => $it['p']->name,
                        'purchase_price' => $it['p']->purchase_price,
                        'selling_price' => $it['p']->selling_price,
                        'quantity' => $it['qty'],
                        'subtotal' => $it['p']->selling_price * $it['qty'],
                    ]);
                    $it['p']->decrement('stock', $it['qty']);
                }
            }
        }

        TenantContext::clear();

        // Toko demo lain — biar dashboard admin terlihat ramai
        $extraTenants = [
            ['Toko Sumber Rejeki', 'sumber-rejeki',     'basic',   'active',  null,                          now()->addDays(20)],
            ['Toko Berkah Jaya',   'berkah-jaya-2',     'pro',     'active',  null,                          now()->addDays(15)],
            ['Toko Sederhana',     'toko-sederhana',    'trial',   'trial',   now()->addDays(2),             null],
            ['Toko Lama',          'toko-lama',         'basic',   'expired', null,                          now()->subDays(3)],
            ['Toko Mas Joko',      'toko-mas-joko',     'premium', 'active',  null,                          now()->addDays(25)],
        ];

        foreach ($extraTenants as [$name, $slug, $plan, $status, $trialEnd, $subEnd]) {
            $u = User::firstOrCreate(
                ['email' => Str::slug($name) . '@toko.test'],
                ['name' => 'Owner ' . $name, 'password' => 'password'],
            );

            $t = Tenant::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'owner_user_id' => $u->id,
                    'subscription_plan' => $plan,
                    'subscription_status' => $status,
                    'trial_ends_at' => $trialEnd,
                    'subscription_ends_at' => $subEnd,
                ],
            );

            \App\Models\TenantUser::firstOrCreate(
                ['tenant_id' => $t->id, 'user_id' => $u->id],
                ['role' => 'owner'],
            );

            // Sample payment lunas untuk paket berbayar
            if ($plan !== 'trial' && $status === 'active') {
                $price = \App\Support\PlanLimits::plan($plan)['price'] ?? 0;
                \App\Models\Payment::firstOrCreate(
                    ['tenant_id' => $t->id, 'order_id' => 'ORD-SEED-' . $t->id],
                    [
                        'plan' => $plan,
                        'amount' => $price,
                        'status' => 'paid',
                        'gateway' => 'demo',
                        'paid_at' => $subEnd?->copy()->subDays(30) ?? now()->subDays(2),
                    ],
                );
            }
        }
    }
}
