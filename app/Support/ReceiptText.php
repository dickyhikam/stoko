<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\Tenant;
use Illuminate\Support\Collection;

/**
 * Struk dalam bentuk teks — untuk dikirim lewat WhatsApp (wa.me, tanpa API berbayar).
 */
class ReceiptText
{
    /**
     * Kelompokkan item per mangkuk (prasmanan). Item tanpa group_no masuk grup 0
     * dan ditampilkan tanpa judul.
     *
     * @return Collection<int, Collection>
     */
    public static function groups(Sale $sale): Collection
    {
        return $sale->items->groupBy(fn ($i) => (int) ($i->group_no ?? 0))->sortKeys();
    }

    public static function make(Sale $sale, Tenant $tenant): string
    {
        $rp = fn ($n) => number_format((int) $n, 0, ',', '.');
        $lines = [];

        $lines[] = '*'.$tenant->name.'*';
        if ($tenant->address) $lines[] = $tenant->address;
        $lines[] = $sale->invoice_number.' · '.$sale->created_at->translatedFormat('d/m/Y H:i');
        if ($sale->order_type || $sale->customer_label) {
            $lines[] = trim(($sale->orderLabel() ?? '').($sale->customer_label ? ' · '.$sale->customer_label : ''), ' ·');
        }
        if ($sale->isVoid()) {
            $lines[] = '*TRANSAKSI DIBATALKAN*'.($sale->void_reason ? ' ('.$sale->void_reason.')' : '');
        }
        $lines[] = '';

        foreach (self::groups($sale) as $groupNo => $items) {
            if ($groupNo > 0) {
                $lines[] = '_Mangkuk '.$groupNo.'_';
            }
            foreach ($items as $item) {
                $lines[] = $item->quantity.'x '.$item->product_name.' — '.$rp($item->subtotal);
                foreach ($item->modifiers as $m) {
                    $lines[] = '   + '.$m->name.($m->quantity > 1 ? ' x'.$m->quantity : '');
                }
                if ($item->note) {
                    $lines[] = '   _'.$item->note.'_';
                }
            }
        }

        $lines[] = '';
        if ($sale->discount_amount > 0) {
            $lines[] = 'Subtotal: '.$rp($sale->subtotal_amount);
            $lines[] = 'Diskon: -'.$rp($sale->discount_amount);
        }
        $lines[] = '*Total: Rp '.$rp($sale->total_amount).'*';
        $lines[] = 'Bayar ('.Sale::paymentLabel($sale->payment_method).'): '.$rp($sale->paid_amount);
        if ($sale->change_amount > 0) {
            $lines[] = 'Kembali: '.$rp($sale->change_amount);
        }
        if ($sale->debt_amount > 0 && ! $sale->isVoid()) {
            $lines[] = 'Sisa hutang: '.$rp($sale->debt_amount);
        }

        $lines[] = '';
        $footer = trim((string) $tenant->receipt_footer);
        $lines[] = $footer !== '' ? $footer : 'Terima kasih!';
        if (! PlanLimits::can($tenant, 'clean_receipt')) {
            $lines[] = '_Dibuat dengan Tosellba · tosellba.com_';
        }

        return implode("\n", $lines);
    }

    /** Link wa.me. Nomor pelanggan (kalau ada) diubah ke format 62xxx. */
    public static function whatsappUrl(Sale $sale, Tenant $tenant): string
    {
        $phone = preg_replace('/\D/', '', (string) $sale->customer?->phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        return 'https://wa.me/'.($phone ?: '').'?text='.rawurlencode(self::make($sale, $tenant));
    }
}
