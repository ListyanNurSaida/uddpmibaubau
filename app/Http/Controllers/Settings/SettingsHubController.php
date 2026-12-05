<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Settings\ApiCredentialManager;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pusat Pengaturan Terpusat dengan akses khusus per domain.
 * Menghimpun seluruh 18 area konfigurasi sistem, ringkasan status aktif, dan riwayat audit pengaturan.
 */
class SettingsHubController extends Controller
{
    public const ADMIN_PERMISSIONS = [
        'udd-profile.view',
        'system-settings.view',
        'attendance-settings.view',
        'roles.view',
        'letter-settings.view',
        'master-data.view',
        'hospitals.view',
        'signatories.view',
        'stock-settings.view',
        'lab-settings.view',
        'screening-settings.view',
        'messaging-settings.view',
        'message-templates.view',
        'notification-settings.view',
        'website-content.view',
        'logistic-settings.view',
        'api-integrations.view',
        'backup-settings.view',
        'targets.view',
        'audit.view',
    ];

    public function __invoke(Request $request, ApiCredentialManager $credentials): Response
    {
        $user = $request->user();
        abort_unless($this->hasAnyAdminSettingsAccess($user), 403);

        $activeIntegrations = collect($credentials->listSafe())->where('enabled', true)->count();

        $sections = collect([
            [
                'key' => 'profile_assets',
                'category' => 'Identitas & Tampilan Sistem',
                'title' => 'Profil UDD, Logo & Aset Identitas',
                'description' => 'Nama UDD, alamat, kontak resmi, logo utama/alternatif, favicon, kop surat, dan foto hero.',
                'summary' => config('udd.name').' · '.(config('udd.logo_path') ? 'Logo terpasang' : 'Logo belum diunggah'),
                'href' => route('settings.general.index'),
                'permissions' => ['udd-profile.view', 'system-settings.view'],
            ],
            [
                'key' => 'table_preferences',
                'category' => 'Identitas & Tampilan Sistem',
                'title' => 'Default Show Entries & Preferensi Pengguna',
                'description' => 'Jumlah baris tabel bawaan global, batas maksimum "Semua", serta preferensi tampilan akun pengguna.',
                'summary' => 'Default '.config('udd.table.default_per_page').' baris (maks. '.config('udd.table.max_rows').')',
                'href' => route('settings.general.index'),
                'permissions' => ['system-settings.view', 'udd-profile.view'],
            ],
            [
                'key' => 'attendance',
                'category' => 'Kepegawaian & Operasional',
                'title' => 'Pengaturan Absensi Pegawai',
                'description' => 'Mode verifikasi lokasi/foto, titik koordinat UDD, radius, jadwal shift, toleransi keterlambatan, dan retensi.',
                'summary' => 'Lokasi kerja, radius, dan toleransi absensi',
                'href' => route('attendance.settings.index'),
                'permissions' => ['attendance-settings.view'],
            ],
            [
                'key' => 'access_control',
                'category' => 'Kepegawaian & Operasional',
                'title' => 'Role, Permission & Salin Hak Akses',
                'description' => 'Matriks izin terperinci per modul/aksi dan penyalinan template hak akses antar pegawai.',
                'summary' => 'RBAC berbasis permission granular',
                'href' => route('access.roles.index'),
                'permissions' => ['roles.view'],
            ],
            [
                'key' => 'letters',
                'category' => 'Tata Naskah & Master',
                'title' => 'Format Nomor Surat & Pengingat Disposisi',
                'description' => 'Pola penomoran surat masuk/keluar, mekanisme reset tahunan/bulanan, dan ambang pengingat.',
                'summary' => 'Keluar: '.config('udd.letters.outgoing_format'),
                'href' => route('settings.letters.index'),
                'permissions' => ['letter-settings.view'],
            ],
            [
                'key' => 'master_data',
                'category' => 'Tata Naskah & Master',
                'title' => 'Master Data, Rumah Sakit & Penandatangan',
                'description' => 'Kategori komponen/rujukan, daftar rumah sakit & akun portal, serta pejabat penandatangan + stempel.',
                'summary' => 'Master rujukan, faskes RS, dan spesimen tanda tangan',
                'href' => route('settings.master-data.index'),
                'permissions' => ['master-data.view', 'hospitals.view', 'signatories.view'],
            ],
            [
                'key' => 'stock_lab',
                'category' => 'Pelayanan Darah & Stok',
                'title' => 'Ambang Stok, Parameter Lab & Skrining',
                'description' => 'Batas aman/menipis/kritis stok darah, kebijakan FEFO/FIFO, parameter uji lab rilis, dan item skrining donor.',
                'summary' => 'Kebijakan '.strtoupper((string) config('udd.stock.picking_policy')).' · Mendekati kedaluwarsa '.config('udd.stock.near_expiry_days').' hari',
                'href' => route('settings.stock.index'),
                'permissions' => ['stock-settings.view', 'lab-settings.view', 'screening-settings.view'],
            ],
            [
                'key' => 'messaging_push',
                'category' => 'Komunikasi & Publikasi',
                'title' => 'Provider WhatsApp/SMS, Web Push & Template Pesan',
                'description' => 'Konfigurasi gateway provider pesan, penerima notifikasi Web Push/role, dan persetujuan template komunikasi.',
                'summary' => 'Driver: '.config('messaging.default_driver', 'log'),
                'href' => route('settings.messaging.index'),
                'permissions' => ['messaging-settings.view', 'notification-settings.view', 'message-templates.view'],
            ],
            [
                'key' => 'website_seo',
                'category' => 'Komunikasi & Publikasi',
                'title' => 'Konten Website, SEO & Banner Landing Page',
                'description' => 'Profil, visi-misi, layanan, syarat donor, meta tag SEO, serta banner pengumuman atas landing page.',
                'summary' => config('udd.seo.banner_enabled') ? 'Banner landing page aktif' : 'Banner landing page nonaktif',
                'href' => route('settings.website.index'),
                'permissions' => ['website-content.view'],
            ],
            [
                'key' => 'publications',
                'category' => 'Komunikasi & Publikasi',
                'title' => 'Preset Ukuran & Pengaturan Publikasi',
                'description' => 'Batas dimensi kanvas, preset bawaan Studio Publikasi, kualitas JPG, dan kompresi PNG.',
                'summary' => config('publications.dimensions.min_px').'–'.config('publications.dimensions.max_px').' px · Kualitas JPG '.config('publications.export.jpg_quality').'%',
                'href' => route('settings.platform.index').'#publikasi',
                'permissions' => ['system-settings.view'],
            ],
            [
                'key' => 'targets',
                'category' => 'Pelayanan Darah & Stok',
                'title' => 'Target & Periode Capaian',
                'description' => 'Pengelolaan periode penilaian (tahunan/triwulan/bulanan) dan target kegiatan/donasi.',
                'summary' => 'Periode target & evaluasi capaian',
                'href' => route('targets.periods.index'),
                'permissions' => ['targets.view'],
            ],
            [
                'key' => 'exports',
                'category' => 'Sistem, Backup & Keamanan',
                'title' => 'Pengaturan Ekspor & Antrean Laporan',
                'description' => 'Batas baris antrean latar belakang, masa simpan file ekspor, rentang hari maksimal, dan format bawaan.',
                'summary' => 'Antrean ≥ '.config('reporting.queue_threshold').' baris · Retensi '.config('reporting.export_retention_days').' hari',
                'href' => route('settings.platform.index').'#ekspor',
                'permissions' => ['system-settings.view'],
            ],
            [
                'key' => 'backup_retention',
                'category' => 'Sistem, Backup & Keamanan',
                'title' => 'Kebijakan Backup & Retensi',
                'description' => 'Jadwal backup otomatis, kompresi `.sql.gz`, penyertaan media, retensi harian/mingguan/bulanan, dan off-site.',
                'summary' => (config('udd.backup.auto_enabled') ? 'Otomatis '.config('udd.backup.schedule_time') : 'Manual').' · Harian '.config('udd.backup.daily_retention_days').' hari',
                'href' => route('settings.platform.index').'#backup',
                'permissions' => ['backup-settings.view', 'system-settings.view'],
            ],
            [
                'key' => 'api_integrations',
                'category' => 'Sistem, Backup & Keamanan',
                'title' => 'Integrasi API & Kredensial Terenkripsi',
                'description' => 'Endpoint dan token autentikasi eksternal (SIMRS, SatuSehat, Webhook) disimpan terenkripsi dan tersamar.',
                'summary' => "{$activeIntegrations} integrasi aktif",
                'href' => route('settings.platform.index').'#integrasi',
                'permissions' => ['api-integrations.view'],
            ],
            [
                'key' => 'audit_retention',
                'category' => 'Sistem, Backup & Keamanan',
                'title' => 'Kebijakan Audit & Retensi Data',
                'description' => 'Masa simpan log audit sistem, pencatatan ekspor data, serta pencatatan pembacaan data sensitif.',
                'summary' => 'Retensi audit '.config('udd.audit.retention_days').' hari',
                'href' => route('settings.platform.index').'#audit',
                'permissions' => ['system-settings.view', 'audit.view'],
            ],
        ])
            ->filter(fn (array $item) => $user->isSuperAdmin() || collect($item['permissions'])->contains(fn (string $perm) => $user->can($perm)))
            ->map(function (array $item) {
                unset($item['permissions']);

                return $item;
            })
            ->values()
            ->all();

        $recentChanges = $user->can('audit.view') || $user->can('system-settings.view')
            ? AuditLog::query()
                ->with('user:id,name')
                ->where('event', 'like', 'settings.%')
                ->latest('created_at')
                ->limit(15)
                ->get()
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'event' => $log->event,
                    'user' => $log->user?->name ?? $log->user_name ?? 'Sistem',
                    'created_at' => $log->created_at?->toIso8601String(),
                    'keys' => array_keys((array) $log->new_values),
                ])
                ->all()
            : [];

        return Inertia::render('settings-admin/hub', [
            'sections' => $sections,
            'recentChanges' => $recentChanges,
            'quickLinks' => [
                'logistics' => $user->can('logistic-settings.view') ? route('settings.logistics.index') : null,
                'notifications' => $user->can('notification-settings.view') ? route('settings.notifications.index') : null,
                'auditIndex' => $user->can('audit.view') ? route('audit.index') : null,
                'auditExport' => $user->can('audit.export') ? route('audit.export') : null,
                'profile' => route('profile.edit'),
            ],
        ]);
    }

    private function hasAnyAdminSettingsAccess(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return collect(self::ADMIN_PERMISSIONS)->contains(fn (string $perm) => $user->can($perm));
    }
}
