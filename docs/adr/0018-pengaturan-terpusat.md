# ADR-0018: Pengaturan Terpusat, SEO Website & Kredensial API Terenkripsi

- **Status:** Diterima
- **Tanggal:** 2026-11-30
- **Task Terkait:** Bagian 18 (`docs/task.md`)

## Konteks

Pengaturan di tiap domain (Umum/Profil UDD, Absensi, Role/Permission, Persuratan, Master Data, Rumah Sakit, Penandatangan, Lab/Stok/Skrining, Komunikasi/Notifikasi, Website, Target, Logistik) sebelumnya tersebar pada rute masing-masing dan belum memiliki kontrol UI untuk parameter platform lanjutan (preset publikasi, ekspor, kebijakan backup & retensi, retensi audit, SEO + banner landing page, serta kredensial integrasi API).

## Keputusan

1. **Pusat Pengaturan Terpusat (`SettingsHubController`, `/settings/hub`):**
   - Menyediakan halaman indeks terpusat yang hanya dapat diakses oleh pengguna dengan izin administratif pengaturan dan menampilkan hanya modul yang sesuai izin masing-masing beserta ringkasan nilai aktif serta log audit perubahan terbaru.
2. **Pengaturan Platform Terpusat (`PlatformSettingController`, `/settings/platform`):**
   - Menyatukan pengaturan runtime untuk `publications.*` (preset default, batas dimensi, kualitas JPG/PNG), `reporting.*` (ambang antrean, masa retensi, format bawaan, delimiter CSV, orientasi PDF), `udd.backup.*` (jadwal otomatis, kompresi, retensi harian/mingguan/bulanan, off-site), dan `udd.audit.*` (masa retensi log, pencatatan ekspor/akses sensitif).
   - `ApplyRuntimeSettings` menerapkan seluruh kunci `udd.*`, `table.*`, `reporting.*`, dan `publications.*` secara otomatis dari `SettingsRepository`.
3. **Kredensial API Terenkripsi (`ApiCredentialManager`):**
   - Memisahkan hak akses melalui permission `api-integrations.*` dan `backup-settings.*`.
   - Kunci API dan rahasia webhook dienkripsi menggunakan `Crypt::encryptString` saat disimpan, hanya ditampilkan sebagai mask (`••••••••XXXX`), dan tidak pernah ditulis dalam bentuk teks biasa ke `audit_logs`.
4. **SEO & Banner Landing Page (`WebsiteContentController`):**
   - Menambahkan pengelolaan meta SEO (`udd.seo.meta_*`) dan banner pengumuman atas pada landing page publik (`public.blade.php` & `home.blade.php`).

## Konsekuensi

- Setiap perubahan pengaturan tercatat melalui `SettingsRepository` dan `AuditLogger` tanpa membuka rahasia API pada antarmuka maupun audit log.
- Pengelolaan kebijakan backup siap dipakai langsung oleh modul eksekusi backup & pemulihan pada Task 19.
