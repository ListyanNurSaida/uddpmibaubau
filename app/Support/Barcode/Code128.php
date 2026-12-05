<?php

namespace App\Support\Barcode;

use InvalidArgumentException;

/**
 * Pembuat barcode Code 128 (subset B) dalam bentuk SVG tanpa dependensi.
 * Cocok untuk nomor kantong/donasi alfanumerik dan dapat dibaca scanner
 * barcode USB/Bluetooth maupun kamera (BarcodeDetector).
 */
class Code128
{
    /**
     * Lebar bar/spasi bergantian untuk nilai simbol 0–106.
     *
     * @var list<string>
     */
    public const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    protected const START_B = 104;

    protected const STOP = 106;

    /**
     * Nilai simbol termasuk start, checksum, dan stop.
     *
     * @return list<int>
     */
    public static function symbols(string $text): array
    {
        if ($text === '' || ! preg_match('/^[\x20-\x7E]+$/', $text)) {
            throw new InvalidArgumentException('Code 128 subset B hanya mendukung karakter ASCII yang dapat dicetak.');
        }

        $values = array_map(fn (string $char) => ord($char) - 32, str_split($text));
        $checksum = self::START_B;

        foreach ($values as $index => $value) {
            $checksum += $value * ($index + 1);
        }

        return [self::START_B, ...$values, $checksum % 103, self::STOP];
    }

    /**
     * Rangkaian lebar modul (bar, spasi, bar, …) termasuk quiet zone tidak disertakan.
     *
     * @return list<int>
     */
    public static function modules(string $text): array
    {
        $widths = [];

        foreach (self::symbols($text) as $symbol) {
            foreach (str_split(self::PATTERNS[$symbol]) as $width) {
                $widths[] = (int) $width;
            }
        }

        return $widths;
    }

    public static function svg(string $text, int $moduleWidth = 2, int $height = 60, bool $withText = true): string
    {
        $quiet = 10 * $moduleWidth;
        $x = $quiet;
        $bars = '';

        foreach (self::modules($text) as $index => $width) {
            $pixels = $width * $moduleWidth;

            if ($index % 2 === 0) {
                $bars .= sprintf('<rect x="%d" y="0" width="%d" height="%d"/>', $x, $pixels, $height);
            }

            $x += $pixels;
        }

        $totalWidth = $x + $quiet;
        $textHeight = $withText ? 18 : 0;
        $label = $withText
            ? sprintf('<text x="%d" y="%d" font-family="monospace" font-size="14" text-anchor="middle">%s</text>', $totalWidth / 2, $height + 15, htmlspecialchars($text, ENT_XML1))
            : '';

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d"><rect width="100%%" height="100%%" fill="#fff"/><g fill="#000">%3$s</g>%4$s</svg>',
            $totalWidth,
            $height + $textHeight,
            $bars,
            $label,
        );
    }

    public static function dataUri(string $text, int $moduleWidth = 2, int $height = 60, bool $withText = true): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($text, $moduleWidth, $height, $withText));
    }
}
