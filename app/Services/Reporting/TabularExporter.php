<?php

namespace App\Services\Reporting;

use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Service ekspor bersama untuk seluruh modul (Task 15, PRD 14).
 * Mendukung CSV, Excel (.xlsx), dan PDF (.pdf) dengan nama file bertimestamp,
 * identitas UDD, dan ringkasan filter aktif.
 */
class TabularExporter
{
    public function __construct(
        protected XlsxWriter $xlsxWriter,
        protected TabularPdfWriter $pdfWriter,
    ) {}

    public function resolveFormat(Request $request, string $default = 'csv'): string
    {
        $format = strtolower($request->string('format', $default)->toString());

        return in_array($format, ['csv', 'xlsx', 'pdf'], true) ? $format : $default;
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<int, array<int|string, mixed>>  $rows
     * @param  list<string>  $infoLines
     */
    public function stream(
        string $format,
        string $filenameBase,
        string $title,
        array $headers,
        iterable $rows,
        array $infoLines = [],
    ): Response|StreamedResponse {
        $filename = $this->filename($filenameBase, $format);
        $info = $this->withDefaultMeta($infoLines);

        if ($format === 'xlsx') {
            $binary = $this->xlsxWriter->build($title, $headers, $rows, $info);

            return response($binary, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'private, no-store',
            ]);
        }

        if ($format === 'pdf') {
            $binary = $this->pdfWriter->build($title, $headers, $rows, $info);

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'private, no-store',
            ]);
        }

        $rowArray = [];
        foreach ($rows as $row) {
            $rowArray[] = array_values((array) $row);
        }

        return response()->streamDownload(function () use ($headers, $rowArray): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers, ';');
            foreach ($rowArray as $row) {
                fputcsv($handle, $row, ';');
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<int, array<int|string, mixed>>  $rows
     * @param  list<string>  $infoLines
     */
    public function writeToStorage(
        string $format,
        string $disk,
        string $path,
        string $title,
        array $headers,
        iterable $rows,
        array $infoLines = [],
    ): int {
        $info = $this->withDefaultMeta($infoLines);
        $rowList = [];
        foreach ($rows as $row) {
            $rowList[] = array_values((array) $row);
        }

        if ($format === 'xlsx') {
            $content = $this->xlsxWriter->build($title, $headers, $rowList, $info);
        } elseif ($format === 'pdf') {
            $content = $this->pdfWriter->build($title, $headers, $rowList, $info);
        } else {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ';');
            foreach ($rowList as $row) {
                fputcsv($stream, $row, ';');
            }
            rewind($stream);
            $content = (string) stream_get_contents($stream);
            fclose($stream);
        }

        Storage::disk($disk)->put($path, $content);

        return count($rowList);
    }

    public function filename(string $base, string $format): string
    {
        $slug = Str::slug($base) ?: 'laporan';

        return "{$slug}-".now()->format('Ymd-His').".{$format}";
    }

    /**
     * @param  list<string>  $infoLines
     * @return list<string>
     */
    protected function withDefaultMeta(array $infoLines): array
    {
        return array_values(array_filter([
            'Diekspor: '.Format::dateTime(now()),
            ...$infoLines,
        ]));
    }
}
