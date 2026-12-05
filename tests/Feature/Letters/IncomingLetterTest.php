<?php

use App\Models\IncomingLetter;
use App\Models\LetterDisposition;
use App\Models\ReferenceItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->clerk = User::factory()->withPermissions('incoming-letters.view', 'incoming-letters.create', 'incoming-letters.update', 'incoming-letters.export')->create();
    $this->head = User::factory()->withPermissions('incoming-letters.view', 'letter-dispositions.create')->create();
    $this->staff = User::factory()->create();
});

function incomingPayload(array $overrides = []): array
{
    return [
        'received_at' => now()->subHour()->format('Y-m-d H:i'), 'original_number' => '045/RSUD/XI/2026', 'original_date' => now()->subDays(2)->toDateString(),
        'sender' => 'RSUD Kota Baubau', 'subject' => 'Undangan rapat koordinasi', 'urgency' => 'urgent', 'confidentiality' => 'normal', 'channel' => 'physical',
        ...$overrides,
    ];
}

test('incoming letters get an internal agenda number and keep the sender number', function () {
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), [...incomingPayload(), 'files' => [UploadedFile::fake()->create('surat.pdf', 120, 'application/pdf')]])
        ->assertSessionHasNoErrors();

    $letter = IncomingLetter::query()->firstOrFail();
    expect($letter->agenda_number)->toBe('IN/'.now()->year.'/00001')
        ->and($letter->original_number)->toBe('045/RSUD/XI/2026')
        ->and($letter->status)->toBe('registered')
        ->and($letter->files()->count())->toBe(1)
        ->and($letter->events()->value('event'))->toBe('registered');
});

test('disposition flow reaches recipients and completes', function () {
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload());
    $letter = IncomingLetter::query()->firstOrFail();

    $this->actingAs($this->clerk)->post(route('letters.incoming.submit', $letter))->assertSessionHasNoErrors();
    $this->actingAs($this->staff)->post(route('letters.incoming.dispose', $letter), ['recipient_ids' => [$this->clerk->id], 'instruction' => 'x', 'priority' => 'normal'])->assertForbidden();
    $this->actingAs($this->head)->post(route('letters.incoming.dispose', $letter), [
        'recipient_ids' => [$this->staff->id], 'instruction' => 'Hadiri dan laporkan hasilnya', 'priority' => 'urgent', 'due_date' => now()->addDays(2)->toDateString(),
    ])->assertSessionHasNoErrors();

    $disposition = LetterDisposition::query()->firstOrFail();
    expect($letter->fresh()->status)->toBe('disposed')
        ->and($this->staff->notifications()->first()->data['body'])->toContain($letter->agenda_number)->not->toContain('rapat');

    // Penerima disposisi dapat membuka surat meski tanpa permission surat masuk.
    $this->actingAs($this->staff)->get(route('letters.dispositions.index'))->assertOk();
    $this->actingAs($this->staff)->post(route('letters.dispositions.respond', $disposition), ['status' => 'done'])->assertSessionHasErrors('response');
    $this->actingAs($this->staff)->post(route('letters.dispositions.respond', $disposition), ['status' => 'in_progress', 'response' => 'Sedang disiapkan'])->assertSessionHasNoErrors();
    expect($letter->fresh()->status)->toBe('in_progress');

    $this->actingAs($this->clerk)->post(route('letters.dispositions.respond', $disposition), ['status' => 'done', 'response' => 'x'])->assertNotFound();
    $this->actingAs($this->staff)->post(route('letters.dispositions.respond', $disposition), ['status' => 'done', 'response' => 'Sudah hadir, notulen terlampir'])->assertSessionHasNoErrors();

    $this->actingAs($this->clerk)->post(route('letters.incoming.close', $letter), ['reason' => 'Ditindaklanjuti'])->assertSessionHasNoErrors();
    $this->actingAs($this->clerk)->post(route('letters.incoming.archive', $letter))->assertSessionHasNoErrors();
    $this->actingAs($this->clerk)->put(route('letters.incoming.update', $letter), incomingPayload())->assertSessionHasErrors('letter');

    expect($letter->fresh()->status)->toBe('archived')
        ->and($letter->events()->pluck('event')->all())->toBe(['registered', 'submitted', 'disposed', 'disposition_progress', 'disposition_done', 'completed', 'archived']);
});

test('recipients can forward their own disposition only', function () {
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload());
    $letter = IncomingLetter::query()->firstOrFail();
    $this->actingAs($this->head)->post(route('letters.incoming.dispose', $letter), ['recipient_ids' => [$this->staff->id], 'instruction' => 'Tindak lanjuti', 'priority' => 'normal']);
    $disposition = LetterDisposition::query()->firstOrFail();
    $other = User::factory()->create();

    $this->actingAs($other)->post(route('letters.incoming.dispose', $letter), ['parent_id' => $disposition->id, 'recipient_ids' => [$this->clerk->id], 'instruction' => 'x', 'priority' => 'normal'])->assertForbidden();
    $this->actingAs($this->staff)->post(route('letters.incoming.dispose', $letter), ['parent_id' => $disposition->id, 'recipient_ids' => [$other->id], 'instruction' => 'Siapkan bahan', 'priority' => 'normal'])->assertSessionHasNoErrors();

    expect(LetterDisposition::query()->where('parent_id', $disposition->id)->value('to_user_id'))->toBe($other->id);
});

test('secret letters are hidden from staff without the confidential permission', function () {
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload(['subject' => 'Rahasia kepegawaian', 'confidentiality' => 'secret']));
    $restricted = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'KPG', 'name' => 'Kepegawaian', 'attributes' => ['restricted' => 'yes']]);
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload(['subject' => 'Teguran', 'category_id' => $restricted->id]));
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload(['subject' => 'Surat biasa']));
    [$secret, $limited] = IncomingLetter::query()->orderBy('id')->take(2)->get();

    $viewer = User::factory()->withPermissions('incoming-letters.view')->create();
    $this->actingAs($viewer)->get(route('letters.incoming.show', $secret))->assertNotFound();
    $this->actingAs($viewer)->get(route('letters.incoming.show', $limited))->assertNotFound();
    $this->actingAs($viewer)->get(route('letters.incoming.export'))->assertForbidden();

    $confidential = User::factory()->withPermissions('incoming-letters.view', 'confidential-letters.view')->create();
    $this->actingAs($confidential)->get(route('letters.incoming.show', $secret))->assertOk();

    $file = $secret->files()->first();
    expect(IncomingLetter::query()->visibleTo($viewer)->pluck('subject')->all())->toBe(['Surat biasa']);
});

test('register export follows filters and permissions', function () {
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload(['sender' => 'Dinas Kesehatan']));
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload(['sender' => 'Polres']));

    $csv = $this->actingAs($this->clerk)->get(route('letters.incoming.export', ['search' => 'Kesehatan']))->streamedContent();

    expect($csv)->toContain('Dinas Kesehatan')->not->toContain('Polres');
});

test('disposition reminders are sent once a day for due and overdue items', function () {
    $this->actingAs($this->clerk)->post(route('letters.incoming.store'), incomingPayload());
    $letter = IncomingLetter::query()->firstOrFail();
    $this->actingAs($this->head)->post(route('letters.incoming.dispose', $letter), ['recipient_ids' => [$this->staff->id], 'instruction' => 'Segera', 'priority' => 'urgent', 'due_date' => today()->toDateString()]);
    LetterDisposition::query()->update(['due_date' => today()->subDay()]);

    $this->artisan('letters:remind-dispositions')->assertSuccessful();
    $this->artisan('letters:remind-dispositions')->assertSuccessful();

    expect($this->staff->notifications()->count())->toBe(2)
        ->and($this->staff->notifications()->get()->pluck('data.title')->all())->toContain('Disposisi melewati tenggat');
});
