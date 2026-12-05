<?php

use App\Models\Hospital;
use App\Models\Role;
use App\Models\User;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
});

dataset('module_routes', [
    'pengeluaran darah' => ['distributions.index', [], 'distributions.view'],
    'laporan pemakaian darah' => ['distributions.report', [], 'distribution-reports.view'],
    'komunikasi penerima' => ['communications.index', [], 'recipient-communications.view'],
    'template pesan' => ['message-templates.index', [], 'message-templates.view'],
    'surat masuk' => ['letters.incoming.index', [], 'incoming-letters.view'],
    'surat keluar' => ['letters.outgoing.index', [], 'outgoing-letters.view'],
    'ringkasan logistik' => ['logistics.dashboard', [], 'logistic-stock.view'],
    'saldo stok logistik' => ['logistics.stock.index', [], 'logistic-stock.view'],
    'master barang logistik' => ['logistics.masters.index', ['master' => 'items'], 'logistic-masters.view'],
    'aset logistik' => ['logistics.assets.index', [], 'assets.view'],
    'dashboard target' => ['targets.index', [], 'targets.view'],
    'periode target' => ['targets.periods.index', [], 'targets.view'],
    'daftar kegiatan' => ['activities.index', [], 'activities.view'],
    'studio publikasi' => ['publications.index', [], 'publications.view'],
    'pusat laporan' => ['reports.index', [], 'reports.view'],
    'pengumuman stok' => ['stock.announcements.index', [], 'stock-announcements.view'],
    'pusat pengaturan' => ['settings.center', [], 'system-settings.view'],
    'pengaturan platform' => ['settings.platform.index', [], 'system-settings.view'],
    'log audit' => ['audit.index', [], 'audit.view'],
    'backup dan pemulihan' => ['backups.index', [], 'backups.view'],
    'ringkasan keuangan' => ['finance.dashboard', [], 'finance.view'],
    'akun kas keuangan' => ['finance.accounts.index', [], 'finance-accounts.view'],
    'tarif bppd keuangan' => ['finance.tariffs.index', [], 'finance-tariffs.view'],
    'mutasi kas keuangan' => ['finance.transactions.index', [], 'finance-transactions.view'],
    'tagihan bppd keuangan' => ['finance.invoices.index', [], 'finance-invoices.view'],
]);

test('all business modules redirect guests, forbid unprivileged users, block hospital portal accounts, and allow matching permissions', function (string $routeName, array $params, string $permission) {
    // 1. Tamu diarahkan ke login
    $this->get(route($routeName, $params))->assertRedirect(route('login'));

    // 2. Pegawai tanpa izin ditolak 403
    $noPermUser = User::factory()->create();
    $this->actingAs($noPermUser)->get(route($routeName, $params))->assertForbidden();

    // 3. Akun portal RS tetap diblokir dari rute internal meskipun diberi izin internal secara keliru
    $hospital = Hospital::factory()->create();
    $portalUser = User::factory()->create(['hospital_id' => $hospital->id]);
    $portalUser->roles()->sync(Role::query()->where('slug', 'portal-rumah-sakit')->pluck('id'));
    grantPermissions($portalUser, $permission);
    $this->actingAs($portalUser->fresh())->get(route($routeName, $params))->assertForbidden();

    // 4. Pengguna dengan izin yang sesuai diizinkan
    $authorized = User::factory()->withPermissions($permission)->create();
    $this->actingAs($authorized)->get(route($routeName, $params))->assertOk();
})->with('module_routes');
