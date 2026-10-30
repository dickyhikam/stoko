<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Support\FloorPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Denah meja (area, kursi, posisi) & reservasi warung. */
class FloorPlanReservationTest extends TestCase
{
    use RefreshDatabase;

    private function warung(string $plan = 'trial'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', 'Warung Denah');
        $tenant->update(['business_type' => 'fnb'] + ($plan === 'gratis'
            ? ['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null] : []));
        $this->actingAs($user);

        return [$user, $tenant];
    }

    public function test_kursi_dibagi_sesuai_bentuk_meja(): void
    {
        $this->assertSame(['top' => 1, 'bottom' => 1, 'left' => 1, 'right' => 1], FloorPlan::chairs(new DiningTable(['seats' => 4, 'shape' => 'square'])));
        $this->assertSame(['top' => 2, 'right' => 1, 'bottom' => 2, 'left' => 1], FloorPlan::chairs(new DiningTable(['seats' => 6, 'shape' => 'rect'])));
        $this->assertSame(['top' => 2, 'right' => 0, 'bottom' => 2, 'left' => 0], FloorPlan::chairs(new DiningTable(['seats' => 4, 'shape' => 'rect'])));
    }

    public function test_editor_denah_menggeser_dan_mengubah_meja(): void
    {
        $this->warung();
        $t = DiningTable::create(['name' => 'Meja 1']);

        Livewire::test('fnb.tables-manage')
            ->call('place', $t->id, 2000, 300)                   // keluar kanvas → dijepit
            ->call('select', $t->id)
            ->set('tSeats', 6)->set('tShape', 'rect')
            ->call('saveTable')->assertHasNoErrors();
        $t->refresh();
        $this->assertSame(1000 - FloorPlan::size($t)[0], $t->pos_x);
        $this->assertSame(300, $t->pos_y);
        $this->assertSame(6, $t->seats);

        // Pindah area: posisi direset supaya disusun otomatis di area baru
        Livewire::test('fnb.tables-manage')->set('newArea', 'Teras')->call('addArea')
            ->call('select', $t->id)->set('tArea', 'Teras')->call('saveTable')->assertSet('area', 'Teras');
        $this->assertSame('Teras', $t->fresh()->area);
        $this->assertNull($t->fresh()->pos_x);
    }

    public function test_menggeser_satu_meja_tidak_memindahkan_meja_lain(): void
    {
        $this->warung();
        $m1 = DiningTable::create(['name' => 'Meja 1']);
        $m2 = DiningTable::create(['name' => 'Meja 2']);
        $before = FloorPlan::layout(DiningTable::ordered()->get())[$m2->id];

        Livewire::test('fnb.tables-manage')->call('place', $m1->id, 500, 400);

        $this->assertSame([$before['x'], $before['y']], [$m2->fresh()->pos_x, $m2->fresh()->pos_y]);
    }

    public function test_reservasi_tidak_boleh_bentrok_di_meja_yang_sama(): void
    {
        $this->warung();
        $m1 = DiningTable::create(['name' => 'Meja 1', 'seats' => 4]);
        $m2 = DiningTable::create(['name' => 'Meja 2', 'seats' => 4]);
        $tomorrow = now()->addDay()->toDateString();

        Livewire::test('fnb.reservations')
            ->call('create')
            ->set('guestName', 'Bu Rina')->set('phone', '0812')->set('partySize', 4)
            ->set('formDate', $tomorrow)->set('formTime', '19:00')->set('tableId', $m1->id)
            ->call('save')->assertHasNoErrors();

        Livewire::test('fnb.reservations')
            ->call('create')
            ->set('guestName', 'Pak Joko')->set('partySize', 2)
            ->set('formDate', $tomorrow)->set('formTime', '20:00')->set('tableId', $m1->id)
            ->call('save')->assertHasErrors('tableId');

        Livewire::test('fnb.reservations')
            ->call('create')
            ->set('guestName', 'Pak Joko')->set('partySize', 2)
            ->set('formDate', $tomorrow)->set('formTime', '20:00')->set('tableId', $m2->id)
            ->call('save')->assertHasNoErrors();

        $this->assertSame(2, Reservation::count());
        $this->assertStringContainsString('wa.me/62812', app(ReservationService::class)->whatsappUrl(Reservation::first(), \App\Support\TenantContext::current()));
    }

    public function test_status_meja_mengikuti_reservasi(): void
    {
        $this->warung();
        $m1 = DiningTable::create(['name' => 'Meja 1']);
        $svc = app(ReservationService::class);
        $r = $svc->save(['guest_name' => 'Bu Rina', 'party_size' => 3, 'reserved_at' => now()->addHour()->toDateTimeString(), 'dining_table_id' => $m1->id]);

        $state = FloorPlan::statuses(DiningTable::all())[$m1->id];
        $this->assertSame('reserved', $state['status']);
        $this->assertSame(3, $state['guests']);

        Livewire::test('fnb.tables')->call('selectTable', $m1->id)->assertSee('Tamu datang')->call('seat', $r->id);
        $this->assertSame('seated', $r->fresh()->status);
        $this->assertSame('occupied', FloorPlan::statuses(DiningTable::all())[$m1->id]['status']);

        $this->expectException(RuntimeException::class);   // yang sudah duduk tidak bisa "tidak datang"
        $svc->setStatus($r->fresh(), 'no_show');
    }

    public function test_reservasi_fitur_berbayar_denah_tetap_jalan(): void
    {
        $this->warung('gratis');
        DiningTable::create(['name' => 'Meja 1']);

        $this->get(route('fnb.reservations'))->assertRedirect(route('more.plan', ['fitur' => 'reservations']));
        $this->get(route('fnb.tables'))->assertOk()->assertSee('Meja 1')->assertDontSee('Reservasi hari ini');
        $this->get(route('fnb.tables.manage'))->assertOk()->assertSee('Atur Meja & Denah', false);
    }
}
