<?php

use App\Models\AttendanceCorrection;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\BloodUnit;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\Employee;
use App\Models\Hospital;
use App\Models\LabTest;
use App\Models\LeaveRequest;
use App\Models\ReferenceItem;
use App\Models\Role;
use App\Models\Signatory;
use App\Models\User;
use App\Models\WorkUnit;

/*
 * Setiap route internal Task 2 wajib menolak pengguna tanpa permission,
 * termasuk bila diakses langsung tanpa melalui menu.
 */
dataset('protected routes', [
    'daftar pegawai' => fn () => ['get', route('employees.index')],
    'form tambah pegawai' => fn () => ['get', route('employees.create')],
    'simpan pegawai' => fn () => ['post', route('employees.store')],
    'form ubah pegawai' => fn () => ['get', route('employees.edit', Employee::factory()->create())],
    'ubah pegawai' => fn () => ['put', route('employees.update', Employee::factory()->create())],
    'hapus pegawai' => fn () => ['delete', route('employees.destroy', Employee::factory()->create())],
    'detail pegawai lain' => fn () => ['get', route('employees.show', Employee::factory()->create())],
    'catat mutasi' => fn () => ['post', route('employees.mutations.store', Employee::factory()->create())],
    'buat akun' => fn () => ['post', route('employees.account.store', Employee::factory()->create())],
    'atur hak akses' => fn () => ['put', route('employees.account.access', Employee::factory()->withUser()->create())],
    'nonaktifkan akun' => fn () => ['post', route('employees.account.deactivate', Employee::factory()->withUser()->create())],
    'aktifkan akun' => fn () => ['post', route('employees.account.activate', Employee::factory()->withUser()->create())],
    'paksa keluar' => fn () => ['post', route('employees.account.force-logout', Employee::factory()->withUser()->create())],
    'master kepegawaian' => fn () => ['get', route('employees.masters.index', 'positions')],
    'tambah master' => fn () => ['post', route('employees.masters.store', 'work-units')],
    'ubah master' => fn () => ['put', route('employees.masters.update', ['work-units', WorkUnit::factory()->create()->id])],
    'hapus master' => fn () => ['delete', route('employees.masters.destroy', ['work-units', WorkUnit::factory()->create()->id])],
    'daftar role' => fn () => ['get', route('access.roles.index')],
    'form role' => fn () => ['get', route('access.roles.create')],
    'simpan role' => fn () => ['post', route('access.roles.store')],
    'ubah role' => fn () => ['put', route('access.roles.update', Role::factory()->create())],
    'hapus role' => fn () => ['delete', route('access.roles.destroy', Role::factory()->create())],
    'salin hak akses' => fn () => ['get', route('access.copy.create')],
    'pratinjau salin' => fn () => ['post', route('access.copy.preview')],
    'terapkan salin' => fn () => ['post', route('access.copy.store')],
    'absen saya' => fn () => ['get', route('attendance.my')],
    'absen masuk' => fn () => ['post', route('attendance.check-in')],
    'absen pulang' => fn () => ['post', route('attendance.check-out')],
    'daftar izin' => fn () => ['get', route('attendance.leave-requests.index')],
    'ajukan izin' => fn () => ['post', route('attendance.leave-requests.store')],
    'setujui izin' => fn () => ['post', route('attendance.leave-requests.approve', LeaveRequest::factory()->create())],
    'tolak izin' => fn () => ['post', route('attendance.leave-requests.reject', LeaveRequest::factory()->create())],
    'daftar koreksi' => fn () => ['get', route('attendance.corrections.index')],
    'ajukan koreksi' => fn () => ['post', route('attendance.corrections.store')],
    'setujui koreksi' => fn () => ['post', route('attendance.corrections.approve', AttendanceCorrection::factory()->create())],
    'rekap absensi' => fn () => ['get', route('attendance.recap')],
    'ekspor absensi' => fn () => ['get', route('attendance.recap.export')],
    'pengaturan absensi' => fn () => ['get', route('attendance.settings.index')],
    'ubah pengaturan absensi' => fn () => ['put', route('attendance.settings.update')],
    'tambah lokasi kerja' => fn () => ['post', route('attendance.settings.locations.store')],
    'tambah shift' => fn () => ['post', route('attendance.settings.shifts.store')],
    'tambah hari libur' => fn () => ['post', route('attendance.settings.holidays.store')],
    'daftar pendonor' => fn () => ['get', route('donors.index')],
    'simpan pendonor' => fn () => ['post', route('donors.store')],
    'profil pendonor' => fn () => ['get', route('donors.show', Donor::factory()->create())],
    'ubah pendonor' => fn () => ['put', route('donors.update', Donor::factory()->create())],
    'ekspor pendonor' => fn () => ['get', route('donors.export')],
    'gabung pendonor' => fn () => ['post', route('donors.merge.store', Donor::factory()->create())],
    'cek duplikat' => fn () => ['get', route('donors.check-duplicates')],
    'skrining baru' => fn () => ['post', route('screenings.store', Donor::factory()->create())],
    'detail skrining' => fn () => ['get', route('screenings.show', DonorScreening::factory()->create())],
    'daftar donasi' => fn () => ['get', route('donations.index')],
    'catat donasi' => fn () => ['post', route('donations.store', DonorScreening::factory()->create())],
    'batalkan donasi' => fn () => ['post', route('donations.void', Donation::factory()->create())],
    'cetak label' => fn () => ['get', route('donations.label', Donation::factory()->create())],
    'catat observasi' => fn () => ['post', route('donations.observations.store', Donation::factory()->create())],
    'ekspor donasi' => fn () => ['get', route('donations.export')],
    'laporan donor' => fn () => ['get', route('donors.report')],
    'pengaturan skrining' => fn () => ['get', route('settings.screening-items.index')],
    'tambah item skrining' => fn () => ['post', route('settings.screening-items.store')],
    'daftar kerja lab' => fn () => ['get', route('lab.index')],
    'input hasil lab' => fn () => ['post', route('lab.tests.store', BloodUnit::factory()->create())],
    'hasil lab' => fn () => ['get', route('lab.tests.show', LabTest::factory()->create())],
    'validasi lab' => fn () => ['post', route('lab.tests.validate', LabTest::factory()->create())],
    'parameter lab' => fn () => ['get', route('settings.lab-parameters.index')],
    'dashboard stok' => fn () => ['get', route('stock.dashboard')],
    'olah kantong' => fn () => ['post', route('stock.processing.store', BloodUnit::factory()->create())],
    'daftar kantong' => fn () => ['get', route('stock.components.index')],
    'rilis kantong' => fn () => ['post', route('stock.components.release', BloodComponent::factory()->create())],
    'serah terima kantong' => fn () => ['post', route('dispatches.store', BloodRequest::factory()->create())],
    'musnahkan kantong' => fn () => ['post', route('stock.components.discard', BloodComponent::factory()->create())],
    'ajukan penyesuaian' => fn () => ['post', route('stock.adjustments.store', BloodComponent::factory()->create())],
    'kartu stok' => fn () => ['get', route('stock.card')],
    'ekspor stok' => fn () => ['get', route('stock.components.export')],
    'catat suhu' => fn () => ['post', route('stock.temperatures.store')],
    'pengaturan stok' => fn () => ['put', route('settings.stock.update')],
    'pengaturan umum' => fn () => ['get', route('settings.general.index')],
    'ubah profil UDD' => fn () => ['put', route('settings.general.profile')],
    'ubah pengaturan sistem' => fn () => ['put', route('settings.general.system')],
    'unggah aset identitas' => fn () => ['post', route('settings.general.assets.upload', 'logo')],
    'master data' => fn () => ['get', route('settings.master-data.index')],
    'tambah master data' => fn () => ['post', route('settings.master-data.store', 'letter-categories')],
    'ubah master data' => fn () => ['put', route('settings.master-data.update', ['letter-categories', ReferenceItem::factory()->create(['type' => 'letter-categories'])])],
    'hapus master data' => fn () => ['delete', route('settings.master-data.destroy', ['letter-categories', ReferenceItem::factory()->create(['type' => 'letter-categories'])])],
    'daftar faskes' => fn () => ['get', route('settings.hospitals.index')],
    'tambah faskes' => fn () => ['post', route('settings.hospitals.store')],
    'ubah faskes' => fn () => ['put', route('settings.hospitals.update', Hospital::factory()->create())],
    'hapus faskes' => fn () => ['delete', route('settings.hospitals.destroy', Hospital::factory()->create())],
    'ekspor faskes' => fn () => ['get', route('settings.hospitals.export')],
    'daftar penandatangan' => fn () => ['get', route('settings.signatories.index')],
    'tambah penandatangan' => fn () => ['post', route('settings.signatories.store')],
    'hapus penandatangan' => fn () => ['delete', route('settings.signatories.destroy', Signatory::factory()->create())],
]);

test('users without permission are forbidden', function (array $request) {
    [$method, $url] = $request;

    $this->actingAs(User::factory()->create())
        ->{$method}($url)
        ->assertForbidden();
})->with('protected routes');

test('guests are redirected to login', function (array $request) {
    [$method, $url] = $request;

    $this->{$method}($url)->assertRedirect(route('login'));
})->with('protected routes');

test('the matching permission grants access', function () {
    $this->actingAs(User::factory()->withPermissions('employees.view')->create())
        ->get(route('employees.index'))
        ->assertOk();

    $this->actingAs(User::factory()->withPermissions('roles.view')->create())
        ->get(route('access.roles.index'))
        ->assertOk();
});

test('super administrator can access everything', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('access.copy.create'))
        ->assertOk();
});

test('employees can always view their own profile but not others', function () {
    $own = Employee::factory()->withUser()->create();

    $this->actingAs($own->user)->get(route('employees.show', $own))->assertOk();
    $this->actingAs($own->user)->get(route('employees.show', Employee::factory()->create()))->assertForbidden();
});

test('inactive users lose all permissions', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => false]);

    expect($user->can('employees.view'))->toBeFalse();
});
