<?php

use App\Support\Format;
use Illuminate\Support\Carbon;

test('dates are displayed in indonesian with the application timezone', function () {
    config(['app.timezone' => 'Asia/Makassar']);

    $value = Carbon::parse('2026-11-27 09:00:00', 'UTC');

    expect(Format::date($value))->toBe('27 Nov 2026')
        ->and(Format::dateTime($value))->toBe('27 Nov 2026, 17:00 WITA')
        ->and(Format::date(null))->toBe('-');
});

test('numbers and currency use indonesian separators', function () {
    expect(Format::number(1250000))->toBe('1.250.000')
        ->and(Format::number(12.5, 1))->toBe('12,5')
        ->and(Format::currency(1250000))->toBe('Rp 1.250.000');
});
