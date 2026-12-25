<?php

namespace App\Support;

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Sale;
use Illuminate\Support\Collection;

/**
 * Denah meja warung: ukuran meja & posisi kursi menurut bentuk dan jumlah kursi,
 * susunan otomatis untuk meja yang belum digeser, dan status meja saat ini.
 * Satuan kanvas: DiningTable::CANVAS_W × CANVAS_H (tampilan menskalakan).
 */
class FloorPlan
{
    /** Ukuran meja dalam satuan kanvas. @return array{0:int, 1:int} */
    public static function size(DiningTable $t): array
    {
        return match ($t->shape) {
            'rect'  => [max(170, 60 + (int) ceil(max($t->seats - 2, 2) / 2) * 60), 100],
            'round' => $t->seats > 4 ? [140, 140] : [110, 110],
            default => $t->seats > 4 ? [130, 130] : [110, 110],
        };
    }

    /** Jumlah kursi per sisi. @return array{top:int, right:int, bottom:int, left:int} */
    public static function chairs(DiningTable $t): array
    {
        $n = max(0, $t->seats);
        if ($t->shape === 'rect') {
            $ends = $n >= 6 ? 1 : 0;
            $rest = $n - 2 * $ends;

            return ['top' => (int) ceil($rest / 2), 'right' => $ends, 'bottom' => (int) floor($rest / 2), 'left' => $ends];
        }

        // Persegi: dibagi rata atas → bawah → kiri → kanan
        $sides = ['top' => 0, 'bottom' => 0, 'left' => 0, 'right' => 0];
        for ($i = 0; $i < $n; $i++) {
            $sides[array_keys($sides)[$i % 4]]++;
        }

        return $sides;
    }

    /**
     * Posisi semua meja di satu area; meja tanpa posisi disusun berbaris otomatis di ruang kosong.
     *
     * @return array<int, array{x:int, y:int, w:int, h:int}>  [table_id => …]
     */
    public static function layout(Collection $tables): array
    {
        $height = self::height($tables);
        $auto = self::rows($tables->filter(fn ($t) => $t->pos_x === null || $t->pos_y === null));
        $out = [];
        foreach ($tables as $t) {
            [$w, $h] = self::size($t);
            $out[$t->id] = $auto[$t->id]
                ?? ['x' => min($t->pos_x, DiningTable::CANVAS_W - $w), 'y' => min($t->pos_y, $height - $h), 'w' => $w, 'h' => $h];
        }

        return $out;
    }

    /**
     * Tinggi kanvas area ini: bawaan CANVAS_H, bertambah kalau mejanya lebih banyak daripada yang muat,
     * supaya susunan otomatis tidak pernah menumpuk meja. Dihitung dari daftar mejanya saja, bukan dari posisinya,
     * jadi tidak berubah saat meja digeser.
     */
    public static function height(Collection $tables): int
    {
        $bottom = collect(self::rows($tables))->max(fn ($box) => $box['y'] + $box['h']) ?? 0;

        return max(DiningTable::CANVAS_H, $bottom + 60);
    }

    /** Susun berbaris dari kiri atas. @return array<int, array{x:int, y:int, w:int, h:int}> */
    private static function rows(Collection $tables): array
    {
        $out = [];
        $x = 60;
        $y = 60;
        $rowH = 0;
        foreach ($tables as $t) {
            [$w, $h] = self::size($t);
            if ($x + $w > DiningTable::CANVAS_W - 40 && $x > 60) {
                $x = 60;
                $y += $rowH + 90;
                $rowH = 0;
            }
            $out[$t->id] = ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
            $x += $w + 110;
            $rowH = max($rowH, $h);
        }

        return $out;
    }

    /** Meja yang pesanannya masih diproses dapur (dan belum terlalu lama, lihat Sale::TABLE_HOURS). */
    public static function busyTableIds(): Collection
    {
        return Sale::inKitchen()->where('created_at', '>=', now()->subHours(Sale::TABLE_HOURS))
            ->whereNotNull('dining_table_id')->pluck('dining_table_id')->unique()->values();
    }

    /**
     * Status setiap meja: occupied (ada tamu/tagihan), reserved (reservasi dalam 3 jam ke depan), free.
     *
     * @return array<int, array{status:string, detail:string, guests:?int, unpaid:int, busy:bool, reservation:?Reservation}>
     */
    public static function statuses(Collection $tables): array
    {
        $ids = $tables->pluck('id');
        $open = Sale::open()->whereIn('dining_table_id', $ids)->get(['id', 'dining_table_id', 'total_amount'])->groupBy('dining_table_id');
        $busy = self::busyTableIds();
        $withReservations = BusinessType::allows('tables') && PlanLimits::can(TenantContext::current(), 'reservations');
        // Tamu yang sudah duduk dianggap pulang setelah 3 jam kalau lupa ditandai selesai
        $seated = $withReservations
            ? Reservation::where('status', 'seated')->where('seated_at', '>=', now()->subHours(3))->whereIn('dining_table_id', $ids)->get()->keyBy('dining_table_id')
            : collect();
        $upcoming = $withReservations
            ? Reservation::where('status', 'booked')->whereBetween('reserved_at', [now()->subMinutes(30), now()->addHours(3)])
                ->whereIn('dining_table_id', $ids)->orderBy('reserved_at')->get()->groupBy('dining_table_id')->map->first()
            : collect();

        $out = [];
        foreach ($tables as $t) {
            $unpaid = (int) ($open[$t->id] ?? collect())->sum('total_amount');
            $res = $seated[$t->id] ?? null;
            $next = $upcoming[$t->id] ?? null;

            [$status, $detail] = match (true) {
                $unpaid > 0               => ['occupied', 'Belum bayar Rp '.number_format($unpaid, 0, ',', '.')],
                $res !== null             => ['occupied', $res->guest_name.' · '.$res->party_size.' orang'],
                $busy->contains($t->id)   => ['occupied', 'Pesanan diproses'],
                $next !== null            => ['reserved', $next->reserved_at->format('H:i').' · '.$next->guest_name],
                default                   => ['free', 'Kosong'],
            };

            $out[$t->id] = [
                'status' => $status, 'detail' => $detail, 'unpaid' => $unpaid,
                // Terisi hanya karena pesanannya belum ditandai selesai: bisa dikosongkan dari detail meja
                'busy' => $unpaid === 0 && $res === null && $busy->contains($t->id),
                'guests' => $res?->party_size ?? ($status === 'reserved' ? $next->party_size : null),
                'reservation' => $res ?? $next,
            ];
        }

        return $out;
    }
}
