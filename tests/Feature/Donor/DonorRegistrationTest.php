<?php

use App\Models\AuditLog;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\User;
use App\Services\Donor\DuplicateDetector;
use Database\Seeders\MasterDataSeeder;

beforeEach(function () {
    $this->seed(MasterDataSeeder::class);
    $this->officer = User::factory()->withPermissions('donors.view', 'donors.create', 'donors.update')->create();
});

function donorPayload(array $overrides = []): array
{
    return [
        'identity_type' => 'nik',
        'identity_number' => '7472011201900001',
        'name' => 'La Ode Ahmad',
        'gender' => 'L',
        'birth_date' => '1990-01-12',
        'blood_group' => 'O',
        'rhesus' => 'POS',
        'phone' => '0812 3456 7890',
        'default_category' => 'voluntary',
        'contact_consent' => true,
        ...$overrides,
    ];
}

test('a donor is registered with a generated number and audit entry', function () {
    $this->actingAs($this->officer)->post(route('donors.store'), donorPayload())->assertSessionHasNoErrors();

    $donor = Donor::query()->firstOrFail();

    expect($donor->donor_number)->toStartWith('PD')
        ->and($donor->phone_normalized)->toBe('081234567890')
        ->and($donor->name_normalized)->toBe('la ode ahmad')
        ->and($donor->contact_consent_at)->not->toBeNull();

    $audit = AuditLog::query()->where('event', 'donors.created')->firstOrFail();
    expect($audit->new_values['identity_number'])->toBe('***');
});

test('duplicate identity numbers are rejected', function () {
    Donor::factory()->create(['identity_type' => 'nik', 'identity_number' => '7472011201900001']);

    $this->actingAs($this->officer)->post(route('donors.store'), donorPayload(['identity_number' => '7472 0112 0190 0001']))
        ->assertSessionHasErrors('identity_number');
});

test('possible duplicates must be confirmed before saving', function () {
    Donor::factory()->withoutIdentity()->create(['name' => 'La Ode  Ahmad', 'birth_date' => '1990-01-12', 'phone' => '081111111111']);

    $payload = donorPayload(['identity_number' => null, 'identity_type' => null, 'name' => 'la ode ahmad', 'phone' => null]);

    $this->actingAs($this->officer)->post(route('donors.store'), $payload)->assertSessionHasErrors('confirm_not_duplicate');
    expect(Donor::query()->count())->toBe(1);

    $this->actingAs($this->officer)->post(route('donors.store'), [...$payload, 'confirm_not_duplicate' => true])->assertSessionHasNoErrors();
    expect(Donor::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('event', 'donors.created')->latest('id')->first()->metadata['possible_duplicate_confirmed'])->toBeTrue();
});

test('duplicate detector scores identity, name with birth date, and phone', function () {
    $target = Donor::factory()->create(['identity_number' => '7472000000000001', 'name' => 'Wa Ode Sitti', 'birth_date' => '1995-05-05', 'phone' => '+62 813-0000-1111']);
    Donor::factory()->create(['name' => 'Orang Lain', 'birth_date' => '1980-01-01']);

    $detector = app(DuplicateDetector::class);

    $byIdentity = $detector->candidates(['identity_number' => '7472 0000 0000 0001']);
    $byNameBirth = $detector->candidates(['name' => 'WA ODE SITTI', 'birth_date' => '1995-05-05']);
    $byPhone = $detector->candidates(['phone' => '081300001111']);
    $nameOnly = $detector->candidates(['name' => 'Wa Ode Sitti']);

    expect($byIdentity->first()['donor']->is($target))->toBeTrue()
        ->and($byIdentity->first()['reasons'])->toContain('Nomor identitas sama')
        ->and($byNameBirth->first()['donor']->is($target))->toBeTrue()
        ->and($byPhone->first()['reasons'])->toBe(['Nomor telepon sama'])
        ->and($nameOnly)->toBeEmpty()
        ->and($detector->candidates(['phone' => '081300001111'], except: $target))->toBeEmpty();
});

test('donors with history cannot be deleted', function () {
    $admin = User::factory()->withPermissions('donors.delete')->create();
    $donor = Donor::factory()->create();
    DonorScreening::factory()->for($donor)->create();

    $this->actingAs($admin)->delete(route('donors.destroy', $donor))->assertSessionHas('error');
    expect($donor->fresh()->trashed())->toBeFalse();
});

test('search finds donors by name, number, identity and phone', function () {
    $donor = Donor::factory()->create(['name' => 'Muhammad Rizal', 'phone' => '082199887766']);
    Donor::factory()->count(3)->create();

    foreach (['rizal', $donor->donor_number, $donor->identity_number, '0821-9988-7766'] as $term) {
        expect(Donor::query()->search($term)->pluck('id')->all())->toBe([$donor->id]);
    }
});

test('donor lookup by scanned number redirects to the profile', function () {
    $donor = Donor::factory()->create();

    $this->actingAs($this->officer)->get(route('donors.lookup', ['code' => strtolower($donor->donor_number)]))->assertRedirect(route('donors.show', $donor));
    $this->actingAs($this->officer)->get(route('donors.lookup', ['code' => 'TIDAKADA']))->assertRedirect()->assertSessionHas('error');
});

test('donor csv export follows filters and omits identity numbers', function () {
    Donor::factory()->create(['name' => 'Donor A', 'blood_group' => 'A']);
    Donor::factory()->create(['name' => 'Donor B', 'blood_group' => 'B']);
    $exporter = User::factory()->withPermissions('donors.export')->create();

    $response = $this->actingAs($exporter)->get(route('donors.export', ['blood_group' => 'A']));
    $content = $response->streamedContent();

    expect($content)->toContain('Donor A')->not->toContain('Donor B')->not->toContain('7472')
        ->and(AuditLog::query()->where('event', 'donors.exported')->exists())->toBeTrue();
});
