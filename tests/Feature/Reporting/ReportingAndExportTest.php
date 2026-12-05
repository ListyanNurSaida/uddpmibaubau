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
use App\Models\Employee;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Models\ReportExport;
use App\Models\Target;
use App\Models\TargetPeriod;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('reporting and export routes enforce authorization', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
    $this->actingAs($user)->get(route('reports.export'))->assertForbidden();
    $this->actingAs($user)->post(route('reports.exports.store'), ['module' => 'donors', 'format' => 'xlsx'])->assertForbidden();
    $this->actingAs($user)->get(route('employees.export'))->assertForbidden();
    $this->actingAs($user)->get(route('audit.export'))->assertForbidden();
});

test('shared exporter generates valid xlsx and pdf files for employees, audit, donors, targets, and summary', function () {
    $user = grantPermissions(
        User::factory()->create(),
        'reports.view', 'reports.export', 'reports.print',
        'employees.view', 'employees.export',
        'audit.view', 'audit.export',
        'donors.view', 'donors.export',
    );

    Employee::factory()->create(['name' => 'Budi Santoso', 'employee_number' => 'EMP-001']);
    Donor::factory()->create(['name' => 'Siti Aminah', 'blood_group' => 'O', 'rhesus' => 'POS']);

    // XLSX Pegawai (valid zip OOXML)
    $xlsxResp = $this->actingAs($user)->get(route('employees.export', ['format' => 'xlsx']));
    $xlsxResp->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmp = tempnam(sys_get_temp_dir(), 'test_xlsx_');
    file_put_contents($tmp, $xlsxResp->getContent());
    $zip = new ZipArchive;
    expect($zip->open($tmp))->toBeTrue();
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    @unlink($tmp);

    expect($sheetXml)->toContain('Budi Santoso')->toContain('EMP-001');

    // PDF Log Audit
    $pdfResp = $this->actingAs($user)->get(route('audit.export', ['format' => 'pdf']));
    $pdfResp->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdfResp->getContent())->toStartWith('%PDF-1.4')->toContain('%%EOF');

    // XLSX Donor
    $donorXlsx = $this->actingAs($user)->get(route('donors.export', ['format' => 'xlsx']));
    $donorXlsx->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    expect(AuditLog::query()->where('event', 'employees.exported')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'audit.exported')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'donors.exported')->exists())->toBeTrue();
});

test('queued export runs in job, sends in-app notification, and restricts download to owner with permission', function () {
    Storage::fake('local');

    $owner = grantPermissions(User::factory()->create(), 'reports.view', 'donors.export');
    $otherUser = grantPermissions(User::factory()->create(), 'reports.view', 'donors.export');
    Donor::factory()->create(['name' => 'Pendonor Antrean']);

    $this->actingAs($owner)->post(route('reports.exports.store'), [
        'module' => 'donors',
        'format' => 'xlsx',
    ])->assertRedirect();

    $export = ReportExport::query()->firstOrFail();

    expect($export->status)->toBe('completed')
        ->and($export->row_count)->toBe(1)
        ->and(Storage::disk('local')->exists((string) $export->file_path))->toBeTrue()
        ->and($owner->notifications()->count())->toBe(1);

    // Pemilik dapat mengunduh
    $this->actingAs($owner)->get(route('reports.exports.download', $export))->assertOk();

    // Pengguna lain ditolak (403)
    $this->actingAs($otherUser)->get(route('reports.exports.download', $export))->assertForbidden();

    expect(AuditLog::query()->where('event', 'reports.queued_export_downloaded')->exists())->toBeTrue();
});

test('reporting dashboard builds all 12 charts with metric definitions and permission-gated drilldowns', function () {
    $limitedUser = grantPermissions(User::factory()->create(), 'reports.view');
    $fullUser = grantPermissions(
        User::factory()->create(),
        'reports.view', 'reports.export', 'donors.view', 'donor-reports.view',
        'donations.view', 'distribution-reports.view', 'blood-requests.view',
        'blood-stock.view', 'targets.view', 'activities.view', 'logistic-stock.view',
    );

    // Data transaksi minimal untuk memverifikasi metrik
    $bagType = ReferenceItem::query()->create(['type' => 'bag-types', 'code' => 'SGL', 'name' => 'Single']);
    $compType = ReferenceItem::query()->create(['type' => 'blood-components', 'code' => 'PRC', 'name' => 'Packed Red Cells']);
    $donor = Donor::factory()->create(['blood_group' => 'A', 'rhesus' => 'POS']);
    $screening = DonorScreening::factory()->create(['donor_id' => $donor->id, 'category' => 'voluntary', 'decision' => 'eligible']);
    $donation = Donation::factory()->create([
        'donor_id' => $donor->id, 'screening_id' => $screening->id, 'bag_type_id' => $bagType->id,
        'category' => 'voluntary', 'status' => 'completed', 'started_at' => now(),
    ]);
    $unit = BloodUnit::query()->create([
        'donation_id' => $donation->id, 'bag_number' => $donation->bag_number,
        'abo' => 'A', 'rh' => 'POS', 'collected_at' => now(), 'status' => 'processed',
    ]);
    $comp = new BloodComponent;
    $comp->forceFill([
        'blood_unit_id' => $unit->id, 'component_number' => $donation->bag_number.'-PRC',
        'component_type_id' => $compType->id, 'abo' => 'A', 'rh' => 'POS',
        'status' => 'dispatched', 'produced_at' => now(), 'expires_at' => now()->addDays(20),
    ])->save();

    $hospital = Hospital::factory()->create(['name' => 'RSUD Baubau']);
    $req = new BloodRequest;
    $req->forceFill([
        'source' => 'hospital', 'status' => 'fulfilled', 'hospital_id' => $hospital->id,
        'urgency' => 'normal', 'requester_name' => 'RSUD', 'request_number' => 'REQ-RPT-1',
        'created_at' => now(),
    ])->save();
    $reqItem = new BloodRequestItem;
    $reqItem->forceFill(['blood_request_id' => $req->id, 'component_type_id' => $compType->id, 'quantity' => 1, 'dispatched_quantity' => 1])->save();
    $dispatch = BloodDispatch::query()->create([
        'dispatch_number' => 'SJ-RPT-1', 'blood_request_id' => $req->id, 'hospital_id' => $hospital->id,
        'dispatched_at' => now(), 'received_by_name' => 'Perawat',
    ]);
    $alloc = new BloodRequestAllocation;
    $alloc->forceFill([
        'blood_request_id' => $req->id, 'blood_request_item_id' => $reqItem->id, 'blood_component_id' => $comp->id,
        'status' => 'dispatched', 'compatibility' => 'compatible', 'reserved_at' => now(), 'dispatch_id' => $dispatch->id,
    ])->save();

    $period = TargetPeriod::query()->create([
        'code' => 'RPT-M', 'name' => 'Bulan Ini', 'period_type' => 'monthly',
        'starts_on' => today()->startOfMonth()->toDateString(), 'ends_on' => today()->endOfMonth()->toDateString(),
        'week_starts_on' => 1, 'status' => 'open',
    ]);
    Target::query()->create([
        'target_period_id' => $period->id, 'metric_key' => 'donation_completed', 'title' => 'Target Donasi',
        'unit' => 'donasi', 'comparison_mode' => 'at_least', 'target_value' => 10, 'status' => 'approved',
    ]);
    Activity::query()->create([
        'code' => 'KEG-RPT-1', 'title' => 'Donor Publik', 'slug' => 'donor-publik-rpt',
        'activity_type' => 'donor_drive', 'starts_at' => now(), 'ends_at' => now()->addHour(),
        'location_name' => 'Alun-alun', 'status' => 'published',
    ]);

    // Pengguna tanpa izin modul tidak melihat tautan drill-down modul tersebut
    $this->actingAs($limitedUser)->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/index')
            ->has('analytics.charts', 12)
            ->where('analytics.charts.0.drilldown', null)
            ->where('analytics.charts.5.drilldown', null)
        );

    // Pengguna berizin penuh melihat seluruh 12 grafik + definisi + drilldown
    $this->actingAs($fullUser)->get(route('reports.index', ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/index')
            ->has('analytics.charts', 12)
            ->where('analytics.summary.completed_donations', 1)
            ->where('analytics.summary.dispatched_units', 1)
            ->where('analytics.charts.0.drilldown.label', 'Lihat data pendonor')
            ->where('analytics.charts.5.points.0.label', 'RSUD Baubau')
        );

    // Ekspor ringkasan analitik PDF & XLSX
    $this->actingAs($fullUser)->get(route('reports.export', ['format' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->actingAs($fullUser)->get(route('reports.export', ['format' => 'pdf']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});
