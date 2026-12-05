<?php

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\BloodDispatch;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\BloodRequestItem;
use App\Models\BloodUnit;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Models\Target;
use App\Models\TargetPeriod;
use App\Models\User;
use App\Services\Target\TargetMetricCalculator;
use Illuminate\Support\Carbon;

test('target routes enforce authorization', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('targets.index'))->assertForbidden();
    $this->actingAs($user)->get(route('targets.periods.index'))->assertForbidden();
    $this->actingAs($user)->post(route('targets.store'), [])->assertForbidden();
    $this->actingAs($user)->get(route('targets.export'))->assertForbidden();
});

test('weekly target periods follow configured week start day', function () {
    $user = grantPermissions(User::factory()->create(), 'targets.view', 'targets.create', 'targets.approve');

    $this->actingAs($user)->put(route('targets.periods.week-start'), ['week_starts_on' => 0])->assertRedirect();

    // 2026-11-29 adalah hari Minggu -> jika week_starts_on = 0 (Minggu), periode dimulai 2026-11-29 s.d. 2026-12-05.
    $this->actingAs($user)->post(route('targets.periods.store'), [
        'period_type' => 'weekly',
        'reference_date' => '2026-11-29',
    ])->assertRedirect();

    $period = TargetPeriod::query()->latest('id')->firstOrFail();

    expect($period->starts_on->toDateString())->toBe('2026-11-29')
        ->and($period->ends_on->toDateString())->toBe('2026-12-05')
        ->and($period->week_starts_on)->toBe(0);
});

test('target lifecycle supports approval and versioned revisions with audit log', function () {
    $author = grantPermissions(User::factory()->create(), 'targets.view', 'targets.create', 'targets.update', 'targets.export');
    $approver = grantPermissions(User::factory()->create(), 'targets.view', 'targets.approve', 'targets.reject');

    $period = TargetPeriod::query()->create([
        'code' => '2026-11',
        'name' => 'November 2026',
        'period_type' => 'monthly',
        'starts_on' => '2026-11-01',
        'ends_on' => '2026-11-30',
        'week_starts_on' => 1,
        'status' => 'open',
    ]);

    $this->actingAs($author)->post(route('targets.store'), [
        'target_period_id' => $period->id,
        'metric_key' => 'donor_voluntary',
        'title' => 'Target Donasi Sukarela Nov 2026',
        'unit' => 'donasi',
        'comparison_mode' => 'at_least',
        'target_value' => 100,
    ])->assertRedirect();

    $target = Target::query()->firstOrFail();
    expect($target->status)->toBe('draft')->and($target->version)->toBe(1);

    $this->actingAs($author)->post(route('targets.submit', $target))->assertRedirect();
    expect($target->fresh()->status)->toBe('pending_approval');

    $this->actingAs($approver)->post(route('targets.approve', $target), ['note' => 'Sesuai RKA UDD'])->assertRedirect();
    expect($target->fresh()->status)->toBe('approved');

    // Usulan revisi target yang sudah disetujui
    $this->actingAs($author)->post(route('targets.revisions.store', $target), [
        'new_value' => 150,
        'change_reason' => 'Tambahan jadwal mobil unit instansi',
    ])->assertRedirect();

    $revision = $target->revisions()->firstOrFail();
    expect($revision->version)->toBe(2)->and($revision->status)->toBe('pending');

    $this->actingAs($approver)->post(route('targets.revisions.approve', $revision), ['note' => 'Disetujui pimpinan'])->assertRedirect();

    $target->refresh();
    expect($target->target_value)->toBe(150.0)
        ->and($target->version)->toBe(2)
        ->and(AuditLog::query()->where('event', 'targets.revision_approved')->where('auditable_id', $target->id)->exists())->toBeTrue();

    $export = $this->actingAs($author)->get(route('targets.export', ['period_id' => $period->id]));
    $export->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    expect($export->streamedContent())->toContain('Target Donasi Sukarela Nov 2026');
});

test('target metric calculator computes donor, distribution, and activity realizations without double counting', function () {
    $period = TargetPeriod::query()->create([
        'code' => '2026-11-CALC',
        'name' => 'November 2026',
        'period_type' => 'monthly',
        'starts_on' => '2026-11-01',
        'ends_on' => '2026-11-30',
        'week_starts_on' => 1,
        'status' => 'open',
    ]);

    $bagType = ReferenceItem::query()->create(['type' => 'bag-types', 'code' => 'SGL', 'name' => 'Single']);
    $componentType = ReferenceItem::query()->create(['type' => 'blood-components', 'code' => 'PRC', 'name' => 'Packed Red Cells']);

    $donorVol = Donor::factory()->create(['blood_group' => 'O', 'rhesus' => 'POS']);
    $donorRep = Donor::factory()->create(['blood_group' => 'A', 'rhesus' => 'POS']);

    $screeningVol1 = DonorScreening::factory()->create(['donor_id' => $donorVol->id, 'category' => 'voluntary', 'decision' => 'eligible']);
    $screeningVol2 = DonorScreening::factory()->create(['donor_id' => $donorVol->id, 'category' => 'voluntary', 'decision' => 'eligible']);
    $screeningRep1 = DonorScreening::factory()->create(['donor_id' => $donorRep->id, 'category' => 'replacement', 'decision' => 'eligible']);
    $screeningRep2 = DonorScreening::factory()->create(['donor_id' => $donorRep->id, 'category' => 'replacement', 'decision' => 'eligible']);
    $screeningRep3 = DonorScreening::factory()->create(['donor_id' => $donorRep->id, 'category' => 'replacement', 'decision' => 'eligible']);

    // 2 donasi selesai oleh donor yang sama (1 pendonor unik, 2 donasi selesai) + 1 incomplete + 1 voided
    Donation::factory()->create([
        'donor_id' => $donorVol->id, 'screening_id' => $screeningVol1->id, 'bag_type_id' => $bagType->id,
        'category' => 'voluntary', 'status' => 'completed', 'started_at' => Carbon::parse('2026-11-05 09:00'),
    ]);
    $don2 = Donation::factory()->create([
        'donor_id' => $donorVol->id, 'screening_id' => $screeningVol2->id, 'bag_type_id' => $bagType->id,
        'category' => 'voluntary', 'status' => 'completed', 'started_at' => Carbon::parse('2026-11-20 09:00'),
    ]);
    Donation::factory()->create([
        'donor_id' => $donorRep->id, 'screening_id' => $screeningRep1->id, 'bag_type_id' => $bagType->id,
        'category' => 'replacement', 'status' => 'completed', 'started_at' => Carbon::parse('2026-11-10 10:00'),
    ]);
    Donation::factory()->create([
        'donor_id' => $donorRep->id, 'screening_id' => $screeningRep2->id, 'bag_type_id' => $bagType->id,
        'category' => 'replacement', 'status' => 'incomplete', 'started_at' => Carbon::parse('2026-11-12 10:00'),
    ]);
    Donation::factory()->create([
        'donor_id' => $donorRep->id, 'screening_id' => $screeningRep3->id, 'bag_type_id' => $bagType->id,
        'category' => 'replacement', 'status' => 'voided', 'started_at' => Carbon::parse('2026-11-14 10:00'),
    ]);

    // Distribusi: 1 RS, 2 kantong disalurkan, waktu respons 30 menit
    $hospital = Hospital::factory()->create();
    $bloodUnit = BloodUnit::query()->create([
        'donation_id' => $don2->id, 'bag_number' => $don2->bag_number, 'abo' => 'O', 'rh' => 'POS',
        'collected_at' => Carbon::parse('2026-11-20 09:30'), 'status' => 'processed',
    ]);
    $comp = new BloodComponent;
    $comp->forceFill([
        'blood_unit_id' => $bloodUnit->id, 'component_number' => $don2->bag_number.'-PRC',
        'component_type_id' => $componentType->id, 'abo' => 'O', 'rh' => 'POS', 'status' => 'dispatched',
        'produced_at' => Carbon::parse('2026-11-20 12:00'), 'expires_at' => Carbon::parse('2026-12-20 12:00'),
    ])->save();

    $req = new BloodRequest;
    $req->forceFill([
        'source' => 'hospital', 'status' => 'fulfilled', 'hospital_id' => $hospital->id,
        'urgency' => 'normal', 'requester_name' => 'RSUD',
        'request_number' => 'REQ-2026-0001',
        'created_at' => Carbon::parse('2026-11-21 08:00'),
        'verified_at' => Carbon::parse('2026-11-21 08:30'),
    ])->save();

    $reqItem = new BloodRequestItem;
    $reqItem->forceFill([
        'blood_request_id' => $req->id, 'component_type_id' => $componentType->id, 'abo' => 'O', 'rh' => 'POS',
        'quantity' => 2, 'dispatched_quantity' => 1,
    ])->save();
    $dispatch = BloodDispatch::query()->create([
        'dispatch_number' => 'SJ-2026-0001', 'blood_request_id' => $req->id, 'hospital_id' => $hospital->id,
        'dispatched_at' => Carbon::parse('2026-11-21 09:00'), 'received_by_name' => 'Perawat',
    ]);
    $alloc = new BloodRequestAllocation;
    $alloc->forceFill([
        'blood_request_id' => $req->id, 'blood_request_item_id' => $reqItem->id, 'blood_component_id' => $comp->id,
        'status' => 'dispatched', 'compatibility' => 'compatible', 'reserved_at' => Carbon::parse('2026-11-21 08:45'),
        'dispatch_id' => $dispatch->id,
    ])->save();

    // Kegiatan: 1 terbit, 1 draft (draft tidak dihitung)
    Activity::query()->create([
        'code' => 'KEG-2026-0001', 'title' => 'Donor Kampus', 'slug' => 'donor-kampus',
        'activity_type' => 'donor_drive', 'starts_at' => Carbon::parse('2026-11-15 08:00'), 'ends_at' => Carbon::parse('2026-11-15 13:00'),
        'location_name' => 'Kampus', 'status' => 'published', 'published_at' => Carbon::parse('2026-11-15 14:00'),
    ]);
    Activity::query()->create([
        'code' => 'KEG-2026-0002', 'title' => 'Draf Sosialisasi', 'slug' => 'draf-sosialisasi',
        'activity_type' => 'socialization', 'starts_at' => Carbon::parse('2026-11-16 08:00'), 'ends_at' => Carbon::parse('2026-11-16 10:00'),
        'location_name' => 'Aula', 'status' => 'draft',
    ]);

    $calc = app(TargetMetricCalculator::class);

    $makeTarget = fn (string $key, array $extra = []) => Target::query()->create(array_merge([
        'target_period_id' => $period->id,
        'metric_key' => $key,
        'title' => $key,
        'unit' => config("targets.metrics.{$key}.unit"),
        'comparison_mode' => config("targets.metrics.{$key}.comparison_mode"),
        'target_value' => 10,
        'status' => 'approved',
    ], $extra));

    expect($calc->evaluate($makeTarget('donor_total'))['actual_value'])->toBe(2.0)
        ->and($calc->evaluate($makeTarget('donation_completed'))['actual_value'])->toBe(3.0)
        ->and($calc->evaluate($makeTarget('donor_voluntary'))['actual_value'])->toBe(2.0)
        ->and($calc->evaluate($makeTarget('donor_replacement'))['actual_value'])->toBe(1.0)
        ->and($calc->evaluate($makeTarget('donor_blood_group', ['scope_blood_group' => 'O']))['actual_value'])->toBe(2.0)
        ->and($calc->evaluate($makeTarget('distribution_units'))['actual_value'])->toBe(1.0)
        ->and($calc->evaluate($makeTarget('distribution_hospitals'))['actual_value'])->toBe(1.0)
        ->and($calc->evaluate($makeTarget('request_response_minutes'))['actual_value'])->toBe(30.0)
        ->and($calc->evaluate($makeTarget('request_fulfillment_rate'))['actual_value'])->toBe(50.0)
        ->and($calc->evaluate($makeTarget('activity_count'))['actual_value'])->toBe(1.0);
});

test('target inertia pages render for authorised user', function () {
    $user = grantPermissions(User::factory()->create(), 'targets.view', 'targets.create', 'targets.update');

    $period = TargetPeriod::query()->create([
        'code' => '2026-11-UI', 'name' => 'Nov 2026', 'period_type' => 'monthly',
        'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30', 'week_starts_on' => 1, 'status' => 'open',
    ]);
    $target = Target::query()->create([
        'target_period_id' => $period->id, 'metric_key' => 'donor_total', 'title' => 'Target UI',
        'unit' => 'pendonor', 'comparison_mode' => 'at_least', 'target_value' => 50, 'status' => 'draft',
    ]);

    $this->actingAs($user)->get(route('targets.index'))->assertOk()->assertInertia(fn ($page) => $page->component('targets/index'));
    $this->actingAs($user)->get(route('targets.periods.index'))->assertOk()->assertInertia(fn ($page) => $page->component('targets/periods'));
    $this->actingAs($user)->get(route('targets.create'))->assertOk()->assertInertia(fn ($page) => $page->component('targets/form'));
    $this->actingAs($user)->get(route('targets.show', $target))->assertOk()->assertInertia(fn ($page) => $page->component('targets/show'));
    $this->actingAs($user)->get(route('targets.edit', $target))->assertOk()->assertInertia(fn ($page) => $page->component('targets/form'));
});
