# Security Review, Tinjauan Akses Data Medis/Pasien & Kebijakan Retensi

## 1. Tinjauan Izin Akses Data Medis dan Identitas Pasien

| Domain Data | Data Sensitif yang Dilindungi | Izin Wajib / Mekanisme Pembatasan |
|---|---|---|
| **Identitas Pasien & Indikasi Klinis** | `patient_reference`, `indication`, `requester_phone` pada `blood_requests` | Disimpan terenkripsi Laravel (`encrypted`). Daftar umum & pengeluaran selalu menampilkan referensi tersamar (`maskedPatientReference()`). Tampilan utuh di detail pengeluaran memerlukan izin eksplisit `distributions.view-patient`. |
| **Pendonor & Skrining Medis** | NIK/KTP (`nik` terenkripsi), alamat, telepon, riwayat skrining donor | Hanya peran pelayanan donor & verifikator yang berwenang (`donors.view`, `donor-screenings.view`). Audit log otomatis menyamarkan `nik`, `phone`, `diagnosis`, `patient_reference`. |
| **Hasil Uji Laboratorium** | Hasil IMLTD & validasi rilis darah | Dipisahkan lewat `lab-results.view/create` dan *four-eyes* `lab-results.validate`. Publik hanya menerima agregat kantong berstatus `released`. |
| **Portal Rumah Sakit** | Permintaan darah & konfirmasi pemakaian RS | Dibatasi ketat melalui `EnsureHospitalPortalUser` agar selalu terikat pada `hospital_id` pengguna dan tidak pernah mendapat izin internal UDD. |
| **Komunikasi Penerima** | Kontak penerima terenkripsi & template pesan | Hanya `recipient-communications.create` setelah status konfirmasi RS bernilai `received`/`used`; isi template memblokir istilah medis/identitas donor. |
| **Kredensial API & Backup** | Kunci API eksternal & dump SQL penuh | Kunci API terenkripsi via `Crypt::encryptString` (`api-integrations.*`), dump SQL khusus `backups.*`, tidak pernah ditulis plaintext ke `audit_logs`. |

## 2. Checklist Security Review Pra-Go-Live

- [x] **Otorisasi Server-Side:** Setiap controller & rute internal menggunakan `Gate::authorize` / middleware `auth` + `EnsureUserIsActive`; akun portal RS dibatasi ke prefix `hospital-portal.*`.
- [x] **Enkripsi Transport & Cookie Produksi:** `APP_ENV=production` memaksa skema `https://` (`URL::forceScheme('https')`), `SESSION_SECURE_COOKIE=true`, `http_only=true`, `same_site=lax`, serta header `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, dan `Referrer-Policy`.
- [x] **Storage Privat & Unduhan Berotorisasi/Signed:** Dokumen sensitif disimpan di disk `local` (`storage/app/private`), dilayani via kontroler berotorisasi dengan `Cache-Control: private, no-store` atau tautan sementara bertanda tangan kriptografis (`SignedFileController`).
- [x] **Validasi Upload & Antivirus Hook:** Validasi tipe MIME/ekstensi, batas ukuran KB, pemeriksaan signature biner/skrip berbahaya (`UploadedFileScanner`), dan dukungan pemindaian ClamAV (`CLAMAV_ENABLED=true`).
- [x] **Rate Limiting Formulir Publik & Lookup:** `throttle:5,10` untuk pengiriman permintaan publik dan `throttle:10,10` untuk cek status, disertai honeypot dan pencatatan versi persetujuan.
- [x] **Keamanan Backup & Pemulihan:** Dump SQL hanya dapat diakses peran `backups.*`, salinan off-site terenkripsi, dan restore produksi via web dinonaktifkan secara bawaan.

## 3. Kebijakan Retensi & Pemusnahan Data

| Jenis Data | Retensi Default | Mekanisme Pembersihan |
|---|---|---|
| **File Ekspor Sementara (`report_exports`)** | `7 hari` (`reporting.export_retention_days`) | Dihapus otomatis setiap hari pukul `03:00` via `php artisan retention:purge`. |
| **Backup Harian / Mingguan / Bulanan** | `7 hari` / `4 minggu` / `6 bulan` (`udd.backup.*`) | Dipangkas otomatis via `BackupService::pruneExpired()` pada `backup:run`. |
| **Log Audit Sistem (`audit_logs`)** | `365 hari` (`udd.audit.retention_days`) | Dibersihkan secara terjadwal oleh `retention:purge` dengan mencatat ringkasan `retention.purged`. |
| **Rekaman Medis & Transaksi Darah** | Mengikuti ketentuan arsip resmi PMI / Kemenkes | Tidak dihapus oleh tugas otomatis; berstatus operasional/arsip permanen. |
