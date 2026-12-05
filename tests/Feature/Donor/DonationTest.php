<?php

use App\Actions\Donor\RefreshDonorSummary;
use App\Models\AuditLog;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\Employee;
use App\Models\ReferenceItem;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;

beforeEach(function () {
    $this->officer = User::factory()->withPermissions('donors.view', 'donations.view', 'donations.create', 'donations.void', 'donations.print', 'donation-reactions.view', 'donation-reactions.create')->create();
    $this->donor = Donor::factory()->create();
    $this->screening = DonorScreening::factory()->for($this->donor)->create();
    $this->bagType = ReferenceItem::factory()->create(['type' => 'bag-types', 'code' => 'DBL350', 'name' => 'Double 350 ml']);
    $this->collector = Employee::factory()->create();
});

function donationPayload(array $overrides = []): array
{
    return [
        'bag_type_id' => test()->bagType->id,
        'status' => 'completed',
        'volume_ml' => 350,
        'started_at' => now()->subMinutes(12)->format('Y-m-d H:i:s'),
        'ended_at' => now()->subMinutes(2)->format('Y-m-d H:i:s'),
        'location_type' => 'in_house',
        'collector_id' => test()->collector->id,
        ...$overrides,
    ];
}

test('a donation gets unique generated donation and bag numbers', function () {
    $this->actingAs($this->officer)->post(route('donations.store', $this->screening), donationPayload())->assertSessionHasNoErrors();

    $donation = Donation::query()->firstOrFail();
    $donor = $this->donor->fresh();

    expect($donation->donation_number)->toStartWith('DN'.now()->format('ymd'))
        ->and($donation->bag_number)->toStartWith('KB')
        ->and($donation->category)->toBe('voluntary')
        ->and($donor->donation_count)->toBe(1)
        ->and($donor->last_donation_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event', 'donations.recorded')->first()->metadata['bag_number_source'])->toBe('generated');
});

test('a scanned bag number is accepted once and rejected when reused', function () {
    $this->actingAs($this->officer)->post(route('donations.store', $this->screening), donationPayload(['bag_number' => 'kb-777001']))->assertSessionHasNoErrors();
    expect(Donation::query()->first()->bag_number)->toBe('KB-777001');

    $other = DonorScreening::factory()->create();
    $this->actingAs($this->officer)->post(route('donations.store', $other), donationPayload(['bag_number' => 'KB-777001']))->assertSessionHasErrors('bag_number');

    expect(Donation::query()->count())->toBe(1);
});

test('each screening can have only one donation', function () {
    $this->actingAs($this->officer)->post(route('donations.store', $this->screening), donationPayload())->assertSessionHasNoErrors();
    $this->actingAs($this->officer)->post(route('donations.store', $this->screening), donationPayload())->assertSessionHasErrors('screening');

    expect(Donation::query()->count())->toBe(1);
});

test('collection is refused for deferred or outdated screenings', function () {
    $deferred = DonorScreening::factory()->deferred()->create();
    $this->actingAs($this->officer)->post(route('donations.store', $deferred), donationPayload())->assertSessionHasErrors('screening');

    $old = DonorScreening::factory()->create(['screened_at' => now()->subDays(2)]);
    $this->actingAs($this->officer)->post(route('donations.store', $old), donationPayload())->assertSessionHasErrors('screening');

    expect(Donation::query()->count())->toBe(0);
});

test('donation times, volume and incomplete reason are validated', function () {
    $this->actingAs($this->officer)->post(route('donations.store', $this->screening), donationPayload([
        'started_at' => now()->addHour()->format('Y-m-d H:i:s'),
        'ended_at' => now()->subHour()->format('Y-m-d H:i:s'),
        'volume_ml' => 5000,
    ]))->assertSessionHasErrors(['started_at', 'ended_at', 'volume_ml']);

    $this->actingAs($this->officer)->post(route('donations.store', $this->screening), donationPayload(['status' => 'incomplete', 'volume_ml' => null, 'ended_at' => null]))
        ->assertSessionHasErrors('incomplete_reason');

    $this->actingAs($this->officer)->post(route('donations.store', $this->screening), donationPayload(['status' => 'incomplete', 'volume_ml' => null, 'ended_at' => null, 'incomplete_reason' => 'Aliran berhenti']))
        ->assertSessionHasNoErrors();

    expect($this->donor->fresh()->donation_count)->toBe(0);
});

test('voiding keeps the record and bag number with a reason', function () {
    $donation = Donation::factory()->create(['screening_id' => $this->screening->id, 'donor_id' => $this->donor->id]);
    app(RefreshDonorSummary::class)->handle($this->donor);

    $this->actingAs($this->officer)->post(route('donations.void', $donation), ['reason' => 'pendek'])->assertSessionHasErrors('reason');
    $this->actingAs($this->officer)->post(route('donations.void', $donation), ['reason' => 'Salah pilih pendonor saat input.'])->assertSessionHasNoErrors();

    $donation->refresh();
    expect($donation->status)->toBe('voided')
        ->and($donation->void_reason)->toContain('Salah pilih')
        ->and($this->donor->fresh()->donation_count)->toBe(0)
        ->and(Donation::query()->where('bag_number', $donation->bag_number)->exists())->toBeTrue();

    $this->actingAs($this->officer)->post(route('donations.void', $donation), ['reason' => 'Dibatalkan dua kali?'])->assertSessionHasErrors('reason');
});

test('scanning a bag or donation number opens the donation', function () {
    $donation = Donation::factory()->create();

    $this->actingAs($this->officer)->get(route('donations.lookup', ['code' => $donation->bag_number]))->assertRedirect(route('donations.show', $donation));
    $this->actingAs($this->officer)->get(route('donations.lookup', ['code' => strtolower($donation->donation_number)]))->assertRedirect(route('donations.show', $donation));
});

test('observations record reactions with severity and actions', function () {
    $this->seed(MasterDataSeeder::class);
    $donation = Donation::factory()->create();

    $this->actingAs($this->officer)->post(route('donations.observations.store', $donation), ['has_reaction' => true, 'reactions' => ['SYNCOPE']])
        ->assertSessionHasErrors(['onset', 'severity', 'actions_taken', 'outcome']);

    $this->actingAs($this->officer)->post(route('donations.observations.store', $donation), ['has_reaction' => true, 'reactions' => ['OTHER'], 'onset' => 'after', 'severity' => 'mild', 'actions_taken' => 'Istirahat', 'outcome' => 'resolved'])
        ->assertSessionHasErrors('other_reaction');

    $this->actingAs($this->officer)->post(route('donations.observations.store', $donation), [
        'has_reaction' => true, 'reactions' => ['SYNCOPE', 'NAUSEA'], 'onset' => 'after', 'severity' => 'moderate',
        'actions_taken' => 'Posisi trendelenburg, minum, observasi 30 menit.', 'outcome' => 'resolved',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->officer)->post(route('donations.observations.store', $donation), ['has_reaction' => false])->assertSessionHasNoErrors();

    $this->actingAs($this->officer)->post(route('donations.observations.store', $donation), [
        'has_reaction' => false,
        'reactions' => [],
        'other_reaction' => '',
        'onset' => '',
        'severity' => '',
        'actions_taken' => '',
        'outcome' => '',
        'follow_up' => 'Istirahat 15 menit',
        'notes' => '',
    ])->assertSessionHasNoErrors();

    expect($donation->observations()->count())->toBe(3)
        ->and($donation->observations()->where('has_reaction', true)->first()->reactions)->toBe(['SYNCOPE', 'NAUSEA'])
        ->and($donation->observations()->where('follow_up', 'Istirahat 15 menit')->exists())->toBeTrue();
});

test('voided donations cannot receive observations', function () {
    $donation = Donation::factory()->create(['status' => 'voided']);

    $this->actingAs($this->officer)->post(route('donations.observations.store', $donation), ['has_reaction' => false])->assertSessionHasErrors('has_reaction');
});

test('donation csv export respects date filters', function () {
    Donation::factory()->create(['bag_number' => 'KB-IN', 'started_at' => now()->subDay()]);
    Donation::factory()->create(['bag_number' => 'KB-OUT', 'started_at' => now()->subMonths(3)]);
    $exporter = User::factory()->withPermissions('donations.export')->create();

    $content = $this->actingAs($exporter)->get(route('donations.export', ['from' => now()->subWeek()->toDateString()]))->streamedContent();

    expect($content)->toContain('KB-IN')->not->toContain('KB-OUT');
});
