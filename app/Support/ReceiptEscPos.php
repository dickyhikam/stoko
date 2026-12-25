<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Struk dalam perintah ESC/POS untuk printer thermal Bluetooth lewat aplikasi RawBT (Android).
 * Isinya mengikuti receipts/partials/body (struk browser), tanpa logo gambar.
 * Teks diubah ke ASCII: kebanyakan printer murah hanya punya code page PC437.
 */
class ReceiptEscPos
{
    private const ESC = "\x1B";
    private const GS = "\x1D";

    /** Kolom per baris huruf normal (font A). */
    private const COLUMNS = ['58' => 32, '80' => 48];

    private int $width;
    private string $out = '';

    public static function base64(Sale $sale, Tenant $tenant): string
    {
        return base64_encode(self::make($sale, $tenant));
    }

    public static function make(Sale $sale, Tenant $tenant): string
    {
        $sale->loadMissing('items.modifiers', 'user', 'customer');

        return (new self)->build($sale, $tenant, ReceiptSettings::effective($tenant));
    }

    /**
     * Struk uji untuk tombol "Cetak tes": baris angka sepanjang lebar kertas (kalau terpotong/turun baris,
     * ukuran kertas salah), huruf tebal & tinggi, dan perataan kiri/tengah/kanan.
     */
    public static function testPage(Tenant $tenant): string
    {
        $receipt = ReceiptSettings::effective($tenant);
        $p = new self;
        $p->width = self::COLUMNS[$receipt['paper']] ?? 32;

        $p->raw(self::ESC.'@')
            ->align(1)->style(bold: true, tall: true)->line('TES PRINTER')->style()
            ->wrap($tenant->name)
            ->line(now()->translatedFormat('d/m/Y H:i'))
            ->align(0)->rule()
            ->line('Kertas '.$receipt['paper'].' mm ('.$p->width.' kolom)')
            ->line(substr(str_repeat('1234567890', 5), 0, $p->width))
            ->wrap('Baris angka di atas harus pas satu baris. Kalau turun baris atau terpotong, ganti ukuran kertas di Tampilan Struk & Invoice.')
            ->rule()
            ->line('Huruf biasa')
            ->style(bold: true)->line('Huruf tebal')->style()
            ->style(tall: true)->line('Huruf tinggi')->style()
            ->align(0)->line('Rata kiri')
            ->align(1)->line('Rata tengah')
            ->align(2)->line('Rata kanan')
            ->align(0)->rule()
            ->align(1)->line('Printer siap dipakai')->align(0)
            ->feed(4);
        if ($receipt['paper'] === '80') {
            $p->raw(self::GS.'V'."\x01");
        }

        return $p->out;
    }

    public static function testBase64(Tenant $tenant): string
    {
        return base64_encode(self::testPage($tenant));
    }

    private function build(Sale $sale, Tenant $tenant, array $receipt): string
    {
        $this->width = self::COLUMNS[$receipt['paper']] ?? 32;
        $rp = fn ($n) => number_format((int) $n, 0, ',', '.');

        $this->raw(self::ESC.'@');   // reset printer

        // Header
        $this->align(1)->style(bold: true, tall: true)->wrap($tenant->name)->style();
        if ($receipt['header_note'] !== '') $this->wrap($receipt['header_note']);
        if ($receipt['show_address'] && $tenant->address) $this->wrap($tenant->address);
        if ($receipt['show_phone'] && $tenant->phone) $this->wrap($tenant->phone);
        $this->align(0)->rule();

        // Info transaksi
        $this->row('No', $sale->invoice_number);
        $this->row('Tanggal', $sale->created_at->translatedFormat('d/m/Y H:i'));
        if ($receipt['show_cashier'] && $sale->user) $this->row('Kasir', $sale->user->name);
        if (($receipt['show_customer'] || $sale->owes()) && $sale->customer) $this->row('Pelanggan', $sale->customer->name);
        if ($sale->order_type || $sale->customer_label) $this->row($sale->orderLabel() ?? 'Pesanan', (string) $sale->customer_label);
        if ($sale->isVoid()) $this->align(1)->style(bold: true)->line('*** DIBATALKAN ***')->style()->align(0);
        $this->rule();

        // Item, dikelompokkan per mangkuk (prasmanan)
        foreach (ReceiptText::groups($sale) as $groupNo => $items) {
            if ($groupNo > 0) $this->style(bold: true)->line('-- Mangkuk '.$groupNo.' --')->style();
            foreach ($items as $item) {
                // Nama yang isinya cuma emoji jadi kosong di printer
                $this->wrap(trim($this->ascii($item->product_name)) !== '' ? $item->product_name : BusinessType::term('product', $tenant));
                foreach ($item->modifiers as $m) {
                    $this->wrap('  + '.$m->name.($m->quantity > 1 ? ' x'.$m->quantity : ''));
                }
                if ($item->note) $this->wrap('  * '.$item->note);
                $this->row('  '.$item->quantity.' x '.$rp($item->selling_price), $rp($item->subtotal));
            }
        }
        $this->rule();

        if ($receipt['show_item_count']) $this->row('Jumlah barang', (string) $sale->items->sum('quantity'));
        if (($sale->discount_amount ?? 0) > 0) {
            $this->row('Subtotal', $rp($sale->subtotal_amount ?: $sale->total_amount));
            $this->row('Diskon', '-'.$rp($sale->discount_amount));
            if ($sale->discount_note) $this->wrap('('.$sale->discount_note.')');
        }
        $this->style(bold: true, tall: true)->row('TOTAL', $rp($sale->total_amount))->style();
        $this->rule();

        // Bayar
        $this->row('Bayar ('.Sale::paymentLabel($sale->payment_method).')', $rp($sale->paid_amount));
        if ($sale->change_amount > 0) $this->row('Kembali', $rp($sale->change_amount));
        if ($sale->owes()) $this->row('Sisa hutang', $rp($sale->debt_amount));   // selalu dicetak: bukti untuk yang ngebon
        if ($receipt['show_customer'] && $sale->customer && ! $sale->isVoid() && $sale->points_earned > 0) {
            $this->row('Poin didapat', '+'.$rp($sale->points_earned));
        }
        $this->rule();

        // Penutup
        $this->align(1);
        $footer = trim((string) ($tenant->receipt_footer ?? ''));
        foreach ($footer !== '' ? preg_split('/\R/', $footer) : ['Terima kasih', 'Sampai jumpa lagi'] as $l) {
            $this->wrap($l);
        }
        if ($receipt['qr_url'] !== '') {
            $this->feed(1)->qr($receipt['qr_url']);
            if ($receipt['qr_label'] !== '') $this->wrap($receipt['qr_label']);
        }
        if (! PlanLimits::can($tenant, 'clean_receipt')) {
            $this->feed(1)->line('Dibuat dengan Tosellba');
        }
        $this->align(0)->feed(4);
        if ($receipt['paper'] === '80') {
            $this->raw(self::GS.'V'."\x01");   // potong kertas (printer 80 mm umumnya punya pisau)
        }

        return $this->out;
    }

    // ---------- perintah ----------

    private function raw(string $bytes): self
    {
        $this->out .= $bytes;

        return $this;
    }

    /** 0 kiri, 1 tengah, 2 kanan. */
    private function align(int $n): self
    {
        return $this->raw(self::ESC.'a'.chr($n));
    }

    /** Tanpa argumen = huruf normal. `tall` = tinggi ganda (lebar tetap, jadi jumlah kolom sama). */
    private function style(bool $bold = false, bool $tall = false): self
    {
        return $this->raw(self::ESC.'E'.chr($bold ? 1 : 0).self::GS.'!'.chr($tall ? 0x01 : 0x00));
    }

    private function feed(int $lines): self
    {
        return $this->raw(self::ESC.'d'.chr($lines));
    }

    private function line(string $text): self
    {
        return $this->raw($this->ascii($text)."\n");
    }

    /** Teks panjang dipecah per kata sesuai lebar kertas. */
    private function wrap(string $text): self
    {
        foreach (explode("\n", wordwrap($this->ascii($text), $this->width, "\n", true)) as $l) {
            $this->raw($l."\n");
        }

        return $this;
    }

    private function rule(): self
    {
        return $this->raw(str_repeat('-', $this->width)."\n");
    }

    /** Kiri & kanan dalam satu baris; kalau tidak muat, kiri di baris sendiri. Kanan yang lebih lebar dari kertas ikut dipecah. */
    private function row(string $left, string $right): self
    {
        $left = $this->ascii($left);
        $right = $this->ascii($right);
        $space = $this->width - strlen($left) - strlen($right);
        if ($space >= 1) {
            return $this->raw($left.str_repeat(' ', $space).$right."\n");
        }

        $this->wrap($left);
        foreach (explode("\n", wordwrap($right, $this->width, "\n", true)) as $l) {
            $this->raw(str_pad($l, $this->width, ' ', STR_PAD_LEFT)."\n");
        }

        return $this;
    }

    /** QR bawaan printer (GS ( k), model 2, koreksi galat M. */
    private function qr(string $data): self
    {
        $len = strlen($data) + 3;

        return $this
            ->raw(self::GS."(k\x04\x00\x31\x41\x32\x00")
            ->raw(self::GS."(k\x03\x00\x31\x43".chr($this->width >= 48 ? 7 : 5))
            ->raw(self::GS."(k\x03\x00\x31\x45\x31")
            ->raw(self::GS.'(k'.chr($len % 256).chr(intdiv($len, 256))."\x31\x50\x30".$data)
            ->raw(self::GS."(k\x03\x00\x31\x51\x30");
    }

    private function ascii(string $text): string
    {
        return Str::ascii(str_replace(['×', '—', '–', '·'], ['x', '-', '-', '-'], $text));
    }
}
