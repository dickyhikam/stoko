<?php

namespace App\Support;

use Endroid\QrCode\Bacon\MatrixFactory;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Matrix\MatrixInterface;
use Endroid\QrCode\QrCode;

/**
 * Struk sebagai gambar PNG (untuk dibagikan ke WhatsApp), digambar dari perintah ESC/POS
 * App\Support\ReceiptEscPos, jadi isinya selalu sama dengan struk cetak.
 * Memakai huruf bawaan GD (tanpa file font): teks struk ESC/POS memang sudah ASCII.
 */
class ReceiptImage
{
    private const FONT = 5;          // huruf bawaan GD 9×15 px
    private const SCALE = 2;         // diperbesar 2× supaya tajam di layar HP
    private const PAD = 16;          // tepi (px sebelum diperbesar)

    /**
     * Urai perintah ESC/POS jadi baris teks + gaya. QR jadi baris tersendiri (`qr` = isinya); potong kertas dilewati.
     *
     * @return list<array{text: string, align: int, bold: bool, tall: bool, qr?: string}>
     */
    public static function lines(string $escpos): array
    {
        $lines = [];
        $state = ['align' => 0, 'bold' => false, 'tall' => false];
        $buf = '';
        $lineState = null;
        $qr = '';
        $n = strlen($escpos);

        for ($i = 0; $i < $n; $i++) {
            $c = $escpos[$i];
            if ($c === "\x1B") {                         // ESC
                $cmd = $escpos[$i + 1] ?? '';
                if ($cmd === 'a') { $state['align'] = ord($escpos[$i + 2] ?? "\0"); $i += 2; }
                elseif ($cmd === 'E') { $state['bold'] = ord($escpos[$i + 2] ?? "\0") === 1; $i += 2; }
                elseif ($cmd === 'd') { for ($k = 0; $k < ord($escpos[$i + 2] ?? "\0"); $k++) $lines[] = ['text' => '', 'align' => 0, 'bold' => false, 'tall' => false]; $i += 2; }
                else { $i += 1; }                         // ESC @ (reset) dan lainnya
                continue;
            }
            if ($c === "\x1D") {                         // GS
                $cmd = $escpos[$i + 1] ?? '';
                if ($cmd === '!') { $state['tall'] = (ord($escpos[$i + 2] ?? "\0") & 0x01) === 1; $i += 2; }
                elseif ($cmd === 'V') { $i += 2; }
                elseif ($cmd === '(' && ($escpos[$i + 2] ?? '') === 'k') {
                    $len = ord($escpos[$i + 3] ?? "\0") + 256 * ord($escpos[$i + 4] ?? "\0");
                    $fn = $escpos[$i + 6] ?? '';
                    if ($fn === "\x50") {                 // simpan isi QR
                        $qr = substr($escpos, $i + 8, $len - 3);
                    } elseif ($fn === "\x51") {           // cetak QR
                        $lines[] = ['text' => '', 'align' => 1, 'bold' => false, 'tall' => false, 'qr' => $qr];
                    }
                    $i += 4 + $len;
                } else { $i += 1; }
                continue;
            }
            if ($c === "\n") {
                $lines[] = ['text' => rtrim($buf)] + ($lineState ?? $state);
                $buf = '';
                $lineState = null;
                continue;
            }
            if (ord($c) >= 32) {
                $lineState ??= $state;   // gaya baris = gaya saat huruf pertamanya
                $buf .= $c;
            }
        }
        if ($buf !== '') {
            $lines[] = ['text' => rtrim($buf)] + ($lineState ?? $state);
        }

        // Baris kosong di akhir (dorongan kertas) tidak perlu di gambar
        while ($lines && end($lines)['text'] === '' && ! isset(end($lines)['qr'])) {
            array_pop($lines);
        }

        return $lines;
    }

    /** PNG struk. $columns = lebar kertas dalam huruf (32 untuk 58 mm, 48 untuk 80 mm). */
    public static function png(string $escpos, int $columns): string
    {
        $lines = array_map(fn ($l) => isset($l['qr']) ? $l + ['matrix' => self::matrix($l['qr'])] : $l, self::lines($escpos));
        $cw = imagefontwidth(self::FONT);
        $ch = imagefontheight(self::FONT) + 2;

        $width = $columns * $cw + 2 * self::PAD;
        // Kotak QR sekitar separuh lebar struk, minimal 3 px supaya terbaca kamera
        $dot = fn (MatrixInterface $m) => max(3, intdiv(intdiv($columns * $cw, 2), $m->getBlockCount()));
        $height = 2 * self::PAD + array_sum(array_map(fn ($l) => match (true) {
            isset($l['matrix']) => $l['matrix']->getBlockCount() * $dot($l['matrix']) + $ch,
            $l['tall']          => 2 * $ch,
            default             => $ch,
        }, $lines));

        $img = imagecreatetruecolor($width, max($height, 2 * self::PAD + $ch));
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 20, 28, 30);
        imagefill($img, 0, 0, $white);

        $y = self::PAD;
        foreach ($lines as $l) {
            if (isset($l['matrix'])) {
                $m = $l['matrix'];
                $size = $dot($m);
                $left = intdiv($width - $m->getBlockCount() * $size, 2);
                for ($r = 0; $r < $m->getBlockCount(); $r++) {
                    for ($k = 0; $k < $m->getBlockCount(); $k++) {
                        if ($m->getBlockValue($r, $k) === 1) {
                            imagefilledrectangle($img, $left + $k * $size, $y + $r * $size, $left + ($k + 1) * $size - 1, $y + ($r + 1) * $size - 1, $ink);
                        }
                    }
                }
                $y += $m->getBlockCount() * $size + $ch;   // sela sebelum keterangannya
                continue;
            }
            $text = substr($l['text'], 0, $columns);
            $tw = strlen($text) * $cw;
            $x = match ($l['align']) {
                1       => self::PAD + intdiv($columns * $cw - $tw, 2),
                2       => self::PAD + $columns * $cw - $tw,
                default => self::PAD,
            };
            if ($l['tall']) {
                // Gambar di kanvas kecil lalu ditarik 2× ke bawah, seperti huruf tinggi printer
                $tmp = imagecreatetruecolor(max(1, $tw + 1), $ch);
                imagefill($tmp, 0, 0, imagecolorallocate($tmp, 255, 255, 255));
                $tInk = imagecolorallocate($tmp, 20, 28, 30);
                imagestring($tmp, self::FONT, 0, 1, $text, $tInk);
                // Tanpa efek tebal: huruf tinggi sudah menonjol, tebal + tinggi jadi berdempet di HP
                imagecopyresized($img, $tmp, $x, $y, 0, 0, $tw + 1, 2 * $ch, $tw + 1, $ch);
                imagedestroy($tmp);
                $y += 2 * $ch;
                continue;
            }
            imagestring($img, self::FONT, $x, $y + 1, $text, $ink);
            if ($l['bold']) imagestring($img, self::FONT, $x + 1, $y + 1, $text, $ink);
            $y += $ch;
        }

        $big = imagescale($img, $width * self::SCALE, imagesy($img) * self::SCALE, IMG_NEAREST_NEIGHBOUR);
        imagedestroy($img);
        ob_start();
        imagepng($big, null, 9);
        imagedestroy($big);

        return (string) ob_get_clean();
    }

    private static function matrix(string $data): MatrixInterface
    {
        return (new MatrixFactory)->create(new QrCode(data: $data, errorCorrectionLevel: ErrorCorrectionLevel::Medium, margin: 0));
    }
}
