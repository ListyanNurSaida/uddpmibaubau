<?php

use App\Services\Messaging\PhoneNumber;
use App\Services\Publication\DimensionValidator;
use App\Services\Reporting\TabularPdfWriter;
use App\Services\Reporting\XlsxWriter;
use App\Support\Barcode\QrMatrix;
use App\Support\Geo;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

test('geo distance calculates haversine meters accurately', function () {
    $zero = Geo::distanceMeters(-5.4667, 122.6333, -5.4667, 122.6333);
    $around111m = Geo::distanceMeters(-5.4667, 122.6333, -5.4657, 122.6333);

    expect($zero)->toBe(0.0)
        ->and($around111m)->toBeGreaterThan(100.0)->toBeLessThan(125.0);
});

test('phone number normalizes Indonesian formats and masks digits cleanly', function () {
    expect(PhoneNumber::international('0812-3456-7890'))->toBe('6281234567890')
        ->and(PhoneNumber::international('+62 812 3456 7890'))->toBe('6281234567890')
        ->and(PhoneNumber::international('81234567890'))->toBe('6281234567890')
        ->and(PhoneNumber::international('123'))->toBeNull()
        ->and(PhoneNumber::mask('6281234567890'))->toBe('+62 •••• •••• 7890')
        ->and(PhoneNumber::mask('123'))->toBe('••••');
});

test('dimension validator enforces preset bounds and aspect ratio limits', function () {
    $validator = new DimensionValidator;

    $square = $validator->resolve('instagram_square');
    expect($square['width_px'])->toBe(1080)
        ->and($square['height_px'])->toBe(1080);

    $custom = $validator->resolve('custom', 1200, 800);
    expect($custom['width_px'])->toBe(1200)
        ->and($custom['height_px'])->toBe(800);

    expect(fn () => $validator->resolve('preset_tidak_ada'))->toThrow(ValidationException::class);
    expect(fn () => $validator->resolve('custom', 100, 100))->toThrow(ValidationException::class);
    expect(fn () => $validator->resolve('custom', 4000, 400))->toThrow(ValidationException::class);
});

test('qr matrix and reporting writers generate valid binary signatures', function () {
    $matrix = QrMatrix::matrix('https://uddpmi.baubau.test/stok-darah');
    expect(count($matrix))->toBeGreaterThanOrEqual(21)
        ->and(QrMatrix::dataUri('UDD-PMI-01'))->toStartWith('data:image/svg+xml')
        ->and(QrMatrix::svg('UDD-PMI-01'))->toContain('<svg');

    $xlsx = (new XlsxWriter)->build('Laporan Uji', ['Kolom A', 'Kolom B'], [['Nilai 1', 42]], ['Filter: Semua']);
    expect(substr($xlsx, 0, 2))->toBe('PK');

    $pdf = (new TabularPdfWriter)->build('Laporan Uji', ['Kolom A', 'Kolom B'], [['Nilai 1', 42]], ['Filter: Semua']);
    expect(str_starts_with($pdf, '%PDF-1.4'))->toBeTrue()
        ->and(str_contains($pdf, '%%EOF'))->toBeTrue();
});
