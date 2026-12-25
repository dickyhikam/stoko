<?php

namespace App\Services;

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/** Reservasi meja warung: jadwal tidak boleh bentrok di meja yang sama. */
class ReservationService
{
    private const TABLE_GONE = 'Meja ini sudah tidak dipakai. Pilih meja lain.';

    /**
     * Buat atau ubah reservasi.
     *
     * @param  array{guest_name:string, phone?:?string, party_size:int, reserved_at:string, dining_table_id?:?int, note?:?string}  $data
     */
    public function save(array $data, ?Reservation $reservation = null): Reservation
    {
        $at = Carbon::parse($data['reserved_at']);
        $tableId = (int) ($data['dining_table_id'] ?? 0) ?: null;

        if ($tableId) {
            // Meja dari form: pastikan milik toko ini (global scope tenant)
            if (! DiningTable::active()->whereKey($tableId)->exists()) {
                throw new RuntimeException(self::TABLE_GONE);
            }
            $this->assertFree($tableId, $at, $reservation?->id);
        }

        $attrs = [
            'guest_name'      => trim($data['guest_name']),
            'phone'           => trim((string) ($data['phone'] ?? '')) ?: null,
            'party_size'      => max(1, (int) $data['party_size']),
            'reserved_at'     => $at,
            'dining_table_id' => $tableId,
            'note'            => trim((string) ($data['note'] ?? '')) ?: null,
        ];

        if ($reservation) {
            $reservation->update($attrs);

            return $reservation;
        }

        return Reservation::create($attrs + ['status' => 'booked', 'user_id' => Auth::id()]);
    }

    /** Tamu datang: duduk di meja (boleh pilih/ganti meja saat itu). */
    public function seat(Reservation $r, ?int $tableId = null): void
    {
        if ($r->status !== 'booked') {
            throw new RuntimeException('Reservasi ini sudah '.mb_strtolower(Reservation::STATUSES[$r->status]));
        }
        $tableId ??= $r->dining_table_id;
        if (! $tableId) {
            throw new RuntimeException('Pilih meja untuk tamu ini');
        }
        if (! DiningTable::active()->whereKey($tableId)->exists()) {
            throw new RuntimeException(self::TABLE_GONE);
        }
        // Meja sedang dipakai tamu lain yang sudah duduk
        if (Reservation::where('status', 'seated')->where('dining_table_id', $tableId)->where('seated_at', '>=', now()->subHours(3))->exists()) {
            throw new RuntimeException('Meja ini sedang dipakai tamu lain');
        }

        $r->forceFill(['status' => 'seated', 'seated_at' => now(), 'dining_table_id' => $tableId])->save();
    }

    public function setStatus(Reservation $r, string $status): void
    {
        $allowed = ['booked' => ['cancelled', 'no_show'], 'seated' => ['done']][$r->status] ?? [];
        if (! in_array($status, $allowed, true)) {
            throw new RuntimeException('Status reservasi tidak bisa diubah');
        }
        $r->forceFill(['status' => $status])->save();
    }

    /**
     * Salah ketuk "Batalkan" / "Tidak datang": kembali jadi "Akan datang".
     *
     * @return bool  false = mejanya sudah dipesan tamu lain atau tidak dipakai lagi, jadi mejanya dilepas dan perlu dipilih lagi
     */
    public function restore(Reservation $r): bool
    {
        if (! $r->canRestore()) {
            throw new RuntimeException('Reservasi ini tidak bisa dikembalikan');
        }
        $kept = ! $r->dining_table_id
            || (DiningTable::active()->whereKey($r->dining_table_id)->exists() && ! $this->clash($r->dining_table_id, $r->reserved_at, $r->id));
        $r->forceFill(['status' => 'booked'] + ($kept ? [] : ['dining_table_id' => null]))->save();

        return $kept;
    }

    /** Pesan konfirmasi untuk tamu lewat WhatsApp. */
    public function whatsappUrl(Reservation $r, Tenant $tenant): ?string
    {
        $phone = preg_replace('/\D/', '', (string) $r->phone);
        if ($phone === '') {
            return null;
        }
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }
        $text = "Halo {$r->guest_name}, reservasi Anda di *{$tenant->name}* sudah kami catat:\n"
            .'- '.$r->reserved_at->translatedFormat('l, j F Y').' jam '.$r->reserved_at->format('H:i')."\n"
            ."- {$r->party_size} orang".($r->table ? "\n- {$r->table->name} ({$r->table->area})" : '')
            ."\nSampai jumpa!";

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    private function assertFree(int $tableId, Carbon $at, ?int $ignoreId): void
    {
        if ($clash = $this->clash($tableId, $at, $ignoreId)) {
            throw new RuntimeException('Meja ini sudah dipesan jam '.$clash->reserved_at->format('H:i').' atas nama '.$clash->guest_name);
        }
    }

    /** Reservasi lain di meja dan jam yang sama. */
    private function clash(int $tableId, Carbon $at, ?int $ignoreId): ?Reservation
    {
        return Reservation::active()
            ->where('dining_table_id', $tableId)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->whereBetween('reserved_at', [
                $at->copy()->subMinutes(Reservation::DURATION_MINUTES - 1),
                $at->copy()->addMinutes(Reservation::DURATION_MINUTES - 1),
            ])
            ->first();
    }
}
