# ADR-0006: Laboratorium, komponen, dan stok darah

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 6 pada `docs/task.md`, PRD 3 (prinsip 1–4), 7.4, 8.2

## Konteks

Modul ini menentukan produk mana yang boleh keluar dari UDD. PRD mensyaratkan stok
dihitung dari transaksi sah, unit unik, larangan distribusi sebelum validasi dan rilis, serta
stok publik hanya dari data tervalidasi. Belum ada SOP laboratorium/komponen yang diserahkan.

## Keputusan

1. **Model data**: `blood_units` (kantong primer, satu per donasi selesai, dibuat otomatis
   saat pengambilan dicatat), `lab_tests` + `lab_test_details`, `blood_components`
   (satu baris = satu kantong produk), `blood_movements` (ledger), `stock_adjustments`,
   `stock_thresholds`, `storage_temperature_logs`.
2. **Parameter lab dikonfigurasi, bukan dikodekan.** `lab_parameters` diisi admin sesuai SOP:
   jenis hasil, hasil yang memenuhi syarat, dan tanda "wajib rilis". Detail hasil menyimpan
   salinan definisi. Konfirmasi ABO/Rh selalu diminta.
3. **Empat mata.** Hasil lab divalidasi oleh pengguna lain. Validasi "tidak lulus" otomatis
   menjadikan semua produk kantong itu "tidak layak". Validasi "lulus" mengonfirmasi golongan
   pada kantong, produk, dan pendonor; perbedaan dengan pengakuan pendonor dicatat di audit.
4. **Rilis eksplisit dengan daftar persyaratan** (`ReleaseRequirements`): status karantina,
   ada parameter wajib rilis, lab tervalidasi lulus, ABO/Rh terkonfirmasi, belum kedaluwarsa,
   dan donasi asal tidak dibatalkan. Tidak ada rilis otomatis.
5. **Semua perubahan status lewat `StockLedger`**: penguncian baris plus update bersyarat
   (`where status = status_lama`), sehingga dua transaksi bersamaan tidak dapat mengeluarkan
   kantong yang sama. Ledger append-only (update/delete dilempar exception). Kuantitas ledger
   = perubahan stok fisik di UDD (+1/−1/0); kartu stok menghitung saldo berjalan.
6. **Status produk**: karantina, rilis, tidak layak, kedaluwarsa (di UDD); didistribusikan,
   dimusnahkan, dihapusbukukan (keluar). Retur kembali ke karantina untuk dinilai ulang.
   Kedaluwarsa ditandai terjadwal (`stock:expire`) dan juga diperiksa saat distribusi.
7. **FEFO/FIFO** sesuai pengaturan. Mengeluarkan kantong di luar urutan wajib alasan yang
   tercatat di ledger.
8. **Penyesuaian stok** hanya melalui pengajuan dengan alasan dan bukti, disetujui pengguna
   lain yang berwenang. Pemusnahan wajib alasan, dengan berita acara opsional.
9. **Donasi yang kantongnya sudah diolah atau diperiksa tidak dapat dibatalkan** dari modul
   donor; koreksi dilakukan lewat transaksi stok.
10. **Stok publik** (`DatabasePublicBloodStockProvider`) hanya menghitung kantong rilis, belum
    kedaluwarsa, dan berjenis komponen bertanda "Tampil di stok publik". Hasilnya hanya
    agregat per ABO, tanpa nomor kantong. Warna level memakai ambang "Semua komponen"; tanpa
    ambang ditampilkan "Tersedia". Dapat dimatikan di Pengaturan Stok. Data contoh tidak
    pernah dipakai untuk stok di luar mode lokal.
11. **Suhu** dicatat manual per lokasi dengan rentang dari master data. Nilai di luar rentang
    wajib disertai tindakan dan muncul sebagai peringatan. Integrasi sensor menunggu
    perangkat/akses (PRD 3.9).

## Konsekuensi

- Tanpa konfigurasi parameter lab, tidak ada produk yang dapat dirilis (sengaja, fail-safe).
- Task 7 memakai `StockPicker` dan `RecordStockMovement::distribute` di balik alur permintaan
  rumah sakit, serta menambah konfirmasi penggunaan/pengembalian dari rumah sakit.
- Scheduler server wajib aktif untuk penandaan kedaluwarsa.
