<?php

namespace App\Support;

use App\Models\DiningTable;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;

class TableQr
{
    /** SVG inline untuk QR meja. Banyak QR di satu halaman cetak → id blok harus unik. */
    public static function svg(DiningTable $table, int $size = 240): string
    {
        return (new Builder(
            writer: new SvgWriter(),
            writerOptions: [
                SvgWriter::WRITER_OPTION_BLOCK_ID => 'qr-'.$table->id,
                SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true,
            ],
            data: $table->orderUrl(),
            // Medium: stiker meja sering tergores/kena kuah
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 0,
        ))->build()->getString();
    }
}
