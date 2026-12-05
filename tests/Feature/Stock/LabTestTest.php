<?php

use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\BloodUnit;
use App\Models\LabParameter;
use App\Models\LabTest;
use App\Models\User;

beforeEach(function () {
    $this->parameter = LabParameter::factory()->create();
    $this->info = LabParameter::factory()->create(['result_type' => 'text', 'options' => null, 'pass_values' => null, 'required_for_release' => false]);
    $this->analyst = User::factory()->withPermissions('lab-results.view', 'lab-results.create', 'lab-results.approve')->create();
    $this->validator = User::factory()->withPermissions('lab-results.view', 'lab-results.approve')->create();
    $this->unit = BloodUnit::factory()->create();
});

function labPayload(array $results, string $abo = 'A', string $rh = 'POS'): array
{
    return ['abo' => $abo, 'rh' => $rh, 'results' => $results];
}

test('results are entered, snapshotted and await validation', function () {
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'ok', 'reagent_lot' => 'LOT-1']]))
        ->assertSessionHasNoErrors();

    $test = LabTest::query()->firstOrFail();
    $detail = $test->details()->where('lab_parameter_id', $this->parameter->id)->first();

    expect($test->status)->toBe('submitted')
        ->and($detail->is_pass)->toBeTrue()
        ->and($detail->parameter['name'])->toBe($this->parameter->name)
        ->and($this->unit->fresh()->lab_status)->toBe('pending');

    $this->parameter->update(['name' => 'Nama baru']);
    expect($detail->fresh()->parameter['name'])->not->toBe('Nama baru');
});

test('required parameters and valid options are enforced', function () {
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([]))->assertSessionHasErrors("results.{$this->parameter->id}.result");
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'bebas']]))->assertSessionHasErrors("results.{$this->parameter->id}.result");
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), ['abo' => 'X', 'rh' => 'POS'])->assertSessionHasErrors('abo');
});

test('the person who entered results cannot validate them', function () {
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'ok']]));
    $test = LabTest::query()->firstOrFail();

    $this->actingAs($this->analyst)->post(route('lab.tests.validate', $test))->assertSessionHasErrors('test');
    expect($test->fresh()->status)->toBe('submitted');
});

test('passing validation confirms the blood group on unit, products and donor', function () {
    $component = BloodComponent::factory()->create(['blood_unit_id' => $this->unit->id, 'abo' => null, 'rh' => null]);
    $donor = $this->unit->donation->donor;
    $donor->update(['blood_group' => 'B', 'rhesus' => 'POS']);

    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'ok']], 'A', 'NEG'));
    $test = LabTest::query()->firstOrFail();
    $this->actingAs($this->validator)->post(route('lab.tests.validate', $test))->assertSessionHasNoErrors();

    expect($test->fresh()->outcome)->toBe('pass')
        ->and($this->unit->fresh()->only(['lab_status', 'abo', 'rh']))->toBe(['lab_status' => 'pass', 'abo' => 'A', 'rh' => 'NEG'])
        ->and($component->fresh()->only(['abo', 'rh', 'status']))->toBe(['abo' => 'A', 'rh' => 'NEG', 'status' => 'quarantine'])
        ->and($donor->fresh()->only(['blood_group', 'rhesus', 'blood_group_confirmed']))->toBe(['blood_group' => 'A', 'rhesus' => 'NEG', 'blood_group_confirmed' => true])
        ->and(AuditLog::query()->where('event', 'lab_tests.validated')->first()->metadata['donor_blood_group_changed'])->toBeTrue();
});

test('a failed result makes every product of the unit unfit', function () {
    $quarantined = BloodComponent::factory()->create(['blood_unit_id' => $this->unit->id]);
    $released = BloodComponent::factory()->released()->create(['blood_unit_id' => $this->unit->id, 'component_number' => 'X-TC']);

    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'nok']]));
    $this->actingAs($this->validator)->post(route('lab.tests.validate', LabTest::query()->first()));

    expect($this->unit->fresh()->lab_status)->toBe('fail')
        ->and($quarantined->fresh()->status)->toBe('unfit')
        ->and($released->fresh()->status)->toBe('unfit')
        ->and($released->movements()->where('type', 'unfit')->exists())->toBeTrue();
});

test('validation is refused when no release parameter is configured', function () {
    LabParameter::query()->update(['required_for_release' => false]);
    $test = LabTest::factory()->create(['blood_unit_id' => $this->unit->id, 'entered_by' => $this->analyst->id]);

    $this->actingAs($this->validator)->post(route('lab.tests.validate', $test))->assertSessionHasErrors('test');
});

test('only one submitted result per unit and rejected results can be re-entered', function () {
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'ok']]));
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'ok']]))->assertSessionHasErrors('unit');

    $this->actingAs($this->validator)->post(route('lab.tests.reject', LabTest::query()->first()), ['reason' => 'Sampel hemolisis'])->assertSessionHasNoErrors();
    $this->actingAs($this->analyst)->post(route('lab.tests.store', $this->unit), labPayload([$this->parameter->id => ['result' => 'ok']]))->assertSessionHasNoErrors();

    expect(LabTest::query()->count())->toBe(2);
});

test('lab parameters require SOP pass criteria when they gate release', function () {
    $admin = User::factory()->withPermissions('lab-settings.create')->create();

    $this->actingAs($admin)->post(route('settings.lab-parameters.store'), [
        'code' => 'uji-a', 'name' => 'Uji A', 'result_type' => 'select', 'options' => [['value' => 'r', 'label' => 'R'], ['value' => 'nr', 'label' => 'NR']], 'pass_values' => [],
    ])->assertSessionHasErrors('pass_values');

    $this->actingAs($admin)->post(route('settings.lab-parameters.store'), ['code' => 'uji-b', 'name' => 'Uji B', 'result_type' => 'text'])
        ->assertSessionHasErrors('required_for_release');

    $this->actingAs($admin)->post(route('settings.lab-parameters.store'), [
        'code' => 'uji-a', 'name' => 'Uji A', 'result_type' => 'select', 'options' => [['value' => 'r', 'label' => 'R'], ['value' => 'nr', 'label' => 'NR']], 'pass_values' => ['nr'], 'sop_reference' => 'SOP uji',
    ])->assertSessionHasNoErrors();

    expect(LabParameter::query()->where('code', 'UJI-A')->first()->evaluate('nr'))->toBeTrue();
});
