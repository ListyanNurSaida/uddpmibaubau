<?php

use App\Models\Donation;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

test('numbers follow the configured format and reset per period', function () {
    config(['donor.numbering.donation' => 'DN{YY}{MM}{DD}{SEQ:4}']);
    $generator = app(NumberGenerator::class);
    $day = Carbon::parse('2026-11-28 09:00');

    expect($generator->next('donation', $day))->toBe('DN2611280001')
        ->and($generator->next('donation', $day))->toBe('DN2611280002')
        ->and($generator->next('donation', $day->copy()->addDay()))->toBe('DN2611290001')
        ->and($generator->preview('donation', $day))->toBe('DN2611280003');
});

test('generated bag numbers are unique across many calls', function () {
    config(['donor.numbering.bag' => 'KB{YY}{SEQ:7}']);
    $generator = app(NumberGenerator::class);

    $numbers = collect(range(1, 300))->map(fn () => $generator->next('bag'));

    expect($numbers->unique())->toHaveCount(300);
});

test('generator skips numbers already used after a format change', function () {
    config(['donor.numbering.bag' => 'KB{SEQ:3}']);
    Donation::factory()->create(['bag_number' => 'KB001']);
    Donation::factory()->create(['bag_number' => 'KB002']);

    $number = app(NumberGenerator::class)->next('bag', taken: fn (string $value) => Donation::query()->where('bag_number', $value)->exists());

    expect($number)->toBe('KB003');
});

test('format without a sequence token is rejected', function () {
    config(['donor.numbering.bag' => 'KB{YY}']);

    app(NumberGenerator::class)->next('bag');
})->throws(InvalidArgumentException::class);

test('the database refuses duplicate bag numbers', function () {
    Donation::factory()->create(['bag_number' => 'KB123456']);

    Donation::factory()->create(['bag_number' => 'KB123456']);
})->throws(UniqueConstraintViolationException::class);
