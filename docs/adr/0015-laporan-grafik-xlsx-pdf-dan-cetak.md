# ADR-0015: Service ekspor bersama (XLSX/PDF/CSV), antrean ekspor, print stylesheet, dan 12 grafik analitik

- Status: Diterima
- Tanggal: 2026-11-29
- Terkait: Task 15 pada `docs/task.md`, PRD 14

## Konteks

PRD 14 meminta service ekspor bersama berformat `.xlsx` dan `.pdf`, cetak browser yang rapi, antrean ekspor besar melalui queue, pencatatan audit ekspor sensitif, serta 12 grafik analitik yang bersumber dari transaksi sah lengkap dengan definisi metrik, rentang tanggal, dan drill-down sesuai hak akses — tanpa menambah dependensi eksternal yang belum disetujui.

## Keputusan

1. **Service ekspor bersama tanpa dependensi eksternal.**
   - `App\Services\Reporting\XlsxWriter` membangun workbook `.xlsx` (OOXML) resmi memakai ekstensi PHP `ZipArchive` dengan styling header, tipe angka/teks, lebar kolom, dan info periode/timestamp.
   - `App\Services\Reporting\TabularPdfWriter` membangun laporan PDF 1.4 multi-halaman (orientasi otomatis portrait/landscape A4, identitas UDD, filter aktif, header tabel berulang, dan penomoran halaman).
   - `App\Services\Reporting\TabularExporter` menyatukan `csv`, `xlsx`, dan `pdf` agar seluruh modul dapat melayani `?format=xlsx|pdf|csv` sambil mempertahankan perilaku bawaan `csv` pada endpoint lama.
2. **Antrean ekspor besar (`report_exports`).** `GenerateReportExport` memproses ekspor melalui queue (`ShouldQueue`) dengan `ExportDatasetResolver`, menyimpan file di disk privat `local`, mengirim notifikasi in-app (`ReportExportReadyNotification`), dan membatasi unduhan hanya kepada pemilik dengan izin modul terkait serta audit log.
3. **Pusat Laporan & 12 Grafik Analitik.** `ReportingAnalyticsService` menghitung 12 grafik (tren pendonor, sukarela vs pengganti, per golongan darah, donasi berhasil per periode, distribusi per bulan/RS/komponen-golongan, status permintaan, stok masuk/keluar/tersedia, target vs realisasi, kegiatan per kategori, dan penggunaan logistik) disertai definisi metrik baku dan tautan drill-down yang hanya ditampilkan bila pengguna memiliki izin `.view` modul tujuan.
4. **Print Stylesheet.** `@media print` di `resources/css/app.css` menetapkan ukuran A4, menyembunyikan sidebar/header/kontrol aksi, dan menjaga keutuhan tabel/kartu grafik saat dicetak.

## Konsekuensi

- Ekspor Pegawai (`employees.export`) dan Log Audit (`audit.export`) kini tersedia langsung bersama modul lain dalam format `.xlsx`, `.pdf`, dan `.csv`.
- Pengembang modul baru cukup memanggil `TabularExporter` untuk mendapatkan seluruh format ekspor secara konsisten.
