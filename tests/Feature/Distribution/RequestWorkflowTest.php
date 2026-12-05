<?php

use App\Actions\Distribution\AllocateComponent;
use App\Actions\Distribution\DispatchAllocations;
use App\Actions\Distribution\TransitionBloodRequest;
use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\BloodMovement;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\Hospital;
use App\Models\LabParameter;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    LabParameter::factory()->create();
    $this->prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells', 'attributes' => ['show_public' => 'yes']]);
    $this->hospital = Hospital::factory()->create();
    $this->officer = User::factory()->withPermissions(
        'blood-requests.view', 'blood-requests.create', 'blood-requests.update', 'blood-requests.approve', 'blood-requests.reject',
        'blood-dispatch.create', 'blood-dispatch.print', 'usage-confirmations.create', 'blood-stock.view', 'blood-stock.create',
    )->create();
});

function approvedRequest(array $attributes = [], int $quantity = 2): BloodRequest
{
    return BloodRequest::factory()->status('approved')->withItem($quantity)->create(['hospital_id' => test()->hospital->id, ...$attributes]);
}

function compatible(int $componentId, array $extra = []): array
{
    return ['blood_component_id' => $componentId, 'compatibility' => 'compatible', 'compatibility_method' => 'Uji silang (metode sesuai SOP)', ...$extra];
}

test('internal requests are numbered, stored with encrypted patient data and a timeline', function () {
    $this->actingAs($this->officer)->post(route('requests.store'), [
        'hospital_id' => $this->hospital->id,
        'patient_reference' => 'RM-123456',
        'patient_initials' => 'ab',
        'indication' => 'Data klinis rahasia',
        'urgency' => 'emergency',
        'requester_name' => 'dr. Sinta',
        'items' => [['component_type_id' => $this->prc->id, 'abo' => 'O', 'rh' => 'POS', 'quantity' => 2]],
    ])->assertSessionHasNoErrors();

    $request = BloodRequest::query()->firstOrFail();
    $raw = DB::table('blood_requests')->where('id', $request->id)->first();

    expect($request->request_number)->toStartWith('PMT')
        ->and($request->status)->toBe('submitted')
        ->and($request->patient_reference)->toBe('RM-123456')
        ->and($request->patient_initials)->toBe('AB')
        ->and($raw->patient_reference)->not->toContain('123456')
        ->and($raw->indication)->not->toContain('rahasia')
        ->and($request->maskedPatientReference())->toBe('••••••456')
        ->and($request->events()->first()->event)->toBe('created')
        ->and(json_encode(AuditLog::query()->where('event', 'blood_requests.created')->first()->new_values))->not->toContain('RM-123456');
});

test('requests move through verification and approval', function () {
    $request = BloodRequest::factory()->withItem()->create(['hospital_id' => $this->hospital->id]);

    $this->actingAs($this->officer)->post(route('requests.approve', $request))->assertSessionHasErrors('request');
    $this->actingAs($this->officer)->post(route('requests.verify', $request), ['priority' => 'critical'])->assertSessionHasNoErrors();
    $this->actingAs($this->officer)->post(route('requests.approve', $request))->assertSessionHasNoErrors();

    expect($request->fresh()->status)->toBe('approved')
        ->and($request->fresh()->priority)->toBe('critical')
        ->and($request->events()->pluck('event')->all())->toBe(['verify', 'approve']);
});

test('rejection requires a reason', function () {
    $request = BloodRequest::factory()->withItem()->create();

    $this->actingAs($this->officer)->post(route('requests.reject', $request), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->officer)->post(route('requests.reject', $request), ['reason' => 'Dokumen tidak lengkap'])->assertSessionHasNoErrors();

    expect($request->fresh()->status)->toBe('rejected');
});

test('allocation reserves a released bag and records compatibility', function () {
    $request = approvedRequest();
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);
    $item = $request->items()->first();

    $this->actingAs($this->officer)->post(route('allocations.store', $item), ['blood_component_id' => $bag->id, 'compatibility' => 'compatible'])
        ->assertSessionHasErrors('compatibility_method');
    $this->actingAs($this->officer)->post(route('allocations.store', $item), compatible($bag->id))->assertSessionHasNoErrors();

    $movement = $bag->movements()->where('type', 'reserve')->first();
    expect($bag->fresh()->status)->toBe('reserved')
        ->and($movement->quantity)->toBe(0)
        ->and(BloodRequestAllocation::query()->first()->compatibility)->toBe('compatible');
});

test('incompatible bags and unrecorded crossmatch are refused', function () {
    $request = approvedRequest();
    $item = $request->items()->first();
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);

    $this->actingAs($this->officer)->post(route('allocations.store', $item), ['blood_component_id' => $bag->id, 'compatibility' => 'incompatible'])->assertSessionHasErrors('compatibility');
    $this->actingAs($this->officer)->post(route('allocations.store', $item), ['blood_component_id' => $bag->id, 'compatibility' => 'not_required'])->assertSessionHasErrors('compatibility');

    $this->prc->update(['attributes' => ['crossmatch_required' => 'no']]);
    $this->actingAs($this->officer)->post(route('allocations.store', $item), ['blood_component_id' => $bag->id, 'compatibility' => 'not_required'])->assertSessionHasNoErrors();
});

test('a different blood group is never substituted without a recorded reason', function () {
    $request = approvedRequest();
    $item = $request->items()->first();
    $other = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id, 'abo' => 'A']);

    $this->actingAs($this->officer)->post(route('allocations.store', $item), compatible($other->id))->assertSessionHasErrors('group_override_reason');
    expect($other->fresh()->status)->toBe('released');

    $this->actingAs($this->officer)->post(route('allocations.store', $item), compatible($other->id, ['group_override_reason' => 'Instruksi tertulis dokter penanggung jawab sesuai SOP']))->assertSessionHasNoErrors();
    expect(BloodRequestAllocation::query()->first()->group_override_reason)->toContain('dokter');
});

test('allocation follows FEFO and cannot exceed the requested quantity', function () {
    $request = approvedRequest(quantity: 1);
    $item = $request->items()->first();
    $later = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id, 'expires_at' => now()->addDays(20), 'component_number' => 'LATER']);
    $sooner = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id, 'expires_at' => now()->addDays(3), 'component_number' => 'SOONER']);

    $this->actingAs($this->officer)->post(route('allocations.store', $item), compatible($later->id))->assertSessionHasErrors('fefo_override_reason');
    $this->actingAs($this->officer)->post(route('allocations.store', $item), compatible($sooner->id))->assertSessionHasNoErrors();
    $this->actingAs($this->officer)->post(route('allocations.store', $item), compatible($later->id))->assertSessionHasErrors('component');

    expect($later->fresh()->status)->toBe('released');
});

test('two requests cannot reserve the same bag', function () {
    $first = approvedRequest();
    $second = approvedRequest();
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);
    $copyA = BloodComponent::query()->find($bag->id);
    $copyB = BloodComponent::query()->find($bag->id);
    $allocator = app(AllocateComponent::class);

    $allocator->handle($first->items()->first(), $copyA, ['compatibility' => 'compatible', 'compatibility_method' => 'SOP'], $this->officer);

    expect(fn () => $allocator->handle($second->items()->first(), $copyB, ['compatibility' => 'compatible', 'compatibility_method' => 'SOP'], $this->officer))
        ->toThrow(ValidationException::class);
    expect(BloodRequestAllocation::query()->count())->toBe(1);
});

test('dispatch reduces stock, creates a handover and never marks bags as used', function () {
    $request = approvedRequest(quantity: 2);
    $item = $request->items()->first();
    $bags = BloodComponent::factory()->released()->count(2)->sequence(fn ($s) => ['component_number' => "B-{$s->index}", 'expires_at' => now()->addDays(10 + $s->index)])->create(['component_type_id' => $this->prc->id]);

    foreach ($bags as $bag) {
        $this->actingAs($this->officer)->post(route('allocations.store', $item), compatible($bag->id))->assertSessionHasNoErrors();
    }

    $this->actingAs($this->officer)->post(route('dispatches.store', $request), [
        'allocation_ids' => [BloodRequestAllocation::query()->first()->id],
        'received_by_name' => 'Kurir RS',
    ])->assertSessionHasNoErrors();

    expect($request->fresh()->status)->toBe('partially_fulfilled')
        ->and($bags[0]->fresh()->status)->toBe('distributed')
        ->and($bags[0]->movements()->where('type', 'distribute')->first()->quantity)->toBe(-1);

    $this->actingAs($this->officer)->post(route('dispatches.store', $request), [
        'allocation_ids' => [BloodRequestAllocation::query()->where('status', 'reserved')->first()->id],
        'received_by_name' => 'Kurir RS',
    ])->assertSessionHasNoErrors();

    $allocations = BloodRequestAllocation::query()->get();

    // Keluar dari UDD ≠ ditransfusikan.
    expect($request->fresh()->status)->toBe('fulfilled')
        ->and($allocations->pluck('hospital_status')->unique()->all())->toBe(['dispatched'])
        ->and($allocations->where('hospital_status', 'used'))->toBeEmpty()
        ->and($item->fresh()->dispatched_quantity)->toBe(2);
});

test('rejecting or closing a request releases reserved bags', function () {
    $request = approvedRequest();
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);
    $this->actingAs($this->officer)->post(route('allocations.store', $request->items()->first()), compatible($bag->id));

    $this->actingAs($this->officer)->post(route('requests.close', $request), ['reason' => 'Pasien dirujuk ke RS lain'])->assertSessionHasNoErrors();

    expect($bag->fresh()->status)->toBe('released')
        ->and(BloodRequestAllocation::query()->first()->status)->toBe('cancelled');
});

test('a reserved bag that becomes unfit cancels its allocation', function () {
    $request = approvedRequest();
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);
    $this->actingAs($this->officer)->post(route('allocations.store', $request->items()->first()), compatible($bag->id));

    app(StockLedger::class)->move($bag, 'unfit', 'unfit', config('stock.in_stock_statuses'), $this->officer, ['reason' => 'Hasil ulang tidak memenuhi syarat']);

    expect(BloodRequestAllocation::query()->first()->status)->toBe('cancelled');
});

test('UDD staff record hospital confirmations with a source and returns need evidence', function () {
    $request = approvedRequest(quantity: 1);
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);
    $this->actingAs($this->officer)->post(route('allocations.store', $request->items()->first()), compatible($bag->id));
    $this->actingAs($this->officer)->post(route('dispatches.store', $request), ['allocation_ids' => [BloodRequestAllocation::query()->first()->id], 'received_by_name' => 'Kurir']);
    $allocation = BloodRequestAllocation::query()->first();

    $this->actingAs($this->officer)->post(route('allocations.confirm', $allocation), ['status' => 'used'])->assertSessionHasErrors('status');
    $this->actingAs($this->officer)->post(route('allocations.confirm', $allocation), ['status' => 'received'])->assertSessionHasErrors('reason');
    $this->actingAs($this->officer)->post(route('allocations.confirm', $allocation), ['status' => 'received', 'reason' => 'Telepon dari bank darah RS (Ns. Rina)'])->assertSessionHasNoErrors();
    $this->actingAs($this->officer)->post(route('allocations.confirm', $allocation), ['status' => 'returned', 'reason' => 'Tidak jadi dipakai'])->assertSessionHasErrors('evidence');

    expect($allocation->fresh()->hospital_status)->toBe('received');
});

test('public requests always wait for verification and never touch stock', function () {
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);
    auth()->logout();

    $this->post(route('public.blood-request.store'), [
        'hospital_name' => 'RS Swasta Belum Terdaftar',
        'requester_name' => 'Keluarga Pasien',
        'requester_relation' => 'Anak',
        'requester_phone' => '0812 1111 2222',
        'urgency' => 'urgent',
        'items' => [['component_type_id' => $this->prc->id, 'abo' => 'O', 'rh' => 'POS', 'quantity' => 2]],
        'consent' => '1',
    ])->assertRedirect(route('public.blood-request.sent'));

    $request = BloodRequest::query()->firstOrFail();
    expect($request->status)->toBe('pending_verification')
        ->and($request->source)->toBe('public')
        ->and($request->requester_phone_masked)->toBe('••••••••2222')
        ->and($bag->fresh()->status)->toBe('released')
        ->and(BloodMovement::query()->whereIn('type', ['reserve', 'distribute'])->exists())->toBeFalse();
});

test('public form requires consent and blocks bots', function () {
    auth()->logout();
    $payload = [
        'hospital_id' => $this->hospital->id, 'requester_name' => 'X', 'requester_relation' => 'Ayah', 'requester_phone' => '081234567890',
        'urgency' => 'urgent', 'items' => [['component_type_id' => $this->prc->id, 'quantity' => 1]],
    ];

    $this->post(route('public.blood-request.store'), $payload)->assertSessionHasErrors('consent');
    $this->post(route('public.blood-request.store'), [...$payload, 'consent' => '1', 'website' => 'http://spam'])->assertSessionHasErrors('website');
    expect(BloodRequest::query()->count())->toBe(0);
});

test('distribution report counts only dispatched allocations', function () {
    $request = approvedRequest(quantity: 2);
    $bags = BloodComponent::factory()->released()->count(2)->sequence(fn ($s) => ['component_number' => "R-{$s->index}", 'expires_at' => now()->addDays(10 + $s->index)])->create(['component_type_id' => $this->prc->id]);

    foreach ($bags as $bag) {
        $this->actingAs($this->officer)->post(route('allocations.store', $request->items()->first()), compatible($bag->id));
    }

    $this->actingAs($this->officer)->post(route('dispatches.store', $request), ['allocation_ids' => [BloodRequestAllocation::query()->first()->id], 'received_by_name' => 'Kurir']);
    $reporter = User::factory()->withPermissions('distribution-reports.export')->create();

    $content = $this->actingAs($reporter)->get(route('requests.report.export'))->streamedContent();

    expect($content)->toContain('R-0')->not->toContain('R-1')->toContain($this->hospital->name);
});

test('dispatch re-checks the request status under lock', function () {
    $request = approvedRequest(quantity: 1);
    $bag = BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);
    $allocation = app(AllocateComponent::class)->handle($request->items()->first(), $bag, ['compatibility' => 'compatible', 'compatibility_method' => 'SOP'], $this->officer);
    $stale = BloodRequest::query()->find($request->id);

    app(TransitionBloodRequest::class)->close($request, $this->officer, 'Pasien dirujuk keluar');

    expect(fn () => app(DispatchAllocations::class)->handle($stale, [$allocation->id], 'Kurir', null, $this->officer))
        ->toThrow(ValidationException::class);
    expect($bag->fresh()->status)->toBe('released');
});
