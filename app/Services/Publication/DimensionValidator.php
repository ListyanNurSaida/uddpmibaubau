<?php

namespace App\Services\Publication;

use Illuminate\Validation\ValidationException;

/**
 * Validasi dimensi kanvas (px) dan rasio aspek agar hasil desain maupun ekspor
 * tetap terbaca dan mengikuti batas aman platform (PRD 13.1).
 */
class DimensionValidator
{
    /**
     * @return array{preset_key: string, width_px: int, height_px: int, aspect_ratio: string}
     */
    public function resolve(string $presetKey, ?int $customWidth = null, ?int $customHeight = null): array
    {
        $presets = config('publications.presets', []);

        if (! array_key_exists($presetKey, $presets)) {
            throw ValidationException::withMessages(['preset_key' => 'Preset ukuran tidak valid.']);
        }

        if ($presetKey !== 'custom') {
            $preset = $presets[$presetKey];

            return [
                'preset_key' => $presetKey,
                'width_px' => (int) $preset['width_px'],
                'height_px' => (int) $preset['height_px'],
                'aspect_ratio' => (string) $preset['aspect_ratio'],
            ];
        }

        $minPx = (int) config('publications.dimensions.min_px', 320);
        $maxPx = (int) config('publications.dimensions.max_px', 4096);
        $minRatio = (float) config('publications.dimensions.min_ratio', 0.25);
        $maxRatio = (float) config('publications.dimensions.max_ratio', 4.0);

        $width = (int) $customWidth;
        $height = (int) $customHeight;

        if ($width < $minPx || $width > $maxPx) {
            throw ValidationException::withMessages(['width_px' => "Lebar kanvas kustom harus antara {$minPx} dan {$maxPx} px."]);
        }

        if ($height < $minPx || $height > $maxPx) {
            throw ValidationException::withMessages(['height_px' => "Tinggi kanvas kustom harus antara {$minPx} dan {$maxPx} px."]);
        }

        $ratio = $width / $height;

        if ($ratio < $minRatio || $ratio > $maxRatio) {
            throw ValidationException::withMessages([
                'width_px' => "Rasio aspek kanvas harus antara {$minRatio}:1 hingga {$maxRatio}:1 agar materi tetap terbaca.",
            ]);
        }

        return [
            'preset_key' => 'custom',
            'width_px' => $width,
            'height_px' => $height,
            'aspect_ratio' => $this->formatRatio($width, $height),
        ];
    }

    public function formatRatio(int $width, int $height): string
    {
        $divisor = $this->gcd($width, $height);
        $w = (int) ($width / $divisor);
        $h = (int) ($height / $divisor);

        if ($w <= 20 && $h <= 20) {
            return "{$w}:{$h}";
        }

        return $width >= $height
            ? number_format($width / $height, 2, '.', '').':1'
            : '1:'.number_format($height / $width, 2, '.', '');
    }

    protected function gcd(int $a, int $b): int
    {
        return $b === 0 ? $a : $this->gcd($b, $a % $b);
    }
}
