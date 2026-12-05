<?php

use App\Support\Barcode\Code128;

test('every code 128 pattern has the correct module width', function () {
    expect(Code128::PATTERNS)->toHaveCount(107);

    foreach (Code128::PATTERNS as $index => $pattern) {
        expect(array_sum(str_split($pattern)))->toBe($index === 106 ? 13 : 11);
    }

    expect(array_unique(Code128::PATTERNS))->toHaveCount(107);
});

test('checksum follows the code 128 subset B algorithm', function () {
    // 104 + P(48)·1 + J(42)·2 + J(42)·3 + 1(17)·4 + 2(18)·5 + 3(19)·6 + C(35)·7 = 879; 879 mod 103 = 55.
    $symbols = Code128::symbols('PJJ123C');

    expect($symbols[0])->toBe(104)
        ->and($symbols[count($symbols) - 2])->toBe(55)
        ->and(end($symbols))->toBe(106);
});

test('svg output escapes text and rejects non printable input', function () {
    expect(Code128::svg('KB<1>'))->toContain('KB&lt;1&gt;')->toStartWith('<svg');

    Code128::svg("KB\n1");
})->throws(InvalidArgumentException::class);
