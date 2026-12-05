# ADR-0012: Logistik berbasis kartu stok, dokumen bertipe, dan pembekuan gudang saat opname

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 12 pada `docs/task.md`, PRD 10

## Konteks

PRD 10 meminta logistik berbasis **kartu stok dan transaksi**, bukan kolom jumlah yang diedit.
Ada sembilan jenis dokumen (permintaan pengadaan, PO, penerimaan, permintaan/pengeluaran,
transfer, retur vendor, retur unit, barang rusak/hilang/kedaluwarsa, stock opname). Barang medis
dan reagen perlu batch serta kedaluwarsa, dan transaksi yang sudah diposting tidak boleh dihapus.

## Keputusan

1. **Satu tabel dokumen bertipe** (`logistic_documents` + `logistic_document_lines`). Definisi tipe
   (label, permission lihat/buat, arah stok) ada di `config/logistics.php`. Alur per tipe ada di
   action terpisah: `ProcurementWorkflow`, `IssueWorkflow`, `StockTransactionWorkflow`,
   `StockOpnameWorkflow`. Daftar, detail, cetak, dan ekspor memakai satu set halaman.
2. **Saldo per lot.** `logistic_stock_lots` menyimpan saldo per barang × gudang × lot
   (batch|kedaluwarsa|serial dalam satu kolom unik `lot_key`, agar NULL tidak lolos indeks unik).
   Hanya `InventoryLedger` yang mengubahnya. Setiap perubahan menghasilkan baris
   `logistic_movements` (append-only; model menolak update/delete). Kartu stok menghitung saldo
   berjalan dari ledger.
3. **Konkurensi.** `InventoryLedger` mengunci baris gudang yang terlibat (urut id), lalu baris lot
   `FOR UPDATE`, memeriksa saldo tidak negatif, dan menulis ledger dalam satu transaksi. Lot baru
   dibuat dengan `insertOrIgnore` lalu dikunci. Uji 12 proses paralel di MariaDB lulus tanpa saldo
   negatif dan tanpa deadlock.
4. **FEFO.** Pengeluaran tanpa batch dipilih dialokasikan ke kedaluwarsa terdekat. Batch yang sudah
   kedaluwarsa tidak pernah dikeluarkan otomatis; batch itu harus dikeluarkan lewat dokumen barang
   kedaluwarsa.
5. **Penerimaan dengan karantina.** Barang datang berstatus "menunggu pemeriksaan" dan belum
   menambah stok. Pemeriksa mencatat jumlah diterima/ditolak (beralasan); hanya yang diterima
   diposting. Hasilnya penuh/sebagian/ditolak, dan status PO mengikuti sisa pesanan.
6. **Pemisahan tugas.** Pembuat/pemohon tidak dapat menyetujui pengadaan, permintaan barang,
   berita acara, dan opname miliknya. Pemeriksa penerimaan berbeda dari pencatat (dapat dimatikan
   di pengaturan untuk SDM terbatas).
7. **Pengeluaran darurat** langsung diposting dan wajib disahkan pejabat lain dalam batas jam yang
   diatur. Yang terlambat ditandai di dashboard dan ringkasan harian.
8. **Stock opname membekukan gudang.** Saldo sistem per lot dicatat saat mulai. Selama opname,
   `InventoryLedger` menolak transaksi lain di gudang itu, sehingga selisih = fisik − sistem tetap
   akurat. Selisih beralasan diposting setelah disahkan.
9. **Reversal, bukan hapus.** Dokumen bermovement tidak dapat dihapus. Reversal membalik setiap
   baris ledger (`reversal_of_id`) dan ditolak bila stok sudah terpakai.
10. **Tanpa asumsi akuntansi.** Harga dan pajak disimpan per dokumen. Laporan menampilkan nilai
    dokumen, bukan penilaian persediaan. FIFO/rata-rata tertimbang ditambahkan setelah ditetapkan
    bagian keuangan.
11. **Permintaan barang oleh semua pegawai** tanpa permission khusus (seperti Disposisi Saya).
    Pemohon hanya melihat dokumennya sendiri; akun portal rumah sakit ditolak.

## Konsekuensi

- Saldo awal dimasukkan lewat penerimaan atau opname, bukan isian langsung.
- Aturan pelacakan batch/kedaluwarsa/serial terkunci setelah barang dipakai transaksi.
- Laporan berupa CSV; XLSX/PDF native menunggu persetujuan library (cetak lewat halaman A4).
