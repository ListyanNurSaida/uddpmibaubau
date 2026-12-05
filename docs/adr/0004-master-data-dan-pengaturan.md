# ADR-0004: Master data dan pengaturan umum

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 4 pada `docs/task.md`

## Konteks

Modul berikutnya (pendonor, stok, permintaan, persuratan, logistik, notifikasi) memerlukan
data acuan yang dapat dikelola admin tanpa deploy ulang, identitas UDD yang konsisten di
landing page dan dokumen, serta pengaturan tabel yang seragam.

## Keputusan

1. **Pengaturan key-value** (`settings`) dengan kunci bertitik (`udd.name`, `system.timezone`,
   `table.per_page_options`). `ApplyRuntimeSettings` menimpa `config()` saat boot sehingga
   kode lain tetap membaca `config('udd.*')`. Nilai di-cache selamanya dan cache dihapus
   setiap penyimpanan. Hanya kunci yang berubah yang disimpan dan diaudit (nilai lama/baru).
2. **Zona waktu dibatasi WIB/WITA/WIT** dan format tanggal dibatasi daftar pola. UI
   memperingatkan bahwa mengubah zona waktu memengaruhi absensi dan laporan.
3. **Master data generik** (`reference_items`) untuk tipe sederhana, dikatalogkan di
   `config/master-data.php` dengan atribut bertipe (text/number/select) dan validasi
   server, termasuk cek min ≤ maks. Kode unik per tipe, disimpan huruf kapital.
   Item bawaan (`is_system`) tidak dapat dihapus atau diubah kodenya.
4. **Tidak ada nilai klinis bawaan.** Seeder hanya mengisi golongan ABO dan rhesus. Masa
   simpan komponen, suhu, dan konfigurasi kantong diisi admin sesuai SOP resmi; field
   tersebut diberi petunjuk "Sesuai SOP".
5. **Rumah sakit & faskes** memakai tabel sendiri (`hospitals`) karena akan direlasikan ke
   permintaan darah dan akun portal RS (Task 7). Ekspor CSV memakai filter dan kolom
   pencarian yang sama dengan tabel.
6. **Pejabat penandatangan** (`signatories`) menyimpan gambar tanda tangan & stempel di disk
   privat, PNG saja, dan disajikan lewat route berizin dengan `Cache-Control: no-store`.
7. **Aset identitas** (logo, favicon, kop surat, foto utama) disimpan di disk `public` karena
   dipakai landing page. SVG ditolak untuk mencegah XSS.
8. **Show entries**: opsi global (10/25/50/100/200), bawaan global, opsi "Semua" dengan batas
   aman `max_rows`, dan preferensi per pengguna (`users.preferences.table_per_page`).
   `TableQuery::resolvePerPage()` adalah satu-satunya sumber kebenaran; nilai dibagikan ke
   frontend sebagai prop `table`, sehingga setiap `DataTable` baru otomatis mengikutinya.

## Konsekuensi

- Mengubah variabel `UDD_*` di `.env` tidak berpengaruh bila kunci yang sama sudah disimpan
  dari aplikasi.
- `php artisan storage:link` wajib di server.
- Modul berikutnya wajib mengambil daftar golongan darah, komponen, dan lokasi dari
  `reference_items` (scope `ofType()->active()`), bukan konstanta di kode.
