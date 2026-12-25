<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Pembaca isi file Excel (.xlsx) tanpa paket tambahan: lembar pertama yang tidak disembunyikan, nilai jadi rumus ikut terbaca.
 * Tampilan (warna, format angka) diabaikan. Pasangan XlsxWriter.
 */
class XlsxReader
{
    /** Ukuran satu bagian setelah dibuka. File 2 MB bisa mengembang jadi ribuan kali lipat kalau sengaja dibuat begitu. */
    private const MAX_BYTES = 40_000_000;

    /** Kolom sesudah ini diabaikan. */
    private const MAX_COLUMNS = 60;

    /**
     * @return array<int, array<int, string|int|float>>  [nomor baris di Excel => [kolom, 0 = A => isi]]. Baris & sel kosong dilewati.
     *
     * @throws RuntimeException  file rusak atau bukan .xlsx
     */
    public static function rows(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('File Excel tidak bisa dibuka');
        }
        try {
            $sheet = self::part($zip, self::firstSheet($zip)) ?? throw new RuntimeException('File Excel tidak bisa dibuka');

            return self::cells($sheet, self::strings($zip));
        } finally {
            $zip->close();
        }
    }

    private static function firstSheet(ZipArchive $zip): string
    {
        $id = null;
        self::each(self::part($zip, 'xl/workbook.xml'), 'sheet', function (XMLReader $x) use (&$id) {
            if ($id === null && ! in_array($x->getAttribute('state'), ['hidden', 'veryHidden'], true)) {
                $id = $x->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
                    ?? $x->getAttributeNs('id', 'http://purl.oclc.org/ooxml/officeDocument/relationships');
            }
        });
        $target = null;
        self::each(self::part($zip, 'xl/_rels/workbook.xml.rels'), 'Relationship', function (XMLReader $x) use ($id, &$target) {
            if ($id !== null && $x->getAttribute('Id') === $id) {
                $target = (string) $x->getAttribute('Target');
            }
        });

        return match (true) {
            $target === null              => 'xl/worksheets/sheet1.xml',
            str_starts_with($target, '/') => ltrim($target, '/'),
            default                       => 'xl/'.$target,
        };
    }

    /** @return list<string>  teks yang dipakai bersama oleh sel-selnya */
    private static function strings(ZipArchive $zip): array
    {
        $strings = [];
        self::each(self::part($zip, 'xl/sharedStrings.xml'), 'si', function (XMLReader $x) use (&$strings) {
            $strings[] = self::text($x);
        });

        return $strings;
    }

    /** @param  list<string>  $strings */
    private static function cells(string $xml, array $strings): array
    {
        $rows = [];
        $row = 0;
        $column = -1;
        self::each($xml, ['row', 'c'], function (XMLReader $x) use (&$rows, &$row, &$column, $strings) {
            if ($x->localName === 'row') {
                $row = (int) ($x->getAttribute('r') ?? $row + 1);
                $column = -1;

                return;
            }
            $ref = $x->getAttribute('r');
            $column = $ref === null ? $column + 1 : self::columnIndex($ref);
            if ($column >= self::MAX_COLUMNS) {
                return;
            }
            $value = self::value($x, $strings);
            if ($value !== '') {
                $rows[$row][$column] = $value;
            }
        });

        return $rows;
    }

    /** @param  list<string>  $strings */
    private static function value(XMLReader $x, array $strings): string|int|float
    {
        $type = $x->getAttribute('t') ?? 'n';
        if ($type === 'inlineStr') {
            return trim(self::text($x));
        }
        $v = '';
        self::inside($x, function (XMLReader $x) use (&$v) {
            if ($x->localName === 'v') {
                $v = $x->readString();
            }
        });
        if ($type === 's') {
            return trim($strings[(int) $v] ?? '');
        }
        if ($type !== 'n' || ! is_numeric($v)) {
            return trim($v);
        }

        // Excel menulis angka panjang sebagai 8.990010100015E12, dan 0,1 + 0,2 sebagai 0.30000000000000004
        $n = (float) $v;

        return abs($n) < 1e15 && abs($n - round($n)) < 1e-9 ? (int) round($n) : $n;
    }

    /** Gabungan semua <t> (teks dengan beberapa gaya terpecah-pecah), tanpa cara baca huruf Jepang (<rPh>). */
    private static function text(XMLReader $x): string
    {
        $text = '';
        self::inside($x, function (XMLReader $x) use (&$text) {
            if ($x->localName === 't') {
                $text .= $x->readString();
            }
        }, skip: 'rPh');

        return $text;
    }

    /** Kunjungi elemen di dalam elemen yang sedang dibaca. */
    private static function inside(XMLReader $x, callable $visit, ?string $skip = null): void
    {
        if ($x->isEmptyElement) {
            return;
        }
        $depth = $x->depth;
        $more = $x->read();
        while ($more && $x->depth > $depth) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === $skip) {
                $more = $x->next();
                continue;
            }
            if ($x->nodeType === XMLReader::ELEMENT) {
                $visit($x);
            }
            $more = $x->read();
        }
    }

    /** @param  string|list<string>  $names */
    private static function each(?string $xml, string|array $names, callable $visit): void
    {
        if ($xml === null) {
            return;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $x = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
            if (! $x) {
                throw new RuntimeException('File Excel tidak bisa dibuka');
            }
            while ($x->read()) {
                if ($x->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException('File Excel tidak bisa dibuka');   // .xlsx asli tidak pernah punya DOCTYPE
                }
                if ($x->nodeType === XMLReader::ELEMENT && in_array($x->localName, (array) $names, true)) {
                    $visit($x);
                }
            }
            if (libxml_get_errors()) {
                throw new RuntimeException('File Excel tidak bisa dibuka');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function part(ZipArchive $zip, string $name): ?string
    {
        $info = $zip->statName($name);
        if ($info === false) {
            return null;
        }
        if ($info['size'] > self::MAX_BYTES) {
            throw new RuntimeException('Isi file Excel terlalu besar');
        }
        // Ukuran yang tertulis di file bisa dipalsukan, jadi yang dibaca juga dibatasi
        $content = $zip->getFromName($name, self::MAX_BYTES);

        return $content === false ? null : $content;
    }

    /** "A1" → 0, "AB7" → 27. */
    private static function columnIndex(string $ref): int
    {
        $i = 0;
        foreach (str_split(preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?: 'A') as $letter) {
            $i = $i * 26 + ord($letter) - 64;
        }

        return $i - 1;
    }
}
