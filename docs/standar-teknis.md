# Standar Teknis SIMUDD PMI

Dokumen ini adalah standar bersama untuk Task 1.2 dan 1.3. Ubah melalui ADR bila ada keputusan baru.

## 1. Domain (modular monolith)

| Domain | Namespace/folder (sub-folder per domain) | Prefix route & permission |
| --- | --- | --- |
| Identity & Access | `IdentityAccess` | `access.` |
| Pegawai & Absensi | `Employee`, `Attendance` | `employees.`, `attendance.` |
| Donor | `Donor` | `donors.` |
| Skrining & Pengambilan | `Collection` | `collections.` |
| Laboratorium | `Laboratory` | `lab.` |
| Komponen & Stok Darah | `BloodStock` | `blood-stock.` |
| Rumah Sakit & Permintaan | `HospitalRequest` | `hospital-requests.` |
| Distribusi & Konfirmasi Pemakaian | `Distribution` | `distributions.` |
| Persuratan | `Correspondence` | `letters.` |
| Logistik | `Logistics` | `logistics.` |
| Target & Pencapaian | `Target` | `targets.` |
| Kegiatan & Publikasi | `Activity`, `Publication` | `activities.`, `publications.` |
| Landing Page | `PublicWebsite` | (route publik tanpa prefix) |
| Notifikasi & Integrasi | `Notification`, `Integration` | `notifications.`, `integrations.` |
| Laporan & Ekspor | `Reporting` | `reports.` |
| Pengaturan | `Settings` | `settings.` |
| Backup & Pemulihan | `Backup` | `backups.` |
| Audit | `Audit` | `audit.` |

Folder dasar Laravel tetap dipakai; domain menjadi **sub-folder** di dalamnya:

```
app/Http/Controllers/{Domain}/   app/Http/Requests/{Domain}/   app/Policies/{Domain}/
app/Actions/{Domain}/            app/Services/{Domain}/        app/Jobs/{Domain}/
app/Events/{Domain}/             app/Listeners/{Domain}/       app/Notifications/{Domain}/
app/Http/Resources/{Domain}/     app/Models/ (model tetap datar) app/Contracts/{Domain}/
resources/js/pages/{domain}/     resources/views/public/ (khusus landing)
```

- **Action** = satu operasi bisnis (contoh `PostStockAdjustment`), dibungkus transaksi DB bila mengubah stok/nomor surat.
- **Service** = koordinasi beberapa action atau adapter integrasi.
- Integrasi eksternal wajib lewat interface di `app/Contracts/{Domain}` dengan status `not_configured` bila kredensial belum ada.

## 2. Penamaan

| Hal | Pola | Contoh |
| --- | --- | --- |
| Tabel | snake_case jamak, bahasa Inggris | `blood_units`, `audit_logs` |
| Route name | `{domain}.{resource}.{aksi}` | `blood-stock.adjustments.store` |
| URL internal | kebab-case | `/blood-stock/adjustments` |
| Permission | `{resource}.{view\|create\|update\|delete\|approve\|reject\|print\|export\|manage}` | `donors.export` |
| Event audit | `{domain}.{aksi_lampau}` | `auth.login_failed`, `stock.adjustment_approved` |
| Event class | PascalCase lampau | `StockAdjustmentApproved` |
| Job | PascalCase perintah | `SendRecipientMessage` |
| Halaman Inertia | kebab-case | `pages/donors/index.tsx` |

## 3. Komponen bersama

- **React** (`resources/js/components/shared`): `PageHeader`, `DataTable`, `FilterBar`, `DateRangeFilter`,
  `ConfirmDialog` (mendukung alasan wajib), `StatusBadge`, `FileUploader`, `EmptyState`, `ExportButton`.
- **Server**: `App\Support\TableQuery` untuk pagination/sort/pencarian; `App\Support\Format` untuk tanggal, waktu, angka, rupiah;
  `App\Services\Audit\AuditLogger` untuk audit.
- Semua tabel wajib memakai `DataTable` + `TableQuery`; ekspor memakai query yang sama dengan tampilan.

## 4. Pesan & error

- Locale aplikasi `id` (paket `laravel-lang` terpasang); pesan validasi otomatis Bahasa Indonesia.
- Halaman error publik/internal: `resources/views/errors/{403,404,419,429,500,503}.blade.php`.
