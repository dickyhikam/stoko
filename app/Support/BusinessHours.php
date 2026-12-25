<?php

namespace App\Support;

use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Jam & hari ramai untuk Analisa usaha, rata-rata per hari buka. */
final class BusinessHours
{
    /** Di bawah ini jam ramainya masih kebetulan. */
    private const MIN_SALES = 100;

    /** Hari dalam seminggu baru dibandingkan kalau tiap harinya sudah lewat 3 kali. */
    private const MIN_WEEKS = 3;

    /**
     * @return array{hours:Collection<int, float>, peaks:list<array{0:int, 1:int}>, share:float, quiet:?array{0:int, 1:int},
     *               days:Collection<int, ?int>, best:?int, worst:?int}|null  null = datanya belum cukup
     */
    public static function between(Carbon $from, Carbon $to): ?array
    {
        // Hari ini belum selesai: kalau ikut, pagi hari terlihat lebih ramai dan hari ini terlihat sepi
        $to = $to->isToday() ? $to->copy()->subDay() : $to;
        // Jam pesan, bukan jam bayar: yang dicari kapan pembelinya datang
        $rows = Sale::completed()->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->selectRaw('SUBSTR(created_at, 1, 10) as d, SUBSTR(created_at, 12, 2) as h, COUNT(*) as trx, SUM(total_amount) as total')
            ->groupBy('d', 'h')->toBase()->get();
        // Warung malam: pembeli lewat tengah malam dihitung ke hari kemarin, supaya hari libur tidak terlihat buka
        $latest = $rows->groupBy('d')->map(fn ($g) => (int) $g->max('h'));
        $rows->each(function ($r) use ($latest) {
            $before = Carbon::parse($r->d)->subDay()->toDateString();
            if ((int) $r->h < BusinessAnalysis::NIGHT_ENDS && ($latest[$before] ?? 0) >= BusinessAnalysis::EVENING) {
                $r->d = $before;
            }
        });
        $open = $rows->unique('d')->count();
        $count = $rows->sum('trx');
        if ($open < BusinessAnalysis::MIN_DAYS || $count < self::MIN_SALES) {
            return null;
        }

        $byHour = $rows->groupBy(fn ($r) => (int) $r->h)->map(fn ($g) => $g->sum('trx') / $open);
        $hours = collect(range($byHour->keys()->min(), $byHour->keys()->max()))->mapWithKeys(fn ($h) => [$h => (float) ($byHour[$h] ?? 0)]);
        // Toko kecil: satu-dua pembeli sudah mengubah urutan, jadi tiap jam dirata-rata dengan jam di sebelahnya
        $level = $count >= self::MIN_SALES * 2 ? $hours : $hours->map(fn ($v, $h) => (($hours[$h - 1] ?? $v) + 2 * $v + ($hours[$h + 1] ?? $v)) / 4);
        $peaks = self::peaks($level);

        return [
            'hours' => $hours, 'peaks' => $peaks,
            // Buka melewati tengah malam: jam kosong di tengahnya saat tutup, jadi tidak ada "jam sepi" yang bisa disebut
            'quiet' => $hours->contains(0.0) && ($hours[0] ?? 0) > 0 && ($hours[23] ?? 0) > 0 ? null : self::quiet($level, $peaks),
            'share' => collect($peaks)->sum(fn ($p) => self::sum($hours, $p)) / $hours->sum(),
        ] + self::weekdays($rows);
    }

    private static function sum(Collection $hours, array $range): float
    {
        return $hours->filter(fn ($v, $h) => $h >= $range[0] && $h < $range[1])->sum();
    }

    /** Paling banyak dua rentang jam yang ramainya minimal 75% dari jam puncak. */
    private static function peaks(Collection $level): array
    {
        $ranges = [];
        foreach ($level->filter(fn ($v) => $v >= $level->max() * .75)->keys() as $h) {
            $last = array_key_last($ranges);
            // Selang satu jam masih satu rentang: 16-17 dan 18-19 dibaca 16-19
            if ($last !== null && $h - $ranges[$last][1] <= 1) {
                $ranges[$last][1] = $h + 1;
            } else {
                $ranges[] = [$h, $h + 1];
            }
        }

        return collect($ranges)->sortByDesc(fn ($p) => self::sum($level, $p))->take(2)->sortBy(0)->values()->all();
    }

    /** Dua jam paling sepi di tengah jam buka (bukan saat baru buka atau mau tutup), kalau memang jauh lebih sepi. */
    private static function quiet(Collection $level, array $peaks): ?array
    {
        $core = $level->filter(fn ($v) => $v >= $level->max() * .5)->keys();
        $best = null;
        for ($h = $core->first() + 1; $h + 2 <= $core->last(); $h++) {
            $range = [$h, $h + 2];
            $inPeak = collect($peaks)->contains(fn ($p) => $range[0] < $p[1] && $range[1] > $p[0]);
            if (! $inPeak && ($best === null || self::sum($level, $range) < self::sum($level, $best))) {
                $best = $range;
            }
        }

        return $best && self::sum($level, $best) / 2 <= $level->max() * .6 ? $best : null;
    }

    /** Rata-rata omzet tiap hari dalam seminggu (1 = Senin), dan yang paling ramai & sepi kalau bedanya jelas. */
    private static function weekdays(Collection $rows): array
    {
        $days = $rows->groupBy(fn ($r) => Carbon::parse($r->d)->dayOfWeekIso)
            ->map(fn ($g) => ['average' => $g->sum('total') / $g->unique('d')->count(), 'times' => $g->unique('d')->count()]);
        $enough = $days->count() > 1 && $days->min('times') >= self::MIN_WEEKS;
        $sorted = $days->sortByDesc('average');
        $clear = $enough && $sorted->first()['average'] >= $sorted->last()['average'] * 1.2;

        return [
            'days' => $enough ? collect(range(1, 7))->mapWithKeys(fn ($d) => [$d => isset($days[$d]) ? (int) round($days[$d]['average']) : null]) : collect(),
            'best' => $clear ? $sorted->keys()->first() : null, 'worst' => $clear ? $sorted->keys()->last() : null,
        ];
    }
}
