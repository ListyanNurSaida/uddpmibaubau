<?php

use App\Models\Hospital;
use App\Models\LogisticDocument;
use App\Models\LogisticMovement;
use App\Models\User;
use App\Services\Logistics\LogisticsOverview;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    logisticsSetup();
    receiveStock([
        ['item_id' => $this->reagent->id, 'quantity' => 4, 'batch_no' => 'LATE', 'expiry_date' => now()->addMonths(10)->toDateString()],
        ['item_id' => $this->reagent->id, 'quantity' => 3, 'batch_no' => 'EARLY', 'expiry_date' => now()->addMonths(2)->toDateString()],
        ['item_id' => $this->item->id, 'quantity' => 50],
    ]);
    $this->staff = User::factory()->create(['name' => 'Staf Lab']);
});

test('any internal employee can request goods; approval, FEFO issue and confirmation follow', function () {
    $this->actingAs($this->staff)->post(route('logistics.documents.store'), [
        'type' => 'issue_request', 'purpose' => 'Pemeriksaan golongan darah', 'lines' => [['item_id' => $this->reagent->id, 'quantity' => 5]],
    ])->assertSessionHasNoErrors();
    $request = LogisticDocument::query()->where('type', 'issue_request')->firstOrFail();
    expect($request->status)->toBe('submitted')->and($request->requester_id)->toBe($this->staff->id);

    // Pemohon hanya melihat dokumennya sendiri; staf lain tidak.
    $this->actingAs($this->staff)->get(route('logistics.documents.export', ['type' => 'issue_request']))->assertForbidden();
    $this->actingAs(User::factory()->create())->post(route('logistics.documents.approve', $request))->assertNotFound();

    $line = $request->lines()->first();
    $this->actingAs($this->head)->post(route('logistics.documents.approve', $request), ['approved' => [$line->id => 6]])->assertSessionHasErrors();
    $this->actingAs($this->head)->post(route('logistics.documents.approve', $request), ['approved' => [$line->id => 5]])->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe('approved');

    $this->actingAs($this->clerk)->post(route('logistics.documents.prepare', $request), [
        'warehouse_id' => $this->warehouse->id, 'picks' => [$line->id => ['quantity' => 5]],
    ])->assertSessionHasNoErrors();

    $movements = LogisticMovement::query()->where('logistic_document_id', $request->id)->with('lot')->orderBy('id')->get();
    expect($request->fresh()->status)->toBe('issued')
        ->and($movements->map(fn ($m) => [$m->lot->batch_no, (float) $m->quantity])->all())->toBe([['EARLY', -3.0], ['LATE', -2.0]])
        ->and(stockOf($this->reagent))->toBe(2.0);

    // Petugas mencatat konfirmasi wajib menyebut nama penerima; pemohon cukup konfirmasi.
    $this->actingAs($this->clerk)->post(route('logistics.documents.confirm', $request))->assertSessionHasErrors('recipient_name');
    $this->actingAs($this->staff)->post(route('logistics.documents.confirm', $request))->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe('received')->and($request->fresh()->recipient_name)->toBe('Staf Lab');
});

test('requesters cannot approve their own request and may cancel before issue', function () {
    $both = User::factory()->withPermissions('issue-requests.view', 'issue-requests.approve')->create();
    $this->actingAs($both)->post(route('logistics.documents.store'), ['type' => 'issue_request', 'purpose' => 'ATK', 'lines' => [['item_id' => $this->item->id, 'quantity' => 2]]]);
    $request = LogisticDocument::query()->where('type', 'issue_request')->firstOrFail();

    $this->actingAs($both)->post(route('logistics.documents.approve', $request))->assertSessionHasErrors('status');
    $this->actingAs($this->staff)->post(route('logistics.documents.cancel', $request), ['reason' => 'x'])->assertNotFound();
    $this->actingAs($both)->post(route('logistics.documents.cancel', $request), ['reason' => 'Tidak jadi'])->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe('cancelled');
});

test('issuing more than the available stock is refused and leaves stock untouched', function () {
    $this->actingAs($this->staff)->post(route('logistics.documents.store'), ['type' => 'issue_request', 'purpose' => 'Uji', 'lines' => [['item_id' => $this->item->id, 'quantity' => 80]]]);
    $request = LogisticDocument::query()->where('type', 'issue_request')->firstOrFail();
    $this->actingAs($this->head)->post(route('logistics.documents.approve', $request));
    $line = $request->lines()->first();

    $this->actingAs($this->clerk)->post(route('logistics.documents.prepare', $request), ['warehouse_id' => $this->warehouse->id, 'picks' => [$line->id => ['quantity' => 80]]])
        ->assertSessionHasErrors();

    expect($request->fresh()->status)->toBe('approved')->and(stockOf($this->item))->toBe(50.0)
        ->and(LogisticMovement::query()->where('logistic_document_id', $request->id)->exists())->toBeFalse();
});

test('emergency issues post immediately and await approval by another officer', function () {
    $this->actingAs($this->clerk)->post(route('logistics.documents.store'), [
        'type' => 'issue_request', 'emergency' => true, 'warehouse_id' => $this->warehouse->id, 'recipient_name' => 'Petugas MU', 'purpose' => 'Mobil unit mendadak',
        'lines' => [['item_id' => $this->item->id, 'quantity' => 5]],
    ])->assertSessionHasNoErrors();
    $issue = LogisticDocument::query()->where('type', 'issue_request')->firstOrFail();

    expect($issue->status)->toBe('issued')->and($issue->emergency)->toBeTrue()->and($issue->approved_at)->toBeNull()->and(stockOf($this->item))->toBe(45.0);

    $this->travel(25)->hours();
    $this->artisan('logistics:alerts')->assertSuccessful();
    expect(app(LogisticsOverview::class)->queues()['emergency_overdue'])->toBe(1);

    $this->actingAs($this->clerk)->post(route('logistics.documents.approve-emergency', $issue))->assertForbidden();
    $this->actingAs($this->head)->post(route('logistics.documents.approve-emergency', $issue), ['note' => 'Sesuai kebutuhan'])->assertSessionHasNoErrors();
    expect($issue->fresh()->approved_at)->not->toBeNull();
});

test('hospital portal accounts cannot reach logistics', function () {
    $hospital = Hospital::factory()->create();
    $portal = User::factory()->create(['hospital_id' => $hospital->id]);

    $this->actingAs($portal)->get(route('logistics.documents.index', ['type' => 'issue_request']))->assertForbidden();
    $this->actingAs($portal)->post(route('logistics.documents.store'), ['type' => 'issue_request', 'purpose' => 'x', 'lines' => [['item_id' => $this->item->id, 'quantity' => 1]]])->assertForbidden();
});
