<?php

use App\Actions\Distribution\AllocateComponent;
use App\Actions\Distribution\DispatchAllocations;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\Hospital;
use App\Models\LabParameter;
use App\Models\ReferenceItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    LabParameter::factory()->create();
    $this->prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);
    $this->hospital = Hospital::factory()->create();
    $this->otherHospital = Hospital::factory()->create();
    $this->portalUser = portalUser($this->hospital);
});

function portalUser(Hospital $hospital): User
{
    $user = User::factory()->create();
    $user->forceFill(['hospital_id' => $hospital->id])->save();
    $user->roles()->sync(Role::query()->where('slug', 'portal-rumah-sakit')->pluck('id'));

    return $user->fresh();
}

function dispatchedAllocationFor(Hospital $hospital): BloodRequestAllocation
{
    $officer = User::factory()->withPermissions('blood-dispatch.create')->create();
    $request = BloodRequest::factory()->status('approved')->withItem(1)->create(['hospital_id' => $hospital->id]);
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => test()->prc->id]);
    $allocation = app(AllocateComponent::class)->handle($request->items()->first(), $bag, ['compatibility' => 'compatible', 'compatibility_method' => 'SOP'], $officer);
    app(DispatchAllocations::class)->handle($request, [$allocation->id], 'Kurir', null, $officer);

    return $allocation->fresh();
}

test('hospital users are redirected to their portal and cannot open internal pages', function () {
    $this->actingAs($this->portalUser)->get(route('dashboard'))->assertRedirect(route('portal.index'));

    foreach (['requests.index', 'donors.index', 'stock.dashboard', 'lab.index', 'employees.index'] as $route) {
        $this->actingAs($this->portalUser)->get(route($route))->assertForbidden();
    }
});

test('internal permissions given by mistake never apply to hospital users', function () {
    grantPermissions($this->portalUser, 'blood-requests.view', 'blood-stock.view');

    $this->actingAs($this->portalUser->fresh())->get(route('requests.index'))->assertForbidden();
    $this->actingAs($this->portalUser->fresh())->get(route('stock.dashboard'))->assertForbidden();
});

test('internal staff cannot use the hospital portal', function () {
    $staff = User::factory()->superAdmin()->create();

    $this->actingAs($staff)->get(route('portal.index'))->assertForbidden();
});

test('portal requests are tied to the user hospital regardless of input', function () {
    $this->actingAs($this->portalUser)->post(route('portal.requests.store'), [
        'hospital_id' => $this->otherHospital->id,
        'patient_reference' => 'RM-1', 'urgency' => 'urgent', 'requester_name' => 'dr. A', 'requester_phone' => '0402123456',
        'items' => [['component_type_id' => $this->prc->id, 'abo' => 'A', 'rh' => 'POS', 'quantity' => 1]],
    ])->assertSessionHasErrors('hospital_id');

    $this->actingAs($this->portalUser)->post(route('portal.requests.store'), [
        'patient_reference' => 'RM-1', 'urgency' => 'urgent', 'requester_name' => 'dr. A', 'requester_phone' => '0402123456',
        'items' => [['component_type_id' => $this->prc->id, 'abo' => 'A', 'rh' => 'POS', 'quantity' => 1]],
    ])->assertSessionHasNoErrors();

    $request = BloodRequest::query()->firstOrFail();
    expect($request->hospital_id)->toBe($this->hospital->id)->and($request->source)->toBe('portal')->and($request->status)->toBe('submitted');
});

test('hospitals cannot see or act on other hospitals data', function () {
    $foreign = BloodRequest::factory()->withItem()->create(['hospital_id' => $this->otherHospital->id]);
    $foreignAllocation = dispatchedAllocationFor($this->otherHospital);

    $this->actingAs($this->portalUser)->get(route('portal.requests.show', $foreign))->assertNotFound();
    $this->actingAs($this->portalUser)->post(route('portal.requests.cancel', $foreign), ['reason' => 'Coba batalkan'])->assertNotFound();
    $this->actingAs($this->portalUser)->post(route('portal.allocations.confirm', $foreignAllocation), ['status' => 'received'])->assertNotFound();
    $this->actingAs($this->portalUser)->get(route('allocations.evidence', $foreignAllocation))->assertForbidden();

    expect($foreign->fresh()->status)->toBe('submitted')->and($foreignAllocation->fresh()->hospital_status)->toBe('dispatched');
});

test('hospitals confirm receipt and use, and returns require reason and evidence', function () {
    Storage::fake('local');
    $allocation = dispatchedAllocationFor($this->hospital);

    $this->actingAs($this->portalUser)->post(route('portal.allocations.confirm', $allocation), ['status' => 'received'])->assertSessionHasNoErrors();
    $this->actingAs($this->portalUser)->post(route('portal.allocations.confirm', $allocation), ['status' => 'used'])->assertSessionHasNoErrors();
    $this->actingAs($this->portalUser)->post(route('portal.allocations.confirm', $allocation), ['status' => 'returned', 'reason' => 'Coba retur', 'evidence' => UploadedFile::fake()->image('x.jpg')])->assertSessionHasErrors('status');

    expect($allocation->fresh()->hospital_status)->toBe('used')
        ->and($allocation->fresh()->hospital_status_by)->toBe($this->portalUser->id)
        ->and($allocation->request->events()->where('event', 'hospital_used')->first()->actor_label)->toBe('Rumah sakit');

    $other = dispatchedAllocationFor($this->hospital);
    $this->actingAs($this->portalUser)->post(route('portal.allocations.confirm', $other), ['status' => 'returned', 'reason' => 'Batal transfusi'])->assertSessionHasErrors('evidence');
    $this->actingAs($this->portalUser)->post(route('portal.allocations.confirm', $other), ['status' => 'returned', 'reason' => 'Batal transfusi', 'evidence' => UploadedFile::fake()->image('ba.jpg')])->assertSessionHasNoErrors();

    expect($other->fresh()->hospital_status)->toBe('returned')->and($other->fresh()->return_received_at)->toBeNull();

    $udd = User::factory()->withPermissions('blood-stock.create')->create();
    $location = ReferenceItem::query()->firstOrCreate(['type' => 'storage-locations', 'code' => 'BBR-1'], ['name' => 'Kulkas']);
    $this->actingAs($udd)->post(route('stock.components.return', $other->component), ['reason' => 'Retur dari RS sesuai BA', 'storage_location_id' => $location->id])->assertSessionHasNoErrors();

    expect($other->fresh()->return_received_at)->not->toBeNull()->and($other->component->fresh()->status)->toBe('quarantine');
});

test('portal users can cancel only before approval', function () {
    $submitted = BloodRequest::factory()->withItem()->create(['hospital_id' => $this->hospital->id]);
    $approved = BloodRequest::factory()->status('approved')->withItem()->create(['hospital_id' => $this->hospital->id]);

    $this->actingAs($this->portalUser)->post(route('portal.requests.cancel', $submitted), ['reason' => 'Pasien membaik'])->assertSessionHasNoErrors();
    $this->actingAs($this->portalUser)->post(route('portal.requests.cancel', $approved), ['reason' => 'Pasien membaik'])->assertStatus(422);

    expect($submitted->fresh()->status)->toBe('cancelled')->and($approved->fresh()->status)->toBe('approved');
});

test('portal accounts are created with a one-time password and only the portal role', function () {
    $admin = User::factory()->withPermissions('hospitals.manage')->create();

    $this->actingAs($admin)->post(route('settings.hospitals.accounts.store', $this->hospital), ['name' => 'Petugas BDRS', 'email' => 'bdrs@rs.test'])
        ->assertSessionHas('portal_password');

    $user = User::query()->where('email', 'bdrs@rs.test')->firstOrFail();
    expect($user->hospital_id)->toBe($this->hospital->id)
        ->and($user->roles()->pluck('slug')->all())->toBe(['portal-rumah-sakit']);

    $this->actingAs($admin)->post(route('settings.hospitals.accounts.toggle', [$this->otherHospital, $user]))->assertNotFound();
    $this->actingAs($admin)->post(route('settings.hospitals.accounts.toggle', [$this->hospital, $user]))->assertSessionHasNoErrors();
    expect($user->fresh()->is_active)->toBeFalse();
});
