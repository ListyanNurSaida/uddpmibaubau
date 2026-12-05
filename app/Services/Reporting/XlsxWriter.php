<?php

namespace App\Services\Reporting;

use RuntimeException;
use ZipArchive;

/**
 * Penulis workbook Excel (.xlsx / OOXML) murni menggunakan ZipArchive tanpa
 * dependensi eksternal. Mendukung header tebal, tipe angka/teks, dan lebar kolom.
 */
class XlsxWriter
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<int, array<int|string, mixed>>  $rows
     * @param  list<string>  $infoLines
     */
    public function build(string $title, array $headers, iterable $rows, array $infoLines = []): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'simudd_xlsx_');
        if ($tempPath === false) {
            throw new RuntimeException('Tidak dapat membuat file sementara untuk ekspor XLSX.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tempPath);
            throw new RuntimeException('Gagal menginisialisasi arsip XLSX.');
        }

        $sheetXml = $this->buildSheetXml($title, $headers, $rows, $infoLines);

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($title));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = (string) file_get_contents($tempPath);
        @unlink($tempPath);

        return $binary;
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<int, array<int|string, mixed>>  $rows
     * @param  list<string>  $infoLines
     */
    protected function buildSheetXml(string $title, array $headers, iterable $rows, array $infoLines): string
    {
        $allRows = [];
        $widths = array_fill(0, max(1, count($headers)), 12);

        $allRows[] = ['cells' => [$title], 'style' => 1];
        foreach ($infoLines as $line) {
            $allRows[] = ['cells' => [$line], 'style' => 2];
        }
        $allRows[] = ['cells' => [], 'style' => 0];
        $allRows[] = ['cells' => array_values($headers), 'style' => 3];

        foreach ($headers as $idx => $h) {
            $widths[$idx] = max($widths[$idx], min(42, mb_strlen((string) $h) + 4));
        }

        foreach ($rows as $row) {
            $values = array_values((array) $row);
            $allRows[] = ['cells' => $values, 'style' => 0];
            foreach ($values as $idx => $val) {
                $widths[$idx] = max($widths[$idx] ?? 12, min(48, mb_strlen((string) $val) + 3));
            }
        }

        $colsXml = '<cols>';
        foreach ($widths as $idx => $width) {
            $colNum = $idx + 1;
            $colsXml .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $colNum, $colNum, $width);
        }
        $colsXml .= '</cols>';

        $sheetRowsXml = '';
        foreach ($allRows as $rIdx => $meta) {
            $rowNum = $rIdx + 1;
            $cells = $meta['cells'];
            $style = $meta['style'];
            if ($cells === []) {
                continue;
            }
            $sheetRowsXml .= "<row r=\"{$rowNum}\">";
            foreach ($cells as $cIdx => $val) {
                $ref = $this->colLetter($cIdx).$rowNum;
                $sheetRowsXml .= $this->cellXml($ref, $val, $style);
            }
            $sheetRowsXml .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .'<sheetData>'.$sheetRowsXml.'</sheetData>'
            .'</worksheet>';
    }

    protected function cellXml(string $ref, mixed $value, int $style): string
    {
        if (is_int($value) || is_float($value)) {
            return sprintf('<c r="%s" s="%d" t="n"><v>%s</v></c>', $ref, $style, (string) $value);
        }

        $text = $this->escapeXml((string) ($value ?? ''));

        return sprintf('<c r="%s" s="%d" t="inlineStr"><is><t>%s</t></is></c>', $ref, $style, $text);
    }

    protected function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;

        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    protected function escapeXml(string $text): string
    {
        // Hapus karakter kontrol XML yang tidak sah
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    protected function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    protected function workbookXml(string $title): string
    {
        $sheetName = $this->escapeXml(mb_substr((string) preg_replace('/[\\\\\/?*\[\]:]/', '-', $title), 0, 31) ?: 'Laporan');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            ."<sheets><sheet name=\"{$sheetName}\" sheetId=\"1\" r:id=\"rId1\"/></sheets>"
            .'</workbook>';
    }

    protected function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    protected function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="12"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
