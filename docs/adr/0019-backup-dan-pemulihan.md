# ADR-0019: Backup Database MySQL, Arsip Media, Enkripsi Off-Site & Pemulihan Berlapis

- **Status:** Diterima
- **Tanggal:** 2026-11-30
- **Task Terkait:** Bagian 19 (`docs/task.md`)

## Konteks

Data pelayanan UDD PMI bersifat kritis dan sensitif. Sistem memerlukan mekanisme backup penuh database MySQL (`.sql` / `.sql.gz`) beserta struktur relasionalnya, backup terpisah dokumen/media unggahan, salinan terenkripsi ke lokasi terpisah/off-site, verifikasi integritas dengan `SHA-256`, jadwal otomatis dan retensi bertingkat, uji restore terisolasi, serta larangan tegas terhadap restore produksi satu klik.

## Keputusan

1. **Akses Khusus Administrator (`backups` permission):**
   - Menambahkan grup izin `backups` (`view`, `create`, `download`, `restore`) tanpa diberikan ke peran operasional biasa; hanya Super Administrator atau peran yang diberi izin eksplisit yang dapat mengakses `/backups`.
2. **Engine Backup Ganda (`BackupService`):**
   - Menggunakan `mysqldump` dengan berkas kredensial sementara (`--defaults-extra-file`) untuk menyertakan schema, data, indeks, foreign keys, triggers, events, dan routines; serta menyediakan dump PDO SQL murni sebagai fallback portabel.
   - Menghitung checksum `SHA-256` sebelum kompresi/enkripsi, menyimpan arsip media terpisah dalam format `.zip` berisi `manifest.json`, dan mereplikasi salinan terenkripsi (`Crypt::encryptString`) ke disk terpisah (`backups_offsite`).
   - Mendukung eksekusi otomatis melalui `php artisan backup:run` terjadwal dan pemangkasan retensi harian/mingguan/bulanan (`pruneExpired`).
3. **Verifikasi Checksum, Uji Restore Terisolasi & Guard Produksi (`RestoreService`):**
   - Uji restore terisolasi memverifikasi `SHA-256`, menjalankan dump ke sandbox `:memory:` (atau menguji integritas arsip ZIP via `ZipArchive::CHECKCONS`), serta mencatat status, jumlah tabel/objek, dan `duration_ms` pada `restore_logs`.
   - Permintaan restore produksi menuntut kata sandi saat ini, frase konfirmasi eksplisit (`RESTORE PRODUKSI <filename>`), nomor surat persetujuan pimpinan, persetujuan risiko downtime, kelulusan uji restore terisolasi sebelumnya, dan tetap memblokir eksekusi web apabila `BACKUP_ALLOW_WEB_PRODUCTION_RESTORE=false` (mengarahkan ke prosedur CLI di `docs/prosedur-backup-dan-restore.md`).

## Konsekuensi

- Setiap pembuatan backup, unduhan terverifikasi, uji restore, retensi, maupun upaya restore produksi tercatat di `audit_logs` dan `restore_logs`.
- Administrator memiliki bukti uji pemulihan berkala beserta catatan durasi pemulihan (*Recovery Time Actual*) sebelum insiden nyata terjadi.
