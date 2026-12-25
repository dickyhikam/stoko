<?php

namespace App\Support;

use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/**
 * Penulis file Excel (.xlsx) sederhana tanpa paket tambahan: teks, angka (format ribuan),
 * tanggal-jam, huruf tebal, lebar kolom, dan baris judul yang dibekukan.
 * Sel: nilai biasa, atau ['v' => nilai, 'bold' => true].
 */
class XlsxWriter
{
    // Indeks gaya di styles.xml
    private const PLAIN = 0;
    private const BOLD = 1;
    private const NUMBER = 2;
    private const DATE = 3;
    private const NUMBER_BOLD = 4;
    private const TEXT = 5;

    /** @var list<array{name:string, rows:iterable, widths:array, freeze:bool}> */
    private array $sheets = [];

    /**
     * @param  iterable<list<mixed>>  $rows  boleh generator: dibaca sekali saat save(), baris demi baris
     * @param  list<int>  $widths  lebar kolom (jumlah karakter), urut dari kolom A
     * @param  bool  $freeze  bekukan baris pertama (judul tabel)
     * @param  list<int>  $text  kolom berformat Teks (0 = A), termasuk sel yang masih kosong: angka panjang & nol di depan tidak diubah Excel
     */
    public function sheet(string $name, iterable $rows, array $widths = [], bool $freeze = false, array $text = []): self
    {
        $name = mb_substr(str_replace(['[', ']', ':', '*', '?', '/', '\\'], '', $name), 0, 31);
        $this->sheets[] = compact('name', 'rows', 'widths', 'freeze', 'text');

        return $this;
    }

    public static function bold(mixed $value): array
    {
        return ['v' => $value, 'bold' => true];
    }

    public function save(string $path): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File Excel tidak bisa dibuat');
        }

        $n = count($this->sheets);
        $zip->addFromString('[Content_Types].xml', $this->xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .implode('', array_map(fn ($i) => '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>', range(1, $n)))
            .'</Types>'));
        $zip->addFromString('_rels/.rels', $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>'));
        $zip->addFromString('xl/workbook.xml', $this->xml('<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .implode('', array_map(fn ($s, $i) => '<sheet name="'.$this->esc($s['name']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>', $this->sheets, array_keys($this->sheets)))
            .'</sheets></workbook>'));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .implode('', array_map(fn ($i) => '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>', range(1, $n)))
            .'<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>'));
        $zip->addFromString('xl/styles.xml', $this->xml('<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy hh:mm"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="6">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>'));

        // Tiap lembar ditulis ke file sementara dulu: satu lembar setahun bisa ratusan MB kalau disusun di memori
        $parts = [];
        try {
            foreach ($this->sheets as $i => $sheet) {
                $parts[] = $part = tempnam(sys_get_temp_dir(), 'lbr');
                $this->worksheet($sheet, $part);
                $zip->addFile($part, 'xl/worksheets/sheet'.($i + 1).'.xml');
            }
            if (! $zip->close()) {
                throw new RuntimeException('File Excel tidak bisa dibuat');
            }
        } finally {
            array_map('unlink', $parts);   // baru boleh dihapus setelah close(): isinya dibaca saat itu
        }
    }

    private function worksheet(array $sheet, string $path): void
    {
        $file = fopen($path, 'wb');
        $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if ($sheet['freeze']) {
            $xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        }
        if ($sheet['widths']) {
            $xml .= '<cols>'.implode('', array_map(fn ($w, $i) => '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"'.(in_array($i, $sheet['text'], true) ? ' style="'.self::TEXT.'"' : '').'/>', $sheet['widths'], array_keys($sheet['widths']))).'</cols>';
        }
        fwrite($file, $this->xml($xml.'<sheetData>'));

        $r = 0;
        foreach ($sheet['rows'] as $row) {
            $r++;
            $xml = '<row r="'.$r.'">';
            foreach (array_values($row) as $c => $cell) {
                $xml .= $this->cell(self::column($c).$r, $cell, in_array($c, $sheet['text'], true));
            }
            fwrite($file, $xml.'</row>');
        }

        fwrite($file, '</sheetData></worksheet>');
        fclose($file);
    }

    private function cell(string $ref, mixed $cell, bool $text = false): string
    {
        $bold = is_array($cell) && ($cell['bold'] ?? false);
        $value = is_array($cell) ? ($cell['v'] ?? null) : $cell;

        if ($value === null || $value === '') {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return '<c r="'.$ref.'" s="'.($bold ? self::NUMBER_BOLD : self::NUMBER).'"><v>'.$value.'</v></c>';
        }
        if ($value instanceof DateTimeInterface) {
            // Nomor seri Excel: hari sejak 1900 (jam lokal toko)
            $serial = ($value->getTimestamp() + $value->getOffset()) / 86400 + 25569;

            return '<c r="'.$ref.'" s="'.self::DATE.'"><v>'.round($serial, 8).'</v></c>';
        }

        return '<c r="'.$ref.'" t="inlineStr" s="'.match (true) { $bold => self::BOLD, $text => self::TEXT, default => self::PLAIN }.'"><is><t xml:space="preserve">'.$this->esc((string) $value).'</t></is></c>';
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    private static function column(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private function esc(string $s): string
    {
        // Karakter kontrol tidak boleh ada di XML
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function xml(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$body;
    }
}
