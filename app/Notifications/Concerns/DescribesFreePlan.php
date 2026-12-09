<?php

namespace App\Notifications\Concerns;

use App\Support\PlanLimits;

trait DescribesFreePlan
{
    /** "hanya pemilik yang bisa masuk, maksimal 150 barang, riwayat 30 hari terakhir, dan ada iklan" — dari config paket (bisa diubah di panel admin). */
    protected function freePlanLimits(): string
    {
        $plan = PlanLimits::plan('gratis') ?? [];
        $limits = $plan['limits'] ?? [];

        $parts = [];
        if (($limits['kasir'] ?? null) === 0 && ($limits['admin'] ?? null) === 0) {
            $parts[] = 'hanya pemilik yang bisa masuk';
        }
        if (isset($limits['products'])) {
            $parts[] = "maksimal {$limits['products']} barang";
        }
        if (isset($limits['history_days'])) {
            $parts[] = "riwayat & laporan {$limits['history_days']} hari terakhir";
        }
        if (! ($plan['features']['no_ads'] ?? false)) {
            $parts[] = 'ada iklan';
        }

        if (count($parts) < 2) {
            return implode('', $parts);
        }
        $last = array_pop($parts);

        return implode(', ', $parts).', dan '.$last;
    }
}
