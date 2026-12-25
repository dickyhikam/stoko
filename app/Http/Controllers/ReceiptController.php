<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Tenant;
use App\Support\PlanLimits;
use App\Support\ReceiptEscPos;
use App\Support\ReceiptImage;
use App\Support\ReceiptSettings;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReceiptController extends Controller
{
    public function show(int $id)
    {
        $tenant = self::allowed();
        $sale = Sale::with(['items.modifiers', 'user', 'customer'])->findOrFail($id);

        $receipt = ReceiptSettings::effective($tenant);

        return view('receipts.thermal', [
            'sale'    => $sale,
            'tenant'  => $tenant,
            'receipt' => $receipt,
            'logoUrl' => ReceiptSettings::logoUrl($tenant),
            'qrSvg'   => ReceiptSettings::qrSvg($receipt['qr_url']),
            'escpos'  => ReceiptEscPos::base64($sale, $tenant),
        ]);
    }

    /**
     * Satu kunci paket untuk ketiganya. Gambar struk berisi struk yang sama dan invoice punya tombol Cetak,
     * jadi kalau hanya halaman struk yang ditutup, kuncinya bisa dilewati.
     */
    private static function allowed(): Tenant
    {
        $tenant = TenantContext::current();
        abort_unless($tenant && PlanLimits::can($tenant, 'print_receipt'), 403, 'Cetak struk dan invoice tidak tersedia di paket Anda.');

        return $tenant;
    }

    /**
     * Invoice rapi (bukan gaya thermal) untuk dikirim ke pelanggan sebagai gambar / PDF, atau dicetak di kertas A5/A4.
     * Gambar & PDF dibuat di browser dari halaman ini, jadi isinya selalu sama dengan yang terlihat.
     */
    public function invoice(int $id)
    {
        $tenant = self::allowed();
        $sale = Sale::with(['items.modifiers', 'user', 'customer'])->findOrFail($id);
        $receipt = ReceiptSettings::effective($tenant);

        return view('receipts.invoice', [
            'sale'    => $sale,
            'tenant'  => $tenant,
            'receipt' => $receipt,
            'bill'    => self::bill($sale),
            'logo'    => self::logoDataUri($tenant),
            'qrSvg'   => ReceiptSettings::qrSvg($receipt['qr_url']),
        ]);
    }

    /**
     * Status bayar untuk invoice: label (+ status kirim kalau ada), warna, sudah dibayar & sisa tagihan.
     *
     * @return array{label: string, tone: string, paid: int, due: int}
     */
    public static function bill(Sale $sale): array
    {
        $total = (int) $sale->total_amount;

        if ($sale->isVoid()) {
            return ['label' => 'DIBATALKAN', 'tone' => 'red', 'paid' => 0, 'due' => 0];
        }
        // Pesanan kirim: "LUNAS · Siap dikirim · 12 Des 2026" (tanggal = saat status kirim terakhir diubah)
        $delivery = $sale->deliveryLabel();
        $suffix = $delivery ? ' · '.$delivery.' · '.($sale->delivery_status_at ?? $sale->created_at)->translatedFormat('d M Y') : '';

        if ($sale->isOpen()) {
            return ['label' => 'BELUM DIBAYAR'.$suffix, 'tone' => 'amber', 'paid' => 0, 'due' => $total];
        }

        $due = $sale->is_paid_off ? 0 : max(0, (int) $sale->debt_amount);
        $label = $due > 0
            ? 'BELUM LUNAS'.$suffix
            : 'LUNAS'.($suffix ?: ' · '.$sale->settledAt()->translatedFormat('d M Y'));

        return ['label' => $label, 'tone' => $due > 0 ? 'amber' : 'green', 'paid' => $total - $due, 'due' => $due];
    }

    /** Logo struk sebagai data URI: gambar dari halaman bisa dijadikan PNG/PDF tanpa ambil file lain. */
    private static function logoDataUri(Tenant $tenant): ?string
    {
        $path = ReceiptSettings::printedLogoPath($tenant);
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return 'data:'.Storage::disk('public')->mimeType($path).';base64,'.base64_encode(Storage::disk('public')->get($path));
    }

    /** Struk sebagai gambar PNG untuk dibagikan ke WhatsApp (isi sama dengan struk cetak). */
    public function image(int $id)
    {
        $tenant = self::allowed();
        $sale = Sale::with(['items.modifiers', 'user', 'customer'])->findOrFail($id);
        $columns = ReceiptSettings::effective($tenant)['paper'] === '80' ? 48 : 32;

        return response(ReceiptImage::png(ReceiptEscPos::make($sale, $tenant), $columns), 200, [
            'Content-Type'        => 'image/png',
            'Content-Disposition' => 'inline; filename="struk-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $sale->invoice_number).'.png"',
            'Cache-Control'       => 'private, max-age=60',
        ]);
    }
}
