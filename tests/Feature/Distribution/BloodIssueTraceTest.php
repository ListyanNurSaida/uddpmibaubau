<?php

use App\Actions\Distribution\AllocateComponent;
use App\Actions\Distribution\ConfirmHospitalUsage;
use App\Actions\Distribution\DispatchAllocations;
use App\Actions\Distribution\TransitionBloodRequest;
use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\Hospital;
use App\Models\LabParameter;
use App\Models\MessageTemplate;
use App\Models\RecipientContact;
use App\Models\RecipientMessage;
use App\Models\ReferenceItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    LabParameter::factory()->create();
    $this->prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);
    $this->ffp = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'FFP'], ['name' => 'Fresh Frozen Plasma']);
    $this->rsA = Hospital::factory()->create(['name' => 'RSUD Baubau']);
    $this->rsB = Hospital::factory()->create(['name' => 'RS Siloam']);
    $this->approver = User::factory()->withPermissions('blood-requests.approve')->create(['name' => 'Kepala Shift A']);
    $this->dispatcher = User::factory()->withPermissions('blood-dispatch.create')->create(['name' => 'Petugas Distribusi']);
});

function createIssuedAllocation(
    Hospital $hospital,
    ReferenceItem $componentType,
    string $abo,
    string $bagNumber,
    string $hospitalStatus = 'dispatched',
    ?string $dispatchedAt = null,
    bool $withEvidence = false,
): BloodRequestAllocation {
    $request = BloodRequest::factory()->status('verified')->create([
        'hospital_id' => $hospital->id,
        'patient_reference' => 'RM-RAHASIA-991',
        'patient_initials' => 'AN',
        'indication' => 'Anemia gravis pasca operasi',
        'requester_phone' => '081234567890',
    ]);
    $item = $request->items()->create([
        'component_type_id' => $componentType->id,
        'abo' => $abo,
        'rh' => 'POS',
        'quantity' => 1,
    ]);

    app(TransitionBloodRequest::class)->approve($request, test()->approver, 'Disetujui sesuai SOP');

    $bag = BloodComponent::factory()->released()->create([
        'component_type_id' => $componentType->id,
        'component_number' => $bagNumber,
        'abo' => $abo,
        'rh' => 'POS',
        'expires_at' => now()->addDays(14),
    ]);

    $allocation = app(AllocateComponent::class)->handle(
        $item,
        $bag,
        ['compatibility' => 'compatible', 'compatibility_method' => 'Uji silang'],
        test()->dispatcher,
    );

    $dispatch = app(DispatchAllocations::class)->handle(
        $request->fresh(),
        [$allocation->id],
        'Kurir RS '.$hospital->name,
        'Coolbox standar 2-6C',
        test()->dispatcher,
    );

    if ($dispatchedAt !== null) {
        $dispatch->forceFill(['dispatched_at' => $dispatchedAt])->save();
    }

    if ($withEvidence) {
        Storage::fake('local');
        $path = UploadedFile::fake()->create('bukti-serah-terima.pdf', 50, 'application/pdf')->store('dispatch-evidence', 'local');
        $dispatch->forceFill(['evidence_path' => $path])->save();
    }

    if ($hospitalStatus !== 'dispatched') {
        $confirm = app(ConfirmHospitalUsage::class);
        if ($hospitalStatus === 'used') {
            $confirm->handle($allocation->fresh(), 'received', 'Diterima RS', null, test()->dispatcher);
        }
        if (in_array($hospitalStatus, ['returned', 'discarded'], true)) {
            $confirm->handle($allocation->fresh(), $hospitalStatus, 'Alasan status '.$hospitalStatus, 'usage-evidence/dummy.pdf', test()->dispatcher);
        } else {
            $confirm->handle($allocation->fresh(), $hospitalStatus, 'Konfirmasi RS', null, test()->dispatcher);
        }
    }

    return $allocation->fresh();
}

test('outflow pages require distributions and report permissions', function () {
    $guestUser = User::factory()->create();
    $allocation = createIssuedAllocation($this->rsA, $this->prc, 'O', 'KTG-AUTH-01');

    $this->actingAs($guestUser)->get(route('distributions.index'))->assertForbidden();
    $this->actingAs($guestUser)->get(route('distributions.show', $allocation))->assertForbidden();
    $this->actingAs($guestUser)->get(route('distributions.export'))->assertForbidden();
    $this->actingAs($guestUser)->get(route('distributions.report'))->assertForbidden();
    $this->actingAs($guestUser)->get(route('distributions.report.export'))->assertForbidden();
});

test('outflow list filters by date, hospital, component, blood group, status and displays approval and dispatch info', function () {
    Storage::fake('local');

    $a1 = createIssuedAllocation($this->rsA, $this->prc, 'O', 'KTG-101', 'used', '2026-11-10 09:00:00', withEvidence: true);
    $a2 = createIssuedAllocation($this->rsB, $this->ffp, 'A', 'KTG-202', 'dispatched', '2026-11-20 14:00:00');
    $a3 = createIssuedAllocation($this->rsA, $this->prc, 'B', 'KTG-303', 'returned', '2026-11-22 10:00:00');
    $a4 = createIssuedAllocation($this->rsB, $this->prc, 'AB', 'KTG-404', 'discarded', '2026-11-25 11:00:00');
    $a5 = createIssuedAllocation($this->rsA, $this->prc, 'O', 'KTG-505', 'received', '2026-11-26 08:30:00');

    $viewer = User::factory()->withPermissions('distributions.view', 'recipient-communications.create')->create();

    $this->actingAs($viewer)
        ->get(route('distributions.index', [
            'from' => '2026-11-09',
            'to' => '2026-11-15',
            'hospital_id' => $this->rsA->id,
            'component_type_id' => $this->prc->id,
            'abo' => 'O',
            'hospital_status' => 'used',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('distributions/index')
            ->has('records.data', 1)
            ->where('records.data.0.id', $a1->id)
            ->where('records.data.0.component_number', 'KTG-101')
            ->where('records.data.0.hospital', 'RSUD Baubau')
            ->where('records.data.0.approved_by', 'Kepala Shift A')
            ->where('records.data.0.dispatcher_name', 'Petugas Distribusi')
            ->where('records.data.0.has_dispatch_evidence', true)
            ->where('records.data.0.patient', '•••••••••••991')
            ->where('records.data.0.hospital_status', 'used')
            ->where('records.data.0.can_communicate', true));

    // Filter unconfirmed/dispatched hanya menampilkan status belum dikonfirmasi RS
    $this->actingAs($viewer)
        ->get(route('distributions.index', ['hospital_status' => 'unconfirmed']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.id', $a2->id)
            ->where('records.data.0.can_communicate', false));

    // Returned & discarded tidak memenuhi syarat komunikasi WhatsApp/SMS
    $this->actingAs($viewer)
        ->get(route('distributions.index', ['hospital_status' => 'returned']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.id', $a3->id)
            ->where('records.data.0.can_communicate', false));

    $this->actingAs($viewer)
        ->get(route('distributions.index', ['hospital_status' => 'discarded']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.id', $a4->id)
            ->where('records.data.0.can_communicate', false));

    $this->actingAs($viewer)
        ->get(route('distributions.index', ['hospital_status' => 'received']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.id', $a5->id)
            ->where('records.data.0.can_communicate', true));

    // User dengan distributions.view bisa mengunduh bukti serah terima
    $this->actingAs($viewer)->get(route('dispatches.evidence.show', $a1->dispatch_id))->assertOk();
});

test('detail view shows complete timeline, restricts patient identity by permission, and gates messaging by status', function () {
    $allocation = createIssuedAllocation($this->rsA, $this->prc, 'O', 'KTG-TL-01', 'received');

    // Simulasikan log komunikasi penerima terkait alokasi ini
    $contact = RecipientContact::query()->create([
        'blood_request_id' => $allocation->blood_request_id,
        'name' => 'Keluarga Pasien',
        'relation' => 'Istri',
        'phone' => '081299990000',
        'legal_basis' => 'request_form_consent',
        'verification_method' => 'hospital_confirmed',
        'verified_by' => $this->dispatcher->id,
        'verified_at' => now(),
    ]);
    $template = MessageTemplate::query()->create([
        'code' => 'NOTIF-TEST',
        'name' => 'Notifikasi Pemakaian',
        'channel' => 'whatsapp',
        'purpose' => 'usage_notification',
        'body' => 'Pemberitahuan penggunaan darah.',
        'status' => 'approved',
        'version' => 1,
        'created_by' => $this->approver->id,
    ]);
    $message = RecipientMessage::query()->create([
        'blood_request_id' => $allocation->blood_request_id,
        'recipient_contact_id' => $contact->id,
        'message_template_id' => $template->id,
        'template_version' => 1,
        'channel' => 'whatsapp',
        'driver' => 'log',
        'body' => 'Darah telah diterima di RS.',
        'to_masked' => '••••••••0000',
        'allocation_ids' => [$allocation->id],
        'usage_status' => 'received',
        'queued_at' => now(),
        'created_by' => $this->dispatcher->id,
    ]);
    $message->forceFill(['status' => 'sent', 'sent_at' => now()])->save();

    $restrictedViewer = User::factory()->withPermissions('distributions.view', 'recipient-communications.create')->create();
    $patientViewer = User::factory()->withPermissions('distributions.view', 'distributions.view-patient')->create();

    $this->actingAs($restrictedViewer)
        ->get(route('distributions.show', $allocation))
        ->assertInertia(fn (Assert $page) => $page
            ->component('distributions/show')
            ->where('can.view_patient', false)
            ->where('can.communicate', true)
            ->where('request_summary.patient_reference', '•••••••••••991')
            ->where('request_summary.patient_initials', null)
            ->where('request_summary.indication', null)
            ->where('request_summary.approved_by', 'Kepala Shift A')
            ->where('issue.dispatcher_name', 'Petugas Distribusi')
            ->where('timeline', fn ($events) => collect($events)->pluck('event')->contains('approve')
                && collect($events)->pluck('event')->contains('allocated')
                && collect($events)->pluck('event')->contains('dispatched')
                && collect($events)->pluck('event')->contains('hospital_received')
                && collect($events)->pluck('event')->contains('communication_sent')));

    // Petugas berizin view-patient melihat data pasien utuh, namun tanpa recipient-communications.create tombol pesan nonaktif
    $this->actingAs($patientViewer)
        ->get(route('distributions.show', $allocation))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.view_patient', true)
            ->where('can.communicate', false)
            ->where('request_summary.patient_reference', 'RM-RAHASIA-991')
            ->where('request_summary.patient_initials', 'AN')
            ->where('request_summary.indication', 'Anemia gravis pasca operasi'));
});

test('usage report aggregates statuses and supports audited xlsx, pdf, and csv exports', function () {
    createIssuedAllocation($this->rsA, $this->prc, 'O', 'KTG-RPT-1', 'dispatched', now()->toDateTimeString());
    createIssuedAllocation($this->rsA, $this->prc, 'O', 'KTG-RPT-2', 'received', now()->toDateTimeString());
    createIssuedAllocation($this->rsA, $this->prc, 'A', 'KTG-RPT-3', 'used', now()->toDateTimeString());
    $returned = createIssuedAllocation($this->rsB, $this->ffp, 'B', 'KTG-RPT-4', 'returned', now()->toDateTimeString());
    $returned->forceFill(['return_received_at' => now()])->save();
    createIssuedAllocation($this->rsB, $this->prc, 'AB', 'KTG-RPT-5', 'discarded', now()->toDateTimeString());

    $analyst = User::factory()->withPermissions(
        'distributions.view',
        'distributions.export',
        'distribution-reports.view',
        'distribution-reports.export',
    )->create();

    $this->actingAs($analyst)
        ->get(route('distributions.report', ['from' => now()->subDay()->toDateString(), 'to' => now()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('distributions/report')
            ->where('report.total', 5)
            ->where('report.unconfirmed', 1)
            ->where('report.received', 1)
            ->where('report.used', 1)
            ->where('report.returned', 1)
            ->where('report.returned_received', 1)
            ->where('report.discarded', 1)
            ->has('report.byHospitalStatus', 5));

    // Ekspor daftar & laporan dalam CSV, XLSX, dan PDF + AuditLog tercatat
    $this->actingAs($analyst)->get(route('distributions.export', ['format' => 'csv', 'hospital_id' => $this->rsA->id]))->assertOk();
    $this->actingAs($analyst)->get(route('distributions.export', ['format' => 'xlsx']))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->actingAs($analyst)->get(route('distributions.report.export', ['format' => 'pdf', 'from' => now()->subDay()->toDateString(), 'to' => now()->toDateString()]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect(AuditLog::query()->where('event', 'distributions.exported')->count())->toBe(2)
        ->and(AuditLog::query()->where('event', 'distribution_usage_reports.exported')->count())->toBe(1);
});
