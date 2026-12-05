<?php

namespace App\Services\Publication;

use App\Contracts\PublicWebsite\PublicBloodStockProvider;
use App\Models\Publication;
use App\Models\PublicationAsset;
use App\Support\Barcode\QrMatrix;
use App\Support\Format;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Merender desain Studio Publikasi ke PNG, JPG, dan PDF dengan resolusi persis
 * sesuai preset/ukuran kanvas (PRD 13.3).
 */
class PublicationRenderer
{
    public function __construct(protected PublicBloodStockProvider $bloodStockProvider) {}

    public function toPng(Publication $publication): string
    {
        $image = $this->renderCanvas($publication);

        ob_start();
        imagepng($image, null, (int) config('publications.export.png_compression', 6));
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return $binary;
    }

    public function toJpg(Publication $publication): string
    {
        $image = $this->renderCanvas($publication);

        ob_start();
        imagejpeg($image, null, (int) config('publications.export.jpg_quality', 92));
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return $binary;
    }

    /**
     * Membungkus hasil render JPEG resolusi penuh menjadi file PDF 1.4 satu halaman.
     */
    public function toPdf(Publication $publication): string
    {
        $jpeg = $this->toJpg($publication);
        $width = (int) $publication->width_px;
        $height = (int) $publication->height_px;

        // Untuk A4 gunakan ukuran standar poin (595.28 x 841.89 pt), selain itu proporsional 150 DPI.
        if ($publication->preset_key === 'a4_portrait') {
            $pageW = 595.28;
            $pageH = 841.89;
        } elseif ($publication->preset_key === 'a4_landscape') {
            $pageW = 841.89;
            $pageH = 595.28;
        } else {
            $pageW = round($width * 72 / 150, 2);
            $pageH = round($height * 72 / 150, 2);
        }

        $contentStream = sprintf("q\n%.2F 0 0 %.2F 0 0 cm\n/Im1 Do\nQ\n", $pageW, $pageH);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im1 4 0 R >> >> /Contents 5 0 R >>', $pageW, $pageH),
            4 => sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream", $width, $height, strlen($jpeg), $jpeg),
            5 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($contentStream), $contentStream),
        ];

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

    protected function renderCanvas(Publication $publication): GdImage
    {
        $w = max(320, (int) $publication->width_px);
        $h = max(320, (int) $publication->height_px);
        $canvas = imagecreatetruecolor($w, $h);

        if ($canvas === false) {
            throw new RuntimeException('Gagal menginisialisasi kanvas GD.');
        }

        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        $data = (array) $publication->design_data;
        $bgHex = (string) ($data['background_color'] ?? '#F8FAFC');
        $headerHex = (string) ($data['header_color'] ?? '#0F172A');
        $accentHex = (string) ($data['accent_color'] ?? '#C8102E');
        $textHex = (string) ($data['text_color'] ?? '#0F172A');

        $bgColor = $this->allocHex($canvas, $bgHex);
        $headerColor = $this->allocHex($canvas, $headerHex);
        $accentColor = $this->allocHex($canvas, $accentHex);
        $textColor = $this->allocHex($canvas, $textHex);
        $white = $this->allocHex($canvas, '#FFFFFF');
        $mutedColor = $this->allocHex($canvas, '#64748B');
        $borderColor = $this->allocHex($canvas, '#CBD5E1');

        imagefilledrectangle($canvas, 0, 0, $w, $h, $bgColor);

        $scale = min($w, $h) / 1080;
        $padX = (int) round($w * 0.07);
        $headerH = (int) round($h * 0.13);
        $footerH = ! empty($data['show_udd_footer']) ? (int) round($h * 0.085) : 0;

        // Header bar
        imagefilledrectangle($canvas, 0, 0, $w, $headerH, $headerColor);
        imagefilledrectangle($canvas, 0, $headerH - max(4, (int) round(6 * $scale)), $w, $headerH, $accentColor);

        // Optional uploaded image element(s) placed before foreground text
        $this->drawElements($canvas, $publication, $data['elements'] ?? [], $w, $h, $scale);

        // Logo & Header Title
        $headerTextX = $padX;
        if (! empty($data['show_logo'])) {
            $badgeSize = (int) round($headerH * 0.56);
            $badgeY = (int) round(($headerH - $badgeSize) / 2);
            imagefilledellipse($canvas, $padX + (int) ($badgeSize / 2), $badgeY + (int) ($badgeSize / 2), $badgeSize, $badgeSize, $accentColor);
            $this->drawText($canvas, 'PMI', $padX + (int) ($badgeSize * 0.16), $badgeY + (int) ($badgeSize * 0.62), max(12, (int) round(18 * $scale)), $white, true);
            $headerTextX += $badgeSize + (int) round(20 * $scale);
        }

        $eyebrow = (string) ($data['eyebrow'] ?? config('udd.name', 'UDD PMI Kota Baubau'));
        $this->drawText($canvas, $eyebrow, $headerTextX, (int) round($headerH * 0.44), max(12, (int) round(22 * $scale)), $white, true);
        $this->drawText($canvas, (string) config('udd.short_name', 'UDD PMI Baubau'), $headerTextX, (int) round($headerH * 0.72), max(10, (int) round(16 * $scale)), $borderColor, false);

        // Headline & Subheadline
        $cursorY = $headerH + (int) round($h * 0.06);
        $headline = (string) ($data['headline'] ?? $publication->title);
        $cursorY = $this->drawWrappedText($canvas, $headline, $padX, $cursorY, $w - $padX * 2, max(20, (int) round(46 * $scale)), $textColor, true);

        if (! empty($data['subheadline'])) {
            $cursorY += (int) round(14 * $scale);
            $cursorY = $this->drawWrappedText($canvas, (string) $data['subheadline'], $padX, $cursorY, $w - $padX * 2, max(13, (int) round(24 * $scale)), $accentColor, true);
        }

        if (! empty($data['body_text'])) {
            $cursorY += (int) round(16 * $scale);
            $cursorY = $this->drawWrappedText($canvas, (string) $data['body_text'], $padX, $cursorY, $w - $padX * 2, max(12, (int) round(21 * $scale)), $textColor, false);
        }

        // Dynamic Validated Stock Widget
        if (! empty($data['include_stock_widget'])) {
            $cursorY += (int) round(22 * $scale);
            $cursorY = $this->drawStockWidget($canvas, $publication, $padX, $cursorY, $w - $padX * 2, $scale, $white, $borderColor, $textColor, $accentColor, $mutedColor);
        }

        // Bottom CTA & QR Code above footer
        $bottomLimit = $h - $footerH - (int) round($h * 0.04);
        if (! empty($data['include_qr'])) {
            $qrPayload = $this->resolveQrUrl((string) ($data['qr_target'] ?? 'home'), (string) ($data['qr_url'] ?? ''));
            $qrSize = max(90, (int) round(min($w, $h) * 0.14));
            $qrX = $w - $padX - $qrSize;
            $qrY = max($cursorY + 12, $bottomLimit - $qrSize);
            $this->drawQr($canvas, $qrPayload, $qrX, $qrY, $qrSize);
            if (! empty($data['qr_label'])) {
                $this->drawText($canvas, (string) $data['qr_label'], $qrX, $qrY + $qrSize + max(14, (int) round(18 * $scale)), max(10, (int) round(15 * $scale)), $mutedColor, false);
            }
        }

        if (! empty($data['cta_text'])) {
            $ctaY = max($cursorY + 20, $bottomLimit - (int) round(54 * $scale));
            $ctaW = ! empty($data['include_qr']) ? (int) round(($w - $padX * 2) * 0.68) : ($w - $padX * 2);
            $ctaH = max(36, (int) round(54 * $scale));
            imagefilledrectangle($canvas, $padX, $ctaY, $padX + $ctaW, $ctaY + $ctaH, $accentColor);
            $this->drawText($canvas, (string) $data['cta_text'], $padX + (int) round(20 * $scale), $ctaY + (int) round($ctaH * 0.64), max(12, (int) round(22 * $scale)), $white, true);
        }

        // Official Footer
        if ($footerH > 0) {
            $footerY = $h - $footerH;
            imagefilledrectangle($canvas, 0, $footerY, $w, $h, $headerColor);
            $contactParts = array_filter([
                config('udd.name'),
                config('udd.city'),
                config('udd.phone') ? 'Telp: '.config('udd.phone') : null,
                config('udd.whatsapp') ? 'WA: '.config('udd.whatsapp') : null,
            ]);
            $this->drawText($canvas, implode('  ·  ', $contactParts), $padX, $footerY + (int) round($footerH * 0.6), max(10, (int) round(16 * $scale)), $white, false);
        }

        return $canvas;
    }

    /**
     * @param  list<array<string, mixed>>  $elements
     */
    protected function drawElements(GdImage $canvas, Publication $publication, array $elements, int $w, int $h, float $scale): void
    {
        $disk = (string) config('publications.media.disk', 'local');

        foreach ($elements as $el) {
            $type = (string) ($el['type'] ?? 'text');
            $x = (int) round(((float) ($el['x_pct'] ?? 10) / 100) * $w);
            $y = (int) round(((float) ($el['y_pct'] ?? 10) / 100) * $h);
            $ew = max(20, (int) round(((float) ($el['w_pct'] ?? 30) / 100) * $w));
            $eh = max(20, (int) round(((float) ($el['h_pct'] ?? 8) / 100) * $h));

            if ($type === 'image' && ! empty($el['asset_id'])) {
                /** @var PublicationAsset|null $asset */
                $asset = $publication->assets()->find((int) $el['asset_id']);
                if ($asset !== null && Storage::disk($disk)->exists($asset->path)) {
                    $raw = Storage::disk($disk)->get($asset->path);
                    $src = $raw !== null ? @imagecreatefromstring($raw) : false;
                    if ($src instanceof GdImage) {
                        imagecopyresampled($canvas, $src, $x, $y, 0, 0, $ew, $eh, imagesx($src), imagesy($src));
                        imagedestroy($src);
                    }
                }
            } elseif ($type === 'badge' || $type === 'shape') {
                $bg = $this->allocHex($canvas, (string) ($el['bg_color'] ?? '#FEE2E2'));
                $fg = $this->allocHex($canvas, (string) ($el['color'] ?? '#991B1B'));
                imagefilledrectangle($canvas, $x, $y, $x + $ew, $y + $eh, $bg);
                if (! empty($el['text'])) {
                    $this->drawText($canvas, (string) $el['text'], $x + (int) round(14 * $scale), $y + (int) round($eh * 0.68), max(11, (int) round(((int) ($el['font_size'] ?? 20)) * $scale)), $fg, true);
                }
            } elseif ($type === 'text' && ! empty($el['text'])) {
                $fg = $this->allocHex($canvas, (string) ($el['color'] ?? '#0F172A'));
                $this->drawWrappedText($canvas, (string) $el['text'], $x, $y, $ew, max(12, (int) round(((int) ($el['font_size'] ?? 22)) * $scale)), $fg, true);
            }
        }
    }

    protected function drawStockWidget(
        GdImage $canvas,
        Publication $publication,
        int $x,
        int $y,
        int $width,
        float $scale,
        int $white,
        int $borderColor,
        int $textColor,
        int $accentColor,
        int $mutedColor,
    ): int {
        $summary = $this->bloodStockProvider->summary();
        $groups = $summary->groups;
        $stored = is_array($publication->stock_snapshot) ? $publication->stock_snapshot : [];

        if ($groups === [] && ! empty($stored['groups'])) {
            $items = $stored['groups'];
            $updatedLabel = (string) ($stored['updated_at_label'] ?? 'Sesuai data tervalidasi');
        } else {
            $items = array_map(fn ($g) => ['blood_group' => $g->bloodGroup, 'total_bags' => $g->totalBags, 'level' => $g->level->label()], $groups);
            $updatedLabel = $summary->updatedAt ? 'Diperbarui '.Format::dateTime($summary->updatedAt) : 'Belum ada data stok tervalidasi';
        }

        if ($items === []) {
            $items = [
                ['blood_group' => 'A', 'total_bags' => 0, 'level' => 'Belum tersedia'],
                ['blood_group' => 'B', 'total_bags' => 0, 'level' => 'Belum tersedia'],
                ['blood_group' => 'O', 'total_bags' => 0, 'level' => 'Belum tersedia'],
                ['blood_group' => 'AB', 'total_bags' => 0, 'level' => 'Belum tersedia'],
            ];
        }

        $gap = (int) round(16 * $scale);
        $cols = count($items);
        $cardW = (int) floor(($width - $gap * ($cols - 1)) / max(1, $cols));
        $cardH = max(95, (int) round(140 * $scale));

        foreach ($items as $idx => $item) {
            $cx = $x + $idx * ($cardW + $gap);
            imagefilledrectangle($canvas, $cx, $y, $cx + $cardW, $y + $cardH, $white);
            imagerectangle($canvas, $cx, $y, $cx + $cardW, $y + $cardH, $borderColor);

            $this->drawText($canvas, 'Gol. '.$item['blood_group'], $cx + (int) round(16 * $scale), $y + (int) round(36 * $scale), max(12, (int) round(22 * $scale)), $accentColor, true);
            $this->drawText($canvas, (string) $item['total_bags'].' Ktg', $cx + (int) round(16 * $scale), $y + (int) round(82 * $scale), max(16, (int) round(34 * $scale)), $textColor, true);
            $this->drawText($canvas, (string) $item['level'], $cx + (int) round(16 * $scale), $y + (int) round(116 * $scale), max(10, (int) round(16 * $scale)), $mutedColor, false);
        }

        $afterY = $y + $cardH + (int) round(24 * $scale);
        $this->drawText($canvas, $updatedLabel.' · Konfirmasi akhir oleh petugas UDD.', $x, $afterY, max(10, (int) round(15 * $scale)), $mutedColor, false);

        return $afterY + (int) round(14 * $scale);
    }

    protected function drawQr(GdImage $canvas, string $payload, int $x, int $y, int $size): void
    {
        $matrix = QrMatrix::matrix($payload);
        $n = count($matrix);
        $quiet = 2;
        $cell = max(1, (int) floor($size / ($n + $quiet * 2)));
        $actualSize = ($n + $quiet * 2) * $cell;

        $white = $this->allocHex($canvas, '#FFFFFF');
        $dark = $this->allocHex($canvas, '#0F172A');
        imagefilledrectangle($canvas, $x, $y, $x + $actualSize, $y + $actualSize, $white);

        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $px = $x + ($c + $quiet) * $cell;
                    $py = $y + ($r + $quiet) * $cell;
                    imagefilledrectangle($canvas, $px, $py, $px + $cell - 1, $py + $cell - 1, $dark);
                }
            }
        }
    }

    protected function resolveQrUrl(string $target, string $customUrl): string
    {
        if ($customUrl !== '') {
            return $customUrl;
        }

        return match ($target) {
            'stock' => route('public.stock'),
            'schedules' => route('public.schedules'),
            'requirements' => route('public.requirements'),
            'request' => route('public.blood-request.create'),
            default => route('home'),
        };
    }

    protected function drawWrappedText(GdImage $canvas, string $text, int $x, int $y, int $maxWidth, int $fontSize, int $color, bool $bold): int
    {
        $font = $this->resolveFont($bold);
        $lineHeight = (int) round($fontSize * 1.38);
        $paragraphs = preg_split('/\r?\n/', $text) ?: [$text];
        $cursorY = $y + $fontSize;

        foreach ($paragraphs as $paragraph) {
            $words = preg_split('/\s+/', trim($paragraph)) ?: [];
            $line = '';

            foreach ($words as $word) {
                $candidate = $line === '' ? $word : "{$line} {$word}";
                if ($this->measureWidth($candidate, $fontSize, $font) > $maxWidth && $line !== '') {
                    $this->drawText($canvas, $line, $x, $cursorY, $fontSize, $color, $bold);
                    $cursorY += $lineHeight;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }

            if ($line !== '') {
                $this->drawText($canvas, $line, $x, $cursorY, $fontSize, $color, $bold);
                $cursorY += $lineHeight;
            }
        }

        return $cursorY;
    }

    protected function drawText(GdImage $canvas, string $text, int $x, int $y, int $fontSize, int $color, bool $bold): void
    {
        $font = $this->resolveFont($bold);

        if ($font !== null) {
            imagettftext($canvas, $fontSize, 0, $x, $y, $color, $font, $text);

            return;
        }

        // Fallback bitmap bila environment tidak memiliki TTF
        imagestring($canvas, 5, $x, max(0, $y - 14), $text, $color);
    }

    protected function measureWidth(string $text, int $fontSize, ?string $font): int
    {
        if ($font !== null) {
            $box = imagettfbbox($fontSize, 0, $font, $text);
            if ($box !== false) {
                return (int) abs($box[2] - $box[0]);
            }
        }

        return mb_strlen($text) * (int) round($fontSize * 0.55);
    }

    protected function resolveFont(bool $bold): ?string
    {
        $candidates = $bold ? [
            'C:\\Windows\\Fonts\\segoeuib.ttf',
            'C:\\Windows\\Fonts\\arialbd.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        ] : [
            'C:\\Windows\\Fonts\\segoeui.ttf',
            'C:\\Windows\\Fonts\\arial.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    protected function allocHex(GdImage $canvas, string $hex): int
    {
        $clean = ltrim($hex, '#');
        if (strlen($clean) === 3) {
            $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
        }

        $r = hexdec(substr($clean, 0, 2) ?: '00');
        $g = hexdec(substr($clean, 2, 2) ?: '00');
        $b = hexdec(substr($clean, 4, 2) ?: '00');

        return (int) imagecolorallocate($canvas, max(0, min(255, (int) $r)), max(0, min(255, (int) $g)), max(0, min(255, (int) $b)));
    }
}
