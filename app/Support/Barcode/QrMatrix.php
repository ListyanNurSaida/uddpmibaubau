<?php

namespace App\Support\Barcode;

use InvalidArgumentException;

/**
 * Pembuat QR Code Model 2 (Versi 1–5, ECC Level L, mode Byte) tanpa dependensi.
 * Menghasilkan matriks modul biner, SVG, maupun data URI untuk preview dan ekspor.
 */
class QrMatrix
{
    /**
     * Kapasitas byte maksimum dan jumlah EC codewords per versi (ECC L, 1 blok).
     *
     * @var array<int, array{size: int, data_cw: int, ec_cw: int, align: list<int>}>
     */
    protected const VERSIONS = [
        1 => ['size' => 21, 'data_cw' => 19, 'ec_cw' => 7, 'align' => []],
        2 => ['size' => 25, 'data_cw' => 34, 'ec_cw' => 10, 'align' => [6, 18]],
        3 => ['size' => 29, 'data_cw' => 55, 'ec_cw' => 15, 'align' => [6, 22]],
        4 => ['size' => 33, 'data_cw' => 80, 'ec_cw' => 20, 'align' => [6, 26]],
        5 => ['size' => 37, 'data_cw' => 108, 'ec_cw' => 26, 'align' => [6, 30]],
    ];

    /**
     * Format info 15-bit untuk ECC Level L (01) dan mask 0..7 per ISO/IEC 18004.
     *
     * @var list<int>
     */
    protected const FORMAT_INFO_L = [
        0x77C4, 0x72F3, 0x7DAA, 0x789D,
        0x662F, 0x6318, 0x6C41, 0x6976,
    ];

    /**
     * @return list<list<int>> Matriks NxN bernilai 0 (putih) atau 1 (hitam)
     */
    public static function matrix(string $payload): array
    {
        if ($payload === '') {
            throw new InvalidArgumentException('Teks QR Code tidak boleh kosong.');
        }

        $bytes = array_values(unpack('C*', $payload) ?: []);
        $len = count($bytes);
        $version = self::pickVersion($len);
        $spec = self::VERSIONS[$version];
        $size = $spec['size'];

        $codewords = self::encodeDataCodewords($bytes, $spec['data_cw']);
        $ec = self::reedSolomon($codewords, $spec['ec_cw']);
        $allBits = self::toBits([...$codewords, ...$ec]);

        $grid = array_fill(0, $size, array_fill(0, $size, 0));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFinder($grid, $reserved, 0, 0);
        self::placeFinder($grid, $reserved, $size - 7, 0);
        self::placeFinder($grid, $reserved, 0, $size - 7);
        self::placeSeparators($reserved, $size);
        self::placeTiming($grid, $reserved, $size);

        if ($spec['align'] !== []) {
            self::placeAlignment($grid, $reserved, $spec['align'][1], $spec['align'][1]);
        }

        // Dark module & reserve format info areas
        $grid[4 * $version + 9][8] = 1;
        $reserved[4 * $version + 9][8] = true;
        self::reserveFormatInfo($reserved, $size);

        self::placeDataBits($grid, $reserved, $allBits, $size);

        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestGrid = $grid;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($grid, $reserved, $size, $mask);
            self::writeFormatInfo($candidate, $size, self::FORMAT_INFO_L[$mask]);
            $score = self::penalty($candidate, $size);

            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestGrid = $candidate;
            }
        }

        unset($bestMask);

        return $bestGrid;
    }

    public static function svg(string $payload, int $modulePx = 4, int $quiet = 2): string
    {
        $matrix = self::matrix($payload);
        $n = count($matrix);
        $total = ($n + $quiet * 2) * $modulePx;
        $rects = '';

        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $rects .= sprintf('<rect x="%d" y="%d" width="%d" height="%d"/>', ($x + $quiet) * $modulePx, ($y + $quiet) * $modulePx, $modulePx, $modulePx);
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 %1$d %1$d"><rect width="100%%" height="100%%" fill="#fff"/><g fill="#0f172a">%2$s</g></svg>',
            $total,
            $rects,
        );
    }

    public static function dataUri(string $payload, int $modulePx = 4, int $quiet = 2): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($payload, $modulePx, $quiet));
    }

    protected static function pickVersion(int $byteLength): int
    {
        foreach (self::VERSIONS as $version => $spec) {
            // Byte mode overhead: 4 bit mode + 8 bit count + terminator
            if (($byteLength + 2) <= $spec['data_cw']) {
                return $version;
            }
        }

        throw new InvalidArgumentException('Teks QR Code terlalu panjang (maksimal 106 byte).');
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    protected static function encodeDataCodewords(array $bytes, int $capacity): array
    {
        $bits = [];
        self::pushBits($bits, 0b0100, 4); // Byte mode
        self::pushBits($bits, count($bytes), 8);

        foreach ($bytes as $b) {
            self::pushBits($bits, $b, 8);
        }

        $maxBits = $capacity * 8;
        $terminator = min(4, $maxBits - count($bits));
        self::pushBits($bits, 0, $terminator);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $codewords[] = $val;
        }

        $pads = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $capacity) {
            $codewords[] = $pads[$padIdx % 2];
            $padIdx++;
        }

        return $codewords;
    }

    /**
     * @param  list<int>  $bits
     */
    protected static function pushBits(array &$bits, int $value, int $count): void
    {
        for ($i = $count - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * @param  list<int>  $codewords
     * @return list<int>
     */
    protected static function toBits(array $codewords): array
    {
        $bits = [];
        foreach ($codewords as $cw) {
            self::pushBits($bits, $cw, 8);
        }

        return $bits;
    }

    /**
     * @param  list<int>  $data
     * @return list<int>
     */
    protected static function reedSolomon(array $data, int $ecCount): array
    {
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $gen = self::polyMul($gen, [1, self::gfPow($i)]);
        }

        $msg = [...$data, ...array_fill(0, $ecCount, 0)];
        $len = count($data);

        for ($i = 0; $i < $len; $i++) {
            $coef = $msg[$i];
            if ($coef !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $msg[$i + $j] ^= self::gfMul($gen[$j], $coef);
                }
            }
        }

        return array_slice($msg, $len);
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     * @return list<int>
     */
    protected static function polyMul(array $a, array $b): array
    {
        $res = array_fill(0, count($a) + count($b) - 1, 0);
        foreach ($a as $i => $va) {
            foreach ($b as $j => $vb) {
                $res[$i + $j] ^= self::gfMul($va, $vb);
            }
        }

        return $res;
    }

    protected static function gfPow(int $exp): int
    {
        $val = 1;
        for ($i = 0; $i < $exp; $i++) {
            $val <<= 1;
            if ($val & 0x100) {
                $val ^= 0x11D;
            }
        }

        return $val;
    }

    protected static function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if ($b & 1) {
                $res ^= $a;
            }
            $hi = $a & 0x80;
            $a = ($a << 1) & 0xFF;
            if ($hi) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }

        return $res;
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<bool>>  $reserved
     */
    protected static function placeFinder(array &$grid, array &$reserved, int $row, int $col): void
    {
        for ($r = 0; $r < 7; $r++) {
            for ($c = 0; $c < 7; $c++) {
                $isDark = ($r === 0 || $r === 6 || $c === 0 || $c === 6) || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4);
                $grid[$row + $r][$col + $c] = $isDark ? 1 : 0;
                $reserved[$row + $r][$col + $c] = true;
            }
        }
    }

    /**
     * @param  list<list<bool>>  $reserved
     */
    protected static function placeSeparators(array &$reserved, int $size): void
    {
        for ($i = 0; $i < 8; $i++) {
            $reserved[7][$i] = true;
            $reserved[$i][7] = true;
            $reserved[7][$size - 1 - $i] = true;
            $reserved[$i][$size - 8] = true;
            $reserved[$size - 8][$i] = true;
            $reserved[$size - 1 - $i][7] = true;
        }
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<bool>>  $reserved
     */
    protected static function placeTiming(array &$grid, array &$reserved, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = $i % 2 === 0 ? 1 : 0;
            $grid[6][$i] = $bit;
            $reserved[6][$i] = true;
            $grid[$i][6] = $bit;
            $reserved[$i][6] = true;
        }
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<bool>>  $reserved
     */
    protected static function placeAlignment(array &$grid, array &$reserved, int $centerR, int $centerC): void
    {
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $isDark = max(abs($r), abs($c)) !== 1;
                $grid[$centerR + $r][$centerC + $c] = $isDark ? 1 : 0;
                $reserved[$centerR + $r][$centerC + $c] = true;
            }
        }
    }

    /**
     * @param  list<list<bool>>  $reserved
     */
    protected static function reserveFormatInfo(array &$reserved, int $size): void
    {
        for ($i = 0; $i < 9; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i] = true;
            $reserved[$size - 1 - $i][8] = true;
        }
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<bool>>  $reserved
     * @param  list<int>  $bits
     */
    protected static function placeDataBits(array &$grid, array $reserved, array $bits, int $size): void
    {
        $bitIdx = 0;
        $totalBits = count($bits);
        $upward = true;

        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }

            for ($i = 0; $i < $size; $i++) {
                $row = $upward ? ($size - 1 - $i) : $i;

                for ($offset = 0; $offset < 2; $offset++) {
                    $c = $col - $offset;
                    if (! $reserved[$row][$c]) {
                        $grid[$row][$c] = $bitIdx < $totalBits ? $bits[$bitIdx++] : 0;
                    }
                }
            }

            $upward = ! $upward;
        }
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<bool>>  $reserved
     * @return list<list<int>>
     */
    protected static function applyMask(array $grid, array $reserved, int $size, int $mask): array
    {
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($reserved[$r][$c]) {
                    continue;
                }

                $invert = match ($mask) {
                    0 => ($r + $c) % 2 === 0,
                    1 => $r % 2 === 0,
                    2 => $c % 3 === 0,
                    3 => ($r + $c) % 3 === 0,
                    4 => ((int) floor($r / 2) + (int) floor($c / 3)) % 2 === 0,
                    5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
                    6 => ((($r * $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                    7 => ((($r + $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                    default => false,
                };

                if ($invert) {
                    $grid[$r][$c] ^= 1;
                }
            }
        }

        return $grid;
    }

    /**
     * @param  list<list<int>>  $grid
     */
    protected static function writeFormatInfo(array &$grid, int $size, int $format): void
    {
        $coords1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];

        for ($i = 0; $i < 15; $i++) {
            $bit = ($format >> (14 - $i)) & 1;
            [$r1, $c1] = $coords1[$i];
            $grid[$r1][$c1] = $bit;

            if ($i < 8) {
                $grid[8][$size - 1 - $i] = $bit;
            } else {
                $grid[$size - 15 + $i][8] = $bit;
            }
        }
    }

    /**
     * @param  list<list<int>>  $grid
     */
    protected static function penalty(array $grid, int $size): int
    {
        $score = 0;

        for ($r = 0; $r < $size; $r++) {
            $run = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($grid[$r][$c] === $grid[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += $run - 2;
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += $run - 2;
            }
        }

        for ($c = 0; $c < $size; $c++) {
            $run = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($grid[$r][$c] === $grid[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += $run - 2;
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += $run - 2;
            }
        }

        return $score;
    }
}
