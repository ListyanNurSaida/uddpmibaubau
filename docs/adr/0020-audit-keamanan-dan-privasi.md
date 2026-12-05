# ADR-0020: Audit Log Viewer, Keamanan Upload, Header HTTP & Kebijakan Privasi/Retensi

- **Status:** Diterima
- **Tanggal:** 2026-11-30
- **Task Terkait:** Bagian 20 (`docs/task.md`)

## Konteks

Aplikasi UDD PMI mengelola data pribadi pendonor, referensi rekam medis pasien, hasil uji lab, persuratan, logistik, dan backup database. Selain pencatatan audit dan enkripsi yang dibangun di modul sebelumnya, diperlukan antarmuka pemantauan `audit_logs`, pengerasan keamanan HTTP & cookie produksi, pemindai isi upload & hook antivirus, unduhan bertanda tangan (`signed`), eksekusi kebijakan retensi otomatis, halaman kebijakan privasi publik, serta tinjauan keamanan pra-go-live.

## Keputusan

1. **Pengerasan Transport, Header & Masking (`SecurityHeaders`, `session.php`, `AuditLogger`):**
   - Middleware `SecurityHeaders` pada grup `web` menambahkan `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, dan `Strict-Transport-Security` pada HTTPS/produksi.
   - `AppServiceProvider` dan `config/session.php` memaksa cookie sesi aman (`secure`) serta HTTPS saat `APP_ENV=production`.
   - `AuditLogger` memperluas masking otomatis pada atribut medis/rahasia (`patient_reference`, `indication`, `requester_phone`, `webhook_secret`, `bearer`, `cookie`, dll.).
2. **Keamanan Berkas Upload & Signed Download (`UploadedFileScanner`, `SignedFileController`):**
   - Memeriksa signature biner/skrip berbahaya (`<?php`, `<?=`, `#!/`, ELF, MZ) di dalam file unggahan terlepas dari ekstensinya, serta menyediakan integrasi opsional ClamAV (`config/security.php`).
   - Menyediakan endpoint `security.signed-download` (`auth` + `signed` + `can($permission)` + pencegahan path traversal + audit log).
3. **Antarmuka Audit Log & Otomasi Retensi (`AuditLogController`, `PurgeExpiredRetentionData`):**
   - Halaman `/audit` menampilkan riwayat append-only beserta pembanding `before/after` ter-masking dan tautan ekspor teraudit.
   - Command `retention:purge` terjadwal harian membersihkan berkas ekspor kedaluwarsa dan log audit yang melewati `udd.audit.retention_days`.
4. **Halaman Kebijakan Privasi & Persetujuan Publik (`/kebijakan-privasi`):**
   - Menjelaskan secara transparan pemisahan data publik/medis, persetujuan formulir permintaan darah, penyimpanan privat/enkripsi, retensi, dan kontak perlindungan data.

## Konsekuensi

- Pengelola UDD memiliki visibilitas penuh atas log audit, kesiapan keamanan pra-go-live, kepatuhan privasi publik, serta mekanisme retensi otomatis tanpa mengorbankan sifat append-only pada model `AuditLog`.
