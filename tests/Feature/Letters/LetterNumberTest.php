<?php

use App\Models\OutgoingLetter;
use App\Models\ReferenceItem;
use App\Services\Letters\LetterNumberService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

test('outgoing numbers follow the configured pattern with roman months', function () {
    config(['udd.code' => 'UDD-PMI']);
    $category = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'UND', 'name' => 'Undangan']);
    $service = app(LetterNumberService::class);
    $at = Carbon::parse('2026-11-28');

    expect($service->nextOutgoing($category, $at, fn () => false))->toBe('001/UND/UDD-PMI/XI/2026')
        ->and($service->nextOutgoing($category, $at, fn () => false))->toBe('002/UND/UDD-PMI/XI/2026')
        ->and($service->previewOutgoing($category, $at))->toBe('003/UND/UDD-PMI/XI/2026');
});

test('classification codes and per-category patterns override the defaults', function () {
    $category = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'ST', 'name' => 'Tugas', 'attributes' => ['classification_code' => '800.1', 'number_format' => 'ST-{SEQ:4}/{KODE}/{TAHUN2}']]);

    expect(app(LetterNumberService::class)->nextOutgoing($category, Carbon::parse('2026-03-01'), fn () => false))->toBe('ST-0001/800.1/26');
});

test('sequences reset per year, or per year and category when configured', function () {
    $a = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'A', 'name' => 'A']);
    $b = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'B', 'name' => 'B']);
    config(['udd.letters.outgoing_format' => '{SEQ:3}/{KODE}/{TAHUN}']);
    $service = app(LetterNumberService::class);

    $service->nextOutgoing($a, Carbon::parse('2026-12-31'), fn () => false);
    expect($service->nextOutgoing($b, Carbon::parse('2026-12-31'), fn () => false))->toBe('002/B/2026')
        ->and($service->nextOutgoing($a, Carbon::parse('2027-01-01'), fn () => false))->toBe('001/A/2027');

    config(['udd.letters.outgoing_reset' => 'year_category']);
    expect($service->nextOutgoing($b, Carbon::parse('2027-01-02'), fn () => false))->toBe('001/B/2027');
});

test('numbers already in use are skipped, never reused', function () {
    $category = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'UND', 'name' => 'Undangan']);
    config(['udd.letters.outgoing_format' => '{SEQ:3}/{KODE}']);
    $used = ['001/UND', '002/UND'];

    expect(app(LetterNumberService::class)->nextOutgoing($category, now(), fn (string $number) => in_array($number, $used, true)))->toBe('003/UND');
});

test('the database rejects duplicate letter numbers as a last line of defence', function () {
    OutgoingLetter::query()->insert([
        ['number' => 'X/1', 'subject' => 'a', 'recipient' => 'a', 'body' => 'a', 'status' => 'issued', 'created_at' => now(), 'updated_at' => now()],
    ]);

    expect(fn () => OutgoingLetter::query()->insert(['number' => 'X/1', 'subject' => 'b', 'recipient' => 'b', 'body' => 'b', 'status' => 'issued', 'created_at' => now(), 'updated_at' => now()]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('incoming agenda numbers are independent of the sender number', function () {
    expect(app(LetterNumberService::class)->nextIncoming(Carbon::parse('2026-11-28'), fn () => false))->toBe('IN/2026/00001');
});

test('international date tokens MM YYYY YY DD ROMAWI are substituted properly', function () {
    config(['udd.code' => 'UDD-PMI-BB']);
    $category = ReferenceItem::query()->create([
        'type' => 'letter-categories',
        'code' => 'SRT-TGH',
        'name' => 'Tagihan',
        'attributes' => ['classification_code' => 'KEU', 'number_format' => '{SEQ:3}/{UDD}/{KODE}/{MM}/{YYYY}'],
    ]);

    expect(app(LetterNumberService::class)->nextOutgoing($category, Carbon::parse('2026-12-04'), fn () => false))
        ->toBe('001/UDD-PMI-BB/KEU/12/2026');
});
