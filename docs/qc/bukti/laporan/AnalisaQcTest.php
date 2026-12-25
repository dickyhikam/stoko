<?php

use App\Models\BusinessCost;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\BusinessAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** QC Analisa usaha. Test LULUS kalau perilaku yang dicatat di laporan masih ada. */
class AnalisaQcTest extends TestCase
{
    use RefreshDatabase;

    private function sell(Product $p, string $at, int $qty = 10): void
    {
        $total = $p->selling_price * $qty;
        $s = Sale::create(['invoice_number' => 'INV-'.uniqid(), 'subtotal_amount' => $total, 'total_amount' => $total, 'paid_amount' => $total, 'change_amount' => 0, 'payment_method' => 'tunai']);
        $s->forceFill(['created_at' => $at])->save();
        SaleItem::create(['sale_id' => $s->id, 'product_id' => $p->id, 'product_name' => $p->name, 'purchase_price' => $p->purchase_price, 'selling_price' => $p->selling_price, 'quantity' => $qty, 'subtotal' => $total]);
    }

    /** #18 Usaha yang selalu jualan sebelum jam 05.00 (mis. 02.00-04.30): hanya hari pertama dihitung "hari buka". */
    public function test_18_jualan_subuh_selalu_masih_awal(): void
    {
        $this->travelTo(Carbon::parse('2026-06-21 12:00'));
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['business_type' => 'fnb', 'trial_ends_at' => now()->addDays(20)])->save();
        $p = Product::create(['name' => 'Nasi Uduk', 'selling_price' => 10000, 'purchase_price' => 6000, 'stock' => 0, 'unit' => 'porsi', 'track_stock' => false]);
        BusinessCost::create(['month' => '2026-06', 'items' => [['kind' => 'rent', 'name' => 'Sewa tempat', 'amount' => 300000, 'period' => 'month']]]);
        for ($d = 1; $d <= 20; $d++) {
            $this->sell($p, sprintf('2026-06-%02d 03:30:00', $d));
        }
        $a = BusinessAnalysis::month('2026-06');
        $this->assertSame(1, $a['openDays']);      // seharusnya 20
        $this->assertSame('early', $a['verdict']); // seharusnya sudah bisa disimpulkan
        Livewire::actingAs($owner)->test('reports.analysis')->assertSee('Masih awal');

        // pembanding: jam 05.30 → 20 hari buka, ada kesimpulan
        Sale::query()->get()->each(fn ($s) => $s->forceFill(['created_at' => $s->created_at->setTime(5, 30)])->save());
        $b = BusinessAnalysis::month('2026-06');
        $this->assertSame(20, $b['openDays']);
        $this->assertSame('up', $b['verdict']);
    }
}
