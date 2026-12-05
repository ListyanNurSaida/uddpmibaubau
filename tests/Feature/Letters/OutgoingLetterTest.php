<?php

use App\Models\OutgoingLetter;
use App\Models\ReferenceItem;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['udd.code' => 'UDD-PMI']);
    $this->category = ReferenceItem::query()->create(['type' => 'letter-categories', 'code' => 'UND', 'name' => 'Undangan']);
    $this->signatory = Signatory::factory()->create(['document_types' => ['letter'], 'is_active' => true]);
    $this->author = User::factory()->withPermissions('outgoing-letters.create')->create();
    $this->clerk = User::factory()->withPermissions('outgoing-letters.view', 'outgoing-letters.create', 'outgoing-letters.update', 'outgoing-letters.print', 'outgoing-letters.void', 'outgoing-letters.export')->create();
    $this->head = User::factory()->withPermissions('outgoing-letters.view', 'outgoing-letters.approve', 'outgoing-letters.print')->create();
});

function outgoingPayload(array $overrides = []): array
{
    return [
        'category_id' => test()->category->id, 'subject' => 'Undangan donor darah', 'recipient' => 'Kepala Dinas Pendidikan',
        'body' => "Dengan hormat,\n\nKami mengundang...", 'confidentiality' => 'normal', 'signatory_id' => test()->signatory->id, ...$overrides,
    ];
}

function issuedLetter(): OutgoingLetter
{
    test()->actingAs(test()->author)->post(route('letters.outgoing.store'), outgoingPayload());
    $letter = OutgoingLetter::query()->latest('id')->firstOrFail();
    test()->actingAs(test()->author)->post(route('letters.outgoing.submit', $letter));
    test()->actingAs(test()->head)->post(route('letters.outgoing.approve', $letter));

    return $letter->fresh();
}

test('drafts have no number and every save keeps a version', function () {
    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload())->assertSessionHasNoErrors();
    $letter = OutgoingLetter::query()->firstOrFail();
    $this->actingAs($this->author)->put(route('letters.outgoing.update', $letter), outgoingPayload(['subject' => 'Undangan donor darah sukarela']))->assertSessionHasNoErrors();

    expect($letter->fresh()->number)->toBeNull()
        ->and($letter->fresh()->version)->toBe(2)
        ->and($letter->versions()->pluck('version')->all())->toBe([1, 2])
        ->and($letter->versions()->first()->snapshot['subject'])->toBe('Undangan donor darah');
});

test('approval by another official issues the final number atomically and freezes the content', function () {
    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload());
    $letter = OutgoingLetter::query()->firstOrFail();
    $this->actingAs($this->author)->post(route('letters.outgoing.submit', $letter))->assertSessionHasNoErrors();

    $selfApprover = User::factory()->withPermissions('outgoing-letters.create', 'outgoing-letters.approve', 'outgoing-letters.view')->create();
    $this->actingAs($selfApprover)->post(route('letters.outgoing.store'), outgoingPayload());
    $own = OutgoingLetter::query()->latest('id')->first();
    $this->actingAs($selfApprover)->post(route('letters.outgoing.submit', $own));
    $this->actingAs($selfApprover)->post(route('letters.outgoing.approve', $own))->assertSessionHasErrors('letter');

    $this->actingAs($this->head)->post(route('letters.outgoing.approve', $letter), ['note' => 'Setuju'])->assertSessionHasNoErrors();
    $letter->refresh();

    expect($letter->status)->toBe('issued')
        ->and($letter->number)->toBe('001/UND/UDD-PMI/'.['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][now()->month - 1].'/'.now()->year)
        ->and($letter->final_snapshot['subject'])->toBe('Undangan donor darah')
        ->and($letter->content_hash)->toHaveLength(64)
        ->and($own->fresh()->number)->toBeNull();

    $this->actingAs($this->clerk)->put(route('letters.outgoing.update', $letter), outgoingPayload(['subject' => 'Ubah']))->assertSessionHasErrors('letter');
    expect(fn () => $letter->update(['subject' => 'Diubah langsung']))->toThrow(LogicException::class);
});

test('returned drafts go back to the author with a note', function () {
    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload());
    $letter = OutgoingLetter::query()->firstOrFail();
    $this->actingAs($this->author)->post(route('letters.outgoing.submit', $letter));

    $this->actingAs($this->head)->post(route('letters.outgoing.return', $letter), ['reason' => 'Perbaiki dasar surat'])->assertSessionHasNoErrors();

    expect($letter->fresh()->status)->toBe('draft')->and($letter->reviews()->first()->note)->toBe('Perbaiki dasar surat');
});

test('a signatory is required before issuing', function () {
    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload(['signatory_id' => null]));
    $letter = OutgoingLetter::query()->firstOrFail();
    $this->actingAs($this->author)->post(route('letters.outgoing.submit', $letter));

    $this->actingAs($this->head)->post(route('letters.outgoing.approve', $letter))->assertSessionHasErrors('letter');
    expect($letter->fresh()->number)->toBeNull();
});

test('sending, signed scans, cancellation and revisions keep the original record', function () {
    $letter = issuedLetter();

    $this->actingAs($this->clerk)->post(route('letters.outgoing.files.store', $letter), ['kind' => 'signed', 'file' => UploadedFile::fake()->create('ttd-v1.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
    $this->actingAs($this->clerk)->post(route('letters.outgoing.files.store', $letter), ['kind' => 'signed', 'file' => UploadedFile::fake()->create('ttd-v2.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
    $this->actingAs($this->clerk)->post(route('letters.outgoing.send', $letter), ['method' => 'courier', 'note' => 'Diterima staf TU', 'evidence' => UploadedFile::fake()->image('tanda-terima.jpg')])->assertSessionHasNoErrors();

    expect($letter->fresh()->status)->toBe('sent')
        ->and($letter->files()->where('kind', 'signed')->count())->toBe(2)
        ->and($letter->files()->where('kind', 'sent_evidence')->count())->toBe(1);

    $this->actingAs($this->clerk)->post(route('letters.outgoing.revise', $letter))->assertRedirect();
    $revision = OutgoingLetter::query()->where('parent_id', $letter->id)->firstOrFail();
    expect($revision->status)->toBe('draft')->and($revision->number)->toBeNull()->and($letter->fresh()->status)->toBe('sent');

    $number = $letter->number;
    $this->actingAs($this->author)->post(route('letters.outgoing.cancel', $letter), ['reason' => 'Acara ditunda'])->assertForbidden();
    $this->actingAs($this->clerk)->post(route('letters.outgoing.cancel', $letter), ['reason' => 'Acara ditunda'])->assertSessionHasNoErrors();
    expect($letter->fresh()->status)->toBe('cancelled')->and($letter->fresh()->number)->toBe($number);

    // Nomor surat batal tidak dipakai ulang.
    $next = issuedLetter();
    expect($next->number)->not->toBe($number)->and($next->number)->toStartWith('002/');
});

test('authors without view permission see only their own letters', function () {
    $this->actingAs($this->clerk)->post(route('letters.outgoing.store'), outgoingPayload(['subject' => 'Milik petugas']));
    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload(['subject' => 'Milik penulis']));
    $foreign = OutgoingLetter::query()->where('subject', 'Milik petugas')->firstOrFail();

    $this->actingAs($this->author)->get(route('letters.outgoing.show', $foreign))->assertNotFound();
    expect(OutgoingLetter::query()->visibleTo($this->author)->pluck('subject')->all())->toBe(['Milik penulis']);
});

test('print view uses the frozen snapshot and marks drafts', function () {
    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload());
    $draft = OutgoingLetter::query()->firstOrFail();
    $this->actingAs($this->author)->get(route('letters.outgoing.print', $draft))->assertInertia(fn ($page) => $page->component('letters/outgoing/print')->where('letter.draft', true));

    $letter = issuedLetter();
    $this->actingAs($this->head)->get(route('letters.outgoing.print', $letter))->assertInertia(fn ($page) => $page->where('letter.number', $letter->number)->where('letter.content.subject', 'Undangan donor darah'));
    $this->actingAs($this->author)->get(route('letters.outgoing.print', $letter))->assertForbidden();
});

test('approver can draw unique digital signatures and pick signatory on approval', function () {
    $pngA = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('sig-a.png', 160, 60)->get());
    $pngB = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('sig-b.png', 200, 70)->get());

    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload(['signatory_id' => null]));
    $first = OutgoingLetter::query()->latest('id')->firstOrFail();
    $this->actingAs($this->author)->post(route('letters.outgoing.submit', $first));

    $this->actingAs($this->head)->post(route('letters.outgoing.approve', $first), [
        'signatory_id' => $this->signatory->id,
        'signature_data' => $pngA,
        'signature_size' => 'large',
        'note' => 'TTD langsung pertama',
    ])->assertSessionHasNoErrors();

    $first->refresh();
    expect($first->status)->toBe('issued')
        ->and($first->signatory_id)->toBe($this->signatory->id)
        ->and($first->signature_size)->toBe('large')
        ->and($first->signature_path)->not->toBeNull();
    Storage::disk('local')->assertExists($first->signature_path);

    $sigResponse = $this->actingAs($this->head)->get(route('letters.outgoing.signature', $first));
    $sigResponse->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect((string) $sigResponse->headers->get('Cache-Control'))->toContain('no-store');

    $this->actingAs($this->head)->get(route('letters.outgoing.print', $first))->assertInertia(fn ($page) => $page
        ->where('letter.signature_size', 'large')
        ->where('letter.signature_url', route('letters.outgoing.signature', $first))
    );

    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload(['subject' => 'Surat Kedua']));
    $second = OutgoingLetter::query()->latest('id')->firstOrFail();
    $this->actingAs($this->author)->post(route('letters.outgoing.submit', $second));
    $this->actingAs($this->head)->post(route('letters.outgoing.approve', $second), [
        'signature_data' => $pngB,
        'signature_size' => 'small',
    ])->assertSessionHasNoErrors();

    $second->refresh();
    expect($second->signature_path)->not->toBe($first->signature_path)
        ->and($second->signature_size)->toBe('small');
    Storage::disk('local')->assertExists($second->signature_path);
});

test('approval rejects malformed non-png signature_data and supports copying signatory specimen', function () {
    $this->actingAs($this->author)->post(route('letters.outgoing.store'), outgoingPayload());
    $letter = OutgoingLetter::query()->latest('id')->firstOrFail();
    $this->actingAs($this->author)->post(route('letters.outgoing.submit', $letter));

    $this->actingAs($this->head)->post(route('letters.outgoing.approve', $letter), [
        'signature_data' => 'data:image/png;base64,'.base64_encode('not-a-real-png'),
    ])->assertSessionHasErrors('signature_data');
    expect($letter->fresh()->status)->toBe('in_review');

    $admin = User::factory()->withPermissions('signatories.view', 'signatories.create')->create();
    $specimenData = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('specimen.png', 180, 60)->get());

    $this->actingAs($admin)->post(route('settings.signatories.store'), [
        'name' => 'dr. Penandatangan Spesimen',
        'position_title' => 'Ketua UDD',
        'document_types' => ['letter'],
        'signature_data' => $specimenData,
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $savedSignatory = Signatory::query()->latest('id')->firstOrFail();
    Storage::disk('local')->assertExists($savedSignatory->signature_path);

    $this->actingAs($this->head)->post(route('letters.outgoing.approve', $letter), [
        'signatory_id' => $savedSignatory->id,
        'use_saved_signature' => true,
        'signature_size' => 'medium',
    ])->assertSessionHasNoErrors();

    $letter->refresh();
    expect($letter->status)->toBe('issued')
        ->and($letter->signature_path)->not->toBeNull()
        ->and($letter->signature_path)->not->toBe($savedSignatory->signature_path);
    Storage::disk('local')->assertExists($letter->signature_path);
});

test('super administrator can approve and issue their own outgoing letters without maker-checker restriction', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $png = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('super-sig.png', 160, 60)->get());

    $this->actingAs($superAdmin)->post(route('letters.outgoing.store'), outgoingPayload(['subject' => 'Surat Superadmin']))
        ->assertSessionHasNoErrors();
    $letter = OutgoingLetter::query()->latest('id')->firstOrFail();

    $this->actingAs($superAdmin)->post(route('letters.outgoing.submit', $letter))->assertSessionHasNoErrors();

    $this->actingAs($superAdmin)->get(route('letters.outgoing.show', $letter))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.approve', true));

    $this->actingAs($superAdmin)->post(route('letters.outgoing.approve', $letter), [
        'signatory_id' => $this->signatory->id,
        'signature_data' => $png,
        'signature_size' => 'medium',
        'note' => 'Disetujui langsung oleh Superadmin',
    ])->assertSessionHasNoErrors();

    $letter->refresh();
    expect($letter->status)->toBe('issued')
        ->and($letter->created_by)->toBe($superAdmin->id)
        ->and($letter->issued_by)->toBe($superAdmin->id)
        ->and($letter->signature_path)->not->toBeNull();
    Storage::disk('local')->assertExists($letter->signature_path);
});
