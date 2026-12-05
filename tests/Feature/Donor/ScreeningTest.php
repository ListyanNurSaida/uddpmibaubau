<?php

use App\Actions\Donor\RefreshDonorSummary;
use App\Models\AuditLog;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\Hospital;
use App\Models\ScreeningItem;
use App\Models\User;

beforeEach(function () {
    $this->officer = User::factory()->withPermissions('donors.view', 'donor-screenings.view', 'donor-screenings.create')->create();
    $this->donor = Donor::factory()->create();
});

function screeningPayload(array $overrides = []): array
{
    return ['category' => 'voluntary', 'location_type' => 'in_house', 'decision' => 'eligible', ...$overrides];
}

test('an eligible screening is stored and updates the donor', function () {
    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload())
        ->assertRedirect(route('donors.show', $this->donor))->assertSessionHasNoErrors();

    expect($this->donor->fresh()->eligibility_status)->toBe('eligible')
        ->and(DonorScreening::query()->first()->screened_by)->toBe($this->officer->id);
});

test('eligible screening redirects to collection when the officer may collect', function () {
    grantPermissions($this->officer, 'donations.create');

    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload())
        ->assertRedirect(route('donations.create', DonorScreening::query()->first()));
});

test('deferral and ineligibility require reason and follow up', function (string $decision, array $missing) {
    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload(['decision' => $decision]))
        ->assertSessionHasErrors($missing);

    expect(DonorScreening::query()->count())->toBe(0);
})->with([
    'temporary' => ['temporarily_deferred', ['decision_reason', 'follow_up', 'deferred_until']],
    'permanent' => ['permanently_deferred', ['decision_reason', 'follow_up']],
]);

test('temporary deferral stores the end date on the donor', function () {
    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload([
        'decision' => 'temporarily_deferred',
        'decision_reason' => 'Ditunda berdasarkan pemeriksaan petugas.',
        'follow_up' => 'Kembali setelah masa tunda.',
        'deferred_until' => now()->addDays(14)->toDateString(),
    ]))->assertSessionHasNoErrors();

    $donor = $this->donor->fresh();

    expect($donor->eligibility_status)->toBe('temporarily_deferred')
        ->and($donor->deferred_until->toDateString())->toBe(now()->addDays(14)->toDateString())
        ->and($donor->currentEligibility())->toBe('temporarily_deferred');

    $this->travel(15)->days();
    expect($donor->fresh()->currentEligibility())->toBe('deferral_ended');
});

test('a new screening during an active deferral needs acknowledgement', function () {
    DonorScreening::factory()->for($this->donor)->deferred()->create();
    app(RefreshDonorSummary::class)->handle($this->donor);

    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload())
        ->assertSessionHasErrors('deferral_acknowledged');

    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload(['deferral_acknowledged' => true]))
        ->assertSessionHasNoErrors();
});

test('replacement donation requires the requesting hospital', function () {
    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload(['category' => 'replacement']))
        ->assertSessionHasErrors('hospital_id');

    $hospital = Hospital::factory()->create();

    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload(['category' => 'replacement', 'hospital_id' => $hospital->id, 'replacement_reference' => 'REQ-001']))
        ->assertSessionHasNoErrors();

    expect(DonorScreening::query()->first()->hospital_id)->toBe($hospital->id);
});

test('configured items are validated, snapshotted and flagged without deciding', function () {
    $question = ScreeningItem::factory()->create(['label' => 'Pertanyaan contoh', 'attention_answer' => 'yes']);
    $measure = ScreeningItem::factory()->number(below: 10, above: 20)->create(['label' => 'Ukuran contoh']);

    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload())
        ->assertSessionHasErrors(["answers.{$question->id}", "answers.{$measure->id}"]);

    // Ada jawaban perlu perhatian: "layak" tetap boleh, tetapi wajib dengan pertimbangan petugas.
    $answers = [$question->id => 'yes', $measure->id => '25'];

    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload(['answers' => $answers]))
        ->assertSessionHasErrors('decision_reason');

    $this->actingAs($this->officer)->post(route('screenings.store', $this->donor), screeningPayload(['answers' => $answers, 'decision_reason' => 'Ditinjau dokter jaga, diizinkan.']))
        ->assertSessionHasNoErrors();

    $screening = DonorScreening::query()->firstOrFail();
    expect($screening->attention_count)->toBe(2)
        ->and($screening->decision)->toBe('eligible')
        ->and(collect($screening->answers)->firstWhere('item_id', $measure->id)['value'])->toBe(25);

    // Mengubah pertanyaan tidak mengubah riwayat.
    $question->update(['label' => 'Pertanyaan baru']);
    expect(collect($screening->fresh()->answers)->firstWhere('item_id', $question->id)['label'])->toBe('Pertanyaan contoh');

    $audit = AuditLog::query()->where('event', 'donor_screenings.recorded')->firstOrFail();
    expect($audit->new_values)->not->toHaveKey('answers');
});

test('screening a merged donor is refused', function () {
    $merged = Donor::factory()->withoutIdentity()->create(['merged_into_id' => $this->donor->id]);

    $this->actingAs($this->officer)->post(route('screenings.store', $merged), screeningPayload())->assertNotFound();
});

test('health details are hidden without screening permission', function () {
    DonorScreening::factory()->for($this->donor)->create(['decision_reason' => 'Rahasia medis', 'answers' => [['label' => 'x', 'value' => 'yes']]]);
    $viewer = User::factory()->withPermissions('donors.view')->create();

    $this->actingAs($viewer)->get(route('donors.show', $this->donor))->assertOk()->assertDontSee('Rahasia medis');
    $this->actingAs($viewer)->get(route('screenings.show', DonorScreening::query()->first()))->assertForbidden();
});
