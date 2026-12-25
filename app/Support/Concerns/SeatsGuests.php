<?php

namespace App\Support\Concerns;

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Support\FloorPlan;
use App\Support\PlanLimits;
use App\Support\TenantContext;

/** "Tamu datang" di halaman Reservasi dan Meja & Tagihan. Tampilan: partials/fnb/seat-picker. */
trait SeatsGuests
{
    /** Reservasi yang sedang dipilihkan meja. */
    public ?int $seatId = null;

    /** Belum punya meja, atau mejanya masih dipakai → tawarkan pilihan meja. */
    public function seat(int $id, ?int $tableId = null): void
    {
        abort_unless(PlanLimits::can(TenantContext::current(), 'reservations'), 403);
        $r = Reservation::findOrFail($id);
        if ($r->status === 'booked' && ! $tableId && ! $r->dining_table_id) {
            $this->seatId = $r->id;
            return;
        }

        try {
            app(ReservationService::class)->seat($r, $tableId);
        } catch (\RuntimeException $e) {
            $this->seatId = $r->status === 'booked' ? $r->id : null;
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }

        $this->seatId = null;
        $this->seated();
        $this->dispatch('toast', message: 'Tamu dipersilakan duduk');
    }

    protected function seated(): void {}

    /** @return array{guest: Reservation, tables: \Illuminate\Support\Collection}|null */
    protected function seating(): ?array
    {
        $guest = $this->seatId ? Reservation::where('status', 'booked')->find($this->seatId) : null;
        if (! $guest) {
            return null;
        }
        $all = DiningTable::active()->ordered()->get();
        $states = FloorPlan::statuses($all);

        return [
            'guest'  => $guest,
            'tables' => $all->reject(fn ($t) => ($states[$t->id]['status'] ?? 'free') === 'occupied')
                // Yang kursinya cukup dan belum dipesan didahulukan
                ->sortBy(fn ($t) => [($states[$t->id]['status'] ?? 'free') !== 'free', $t->seats < $guest->party_size, $t->seats])
                ->map(fn ($t) => ['table' => $t, 'note' => match (true) {
                    ($states[$t->id]['status'] ?? 'free') !== 'free' => $states[$t->id]['detail'],
                    $t->seats < $guest->party_size => 'kursi kurang',
                    default => null,
                }])->values(),
        ];
    }
}
