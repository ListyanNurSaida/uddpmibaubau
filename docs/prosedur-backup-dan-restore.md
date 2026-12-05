# Prosedur Backup dan Pemulihan (Restore) — UDD PMI Baubau

## 1. Peringatan Keamanan

- Berkas dump SQL (`.sql`, `.sql.gz`, `.enc`) memuat seluruh data operasional termasuk data pribadi pendonor/pegawai, rekam pelayanan, dan konfigurasi terenkripsi.
- **Jangan** menyimpan berkas backup pada folder publik web (`public/`), perangkat pribadi tanpa enkripsi, atau membagikannya melalui kanal pesan tidak aman.
- Unduhan dari menu **Backup & Pemulihan** hanya dapat dilakukan oleh administrator dengan izin `backups.download` dan selalu dicatat di `audit_logs`.

## 2. Arsitektur Backup

1. **Backup Database (`database`):**
   - Penamaan: `udd-pmi-baubau-db-{YYYYMMDD-HHMMSS}-{tier}.{sql|sql.gz}[.enc]`
   - Mencakup struktur tabel (`DROP`/`CREATE TABLE`), data (`INSERT`), indeks, `FOREIGN KEY`, triggers, dan routines (`mysqldump --single-transaction --routines --triggers --events --hex-blob` dengan fallback PDO).
   - Setiap berkas dihitung hash `SHA-256` sebelum enkripsi.
2. **Backup Media & Dokumen Terpisah (`media`):**
   - Penamaan: `udd-pmi-baubau-media-{YYYYMMDD-HHMMSS}-{tier}.zip[.enc]`
   - Mengarsipkan seluruh berkas di `storage/app/private` (kecuali `backups/`, `exports/`) dan `storage/app/public` beserta `manifest.json`.
3. **Salinan Off-Site & Enkripsi:**
   - Salinan di disk terpisah (`BACKUP_OFFSITE_DISK` / `BACKUP_OFFSITE_PATH` / S3) dienkripsi menggunakan `APP_KEY` Laravel (`Crypt::encryptString`).
   - Pastikan `APP_KEY` disimpan terpisah di pengelola rahasia organisasi agar arsip `.enc` dapat didekripsi saat pemulihan darurat.
4. **Jadwal Otomatis & Retensi:**
   - Scheduler Laravel menjalankan `php artisan backup:run --tier=daily --media` sesuai konfigurasi Pengaturan Platform (`udd.backup.*`).
   - Kelas retensi default: harian (`7 hari`), mingguan (`4 minggu`), bulanan (`6 bulan`).

## 3. Verifikasi & Uji Restore (Lingkungan Terisolasi)

Sebelum melakukan pemulihan ke server produksi, administrator **wajib**:
1. Klik **Uji Restore** pada halaman `/backups` (atau jalankan verifikasi terisolasi) untuk memastikan checksum `SHA-256` cocok dan struktur dump/ZIP valid.
2. Catat hasil uji (`tables_restored` dan waktu pemulihan `duration_ms`) dari tabel **Hasil Uji Restore & Riwayat Pemulihan**.

## 4. Prosedur Pemulihan Produksi (SOP CLI Pemeliharaan)

Pemulihan produksi tidak diizinkan dalam satu klik dari antarmuka web (`BACKUP_ALLOW_WEB_PRODUCTION_RESTORE=false` secara default). Langkah pemulihan resmi:

1. Dapatkan izin tertulis / berita acara persetujuan pimpinan UDD (`approval_reference`).
2. Aktifkan mode pemeliharaan dan hentikan worker antrean:
   ```bash
   php artisan down --secret="kode-pemeliharaan"
   php artisan queue:restart
   ```
3. Ambil backup pengaman pra-restore (snapshot kondisi sebelum timpa):
   ```bash
   php artisan backup:run --tier=manual --media --force
   ```
4. Verifikasi integritas checksum berkas sumber yang akan dipulihkan (`sha256sum <file>` harus sama persis dengan kolom `checksum_sha256` di tabel `backups`).
5. Dekripsi (bila `.enc`) dan dekompresi (bila `.sql.gz`):
   - Untuk `.sql.gz`: `gzip -dc udd-pmi-baubau-db-....sql.gz > restore.sql`
   - Untuk berkas `.enc`, dekripsi menggunakan utilitas aplikasi berbasis `APP_KEY` yang sama melalui akun terotorisasi.
6. Pulihkan ke database MySQL terisolasi (uji coba) terlebih dahulu:
   ```bash
   mysql -u root -p udd_baubau_staging < restore.sql
   ```
7. Setelah validasi data uji coba selesai, pulihkan ke database produksi dan ekstrak backup media ZIP ke `storage/app/`:
   ```bash
   mysql -u root -p udd_baubau < restore.sql
   unzip udd-pmi-baubau-media-....zip -d storage/app/
   ```
8. Verifikasi aplikasi, bersihkan cache, lalu nonaktifkan mode pemeliharaan:
   ```bash
   php artisan optimize:clear
   php artisan up
   ```
