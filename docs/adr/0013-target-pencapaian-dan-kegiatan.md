# ADR-0013: Target mingguan/bulanan, revisi berversi, dan kegiatan berpersetujuan foto

- Status: Diterima
- Tanggal: 2026-11-29
- Terkait: Task 13 pada `docs/task.md`, PRD 11 & 12

## Konteks

PRD 11 dan 12 meminta modul **Target & Pencapaian** (mingguan/bulanan untuk donor, distribusi/pelayanan, kegiatan, dan indikator mutu) serta **Kegiatan & Dokumentasi** (galeri foto berpersetujuan, workflow publikasi, dan penayangan di landing page). Angka realisasi tidak boleh dihitung ganda, perubahan target yang sudah disetujui harus memiliki versi dan catatan persetujuan, dan foto kegiatan tidak boleh bocor ke publik sebelum mendapat persetujuan publikasi.

## Keputusan

1. **Periode mengikuti awal minggu & zona waktu UDD.** `target_periods` menyimpan batas tanggal `starts_on`–`ends_on` dan `week_starts_on` (bawaan Senin/`1`, dapat diubah ke Minggu/Sabtu melalui `udd.targets.week_starts_on`) dengan zona waktu `config('app.timezone')`.
2. **Rumus metrik baku terpusat.** Seluruh definisi metrik berada di `config/targets.php` dan dihitung oleh `TargetMetricCalculator`:
   - `donor_total` menghitung `DISTINCT donor_id` pada donasi berstatus `completed`; `donation_completed`, `donor_voluntary`, `donor_replacement`, `donor_blood_group`, dan `donor_location` hanya menghitung status `completed` (mengabaikan `incomplete` dan `voided`).
   - `distribution_units` menghitung alokasi berstatus `dispatched` berdasarkan tanggal `blood_dispatches.dispatched_at`; `distribution_hospitals` menghitung rumah sakit unik; `request_response_minutes` menghitung rata-rata selisih menit `created_at` → `verified_at`; `request_fulfillment_rate` membandingkan `dispatched_quantity` terhadap `quantity`.
   - `activity_count` hanya menghitung kegiatan berstatus `published` atau `archived`.
   - `quality_indicator` memakai input manual `manual_actual_value` sesuai ketetapan pimpinan.
3. **Revisi target berversi.** Target `draft`/`rejected` dapat diedit langsung sebelum diajukan. Setelah `approved`, perubahan nilai dilakukan lewat `target_revisions` dengan alasan wajib; persetujuan menaikkan `version` secara atomik dan tercatat di audit.
4. **Media kegiatan di disk privat.** Foto diunggah ke disk `local` (`activities/{activity_id}`) dan hanya disajikan di endpoint publik `/berita/media/{media}` bila kegiatan berstatus `published`, `show_on_landing = true`, serta foto memiliki `publication_approved = true` (dengan `consent_note` wajib).
5. **Keterhubungan landing page.** `DatabaseDonorScheduleProvider` dan `DatabasePublicNewsProvider` menggantikan `EmptyPublicWebsiteProvider` di `AppServiceProvider` untuk memasok jadwal donor dan berita/kegiatan resmi ke Blade publik.
6. **Ekspor & cetak.** Daftar target, daftar kegiatan, dan laporan realisasi menyediakan ekspor CSV (UTF-8 BOM, filter identik dengan tampilan, tercatat di audit) dan cetak browser; format XLSX/PDF native mengikuti Task 15.

## Konsekuensi

- Angka realisasi target konsisten dengan modul Donor, Permintaan & Distribusi, dan Kegiatan tanpa duplikasi perhitungan.
- Foto kegiatan yang belum disetujui publikasi tidak dapat diakses melalui URL publik maupun `/storage/...`.
