<?php

namespace App\Services\Reporting;

/**
 * Penulis laporan PDF 1.4 multi-halaman dengan tabel, header identitas UDD,
 * informasi filter/timestamp, dan penomoran halaman tanpa dependensi eksternal.
 */
class TabularPdfWriter
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<int, array<int|string, mixed>>  $rows
     * @param  list<string>  $infoLines
     */
    public function build(string $title, array $headers, iterable $rows, array $infoLines = []): string
    {
        $colCount = max(1, count($headers));
        $landscape = $colCount > 6;
        $pageW = $landscape ? 841.89 : 595.28;
        $pageH = $landscape ? 595.28 : 841.89;
        $margin = 34.0;
        $usableW = $pageW - $margin * 2;
        $colW = $usableW / $colCount;

        $rowList = [];
        foreach ($rows as $r) {
            $rowList[] = array_values((array) $r);
        }

        $pagesStreams = [];
        $rowHeight = 16.0;
        $headerHeight = 20.0;
        $yStartFirst = $pageH - $margin - 72.0 - count($infoLines) * 12.0;
        $yStartNext = $pageH - $margin - 36.0;
        $yBottom = $margin + 24.0;

        $index = 0;
        $totalRows = count($rowList);

        do {
            $isFirst = $pagesStreams === [];
            $stream = '';
            $cursorY = $pageH - $margin;

            if ($isFirst) {
                $uddHeader = (string) (config('udd.report.header_title') ?: config('udd.name', 'UDD PMI Kota Baubau'));
                $stream .= $this->textCmd($margin, $cursorY - 12, 11, 'F2', $uddHeader, [0.78, 0.06, 0.18]);
                $cursorY -= 16;
                $stream .= $this->textCmd($margin, $cursorY - 12, 13, 'F2', $title, [0.06, 0.09, 0.16]);
                $cursorY -= 18;

                foreach ($infoLines as $line) {
                    $stream .= $this->textCmd($margin, $cursorY - 10, 8.5, 'F1', $line, [0.39, 0.45, 0.55]);
                    $cursorY -= 12;
                }

                $cursorY -= 6;
            } else {
                $stream .= $this->textCmd($margin, $cursorY - 10, 9, 'F2', $title, [0.39, 0.45, 0.55]);
                $cursorY = $yStartNext;
            }

            // Table Header
            $stream .= sprintf("0.06 0.09 0.16 rg %.2F %.2F %.2F %.2F re f\n", $margin, $cursorY - $headerHeight, $usableW, $headerHeight);
            foreach ($headers as $cIdx => $h) {
                $tx = $margin + $cIdx * $colW + 4;
                $stream .= $this->textCmd($tx, $cursorY - 13.5, 8.2, 'F2', $this->fitText((string) $h, $colW - 8, 8.2), [1.0, 1.0, 1.0]);
            }
            $cursorY -= $headerHeight;

            // Rows for this page
            while ($index < $totalRows && ($cursorY - $rowHeight) >= $yBottom) {
                $row = $rowList[$index];
                if ($index % 2 === 1) {
                    $stream .= sprintf("0.97 0.98 0.99 rg %.2F %.2F %.2F %.2F re f\n", $margin, $cursorY - $rowHeight, $usableW, $rowHeight);
                }

                $stream .= sprintf("0.85 0.88 0.92 RG 0.4 w %.2F %.2F m %.2F %.2F l S\n", $margin, $cursorY - $rowHeight, $margin + $usableW, $cursorY - $rowHeight);

                foreach ($headers as $cIdx => $unused) {
                    $val = (string) ($row[$cIdx] ?? '');
                    $tx = $margin + $cIdx * $colW + 4;
                    $stream .= $this->textCmd($tx, $cursorY - 11.5, 8.0, 'F1', $this->fitText($val, $colW - 8, 8.0), [0.06, 0.09, 0.16]);
                }

                $cursorY -= $rowHeight;
                $index++;
            }

            if ($totalRows === 0 && $isFirst) {
                $stream .= $this->textCmd($margin + 4, $cursorY - 14, 9, 'F1', 'Tidak ada data yang sesuai filter.', [0.39, 0.45, 0.55]);
            }

            $pagesStreams[] = $stream;
        } while ($index < $totalRows);

        $totalPages = count($pagesStreams);
        $footerNote = (string) (config('udd.report.footer_text') ?: config('udd.name', 'UDD PMI Kota Baubau'));

        foreach ($pagesStreams as $pIdx => $stream) {
            $pageNumText = 'Halaman '.($pIdx + 1).' / '.$totalPages;
            $stream .= $this->textCmd($margin, $margin - 12, 7.5, 'F1', $footerNote, [0.45, 0.50, 0.58]);
            $stream .= $this->textCmd($pageW - $margin - 72, $margin - 12, 7.5, 'F1', $pageNumText, [0.45, 0.50, 0.58]);
            $pagesStreams[$pIdx] = $stream;
        }

        return $this->assemblePdf($pagesStreams, $pageW, $pageH);
    }

    /**
     * @param  list<string>  $pageStreams
     */
    protected function assemblePdf(array $pageStreams, float $pageW, float $pageH): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = ''; // placeholder for /Pages
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $nextId = 5;

        foreach ($pageStreams as $stream) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $kids[] = "{$pageId} 0 R";

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $pageW,
                $pageH,
                $contentId,
            );
            $objects[$contentId] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream);
        }

        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kids), count($kids));
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($objects as $num => $unused) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }

        $pdf .= sprintf("trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", count($objects) + 1, $xrefOffset);

        return $pdf;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    protected function textCmd(float $x, float $y, float $size, string $font, string $text, array $rgb): string
    {
        $encoded = $this->encodePdfText($text);

        return sprintf("BT /%s %.1F Tf %.2F %.2F %.2F rg %.2F %.2F Td (%s) Tj ET\n", $font, $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, $encoded);
    }

    protected function fitText(string $text, float $maxWidthPt, float $fontSize): string
    {
        $maxChars = max(4, (int) floor($maxWidthPt / ($fontSize * 0.52)));
        $normalized = (string) preg_replace('/\s+/', ' ', trim($text));

        if (mb_strlen($normalized) <= $maxChars) {
            return $normalized;
        }

        return mb_substr($normalized, 0, max(1, $maxChars - 1)).'...';
    }

    protected function encodePdfText(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        $safe = $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '?', $text);

        return strtr((string) $safe, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
    }
}
