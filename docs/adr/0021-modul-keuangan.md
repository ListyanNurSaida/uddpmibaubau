# ADR-0021: Modul Keuangan UDD (Kas/Bank, Tarif BPPD, Mutasi & Tagihan Rumah Sakit)

- **Status:** Diterima
- **Tanggal:** 2026-11-30
- **Permintaan Terkait:** Penambahan Modul Keuangan

## Konteks

Operasional UDD PMI Baubau membutuhkan pencatatan keuangan terintegrasi untuk memantau saldo akun kas tunai dan rekening bank, menetapkan tarif Biaya Pengganti Pengolahan Darah (BPPD) per jenis komponen darah sesuai ketentuan resmi UDD, mencatat mutasi pemasukan dan pengeluaran beserta bukti dukung privat, serta menerbitkan dan melacak pelunasan tagihan BPPD rumah sakit dari dokumen serah terima darah (`blood_dispatches`).

## Keputusan

1. **Skema Ledger & Tagihan BPPD (`FinanceAccount`, `FinanceTariff`, `FinanceTransaction`, `FinanceInvoice`, `FinanceInvoiceItem`, `FinancePayment`):**
   - Seluruh angka nominal disimpan sebagai bilangan bulat (`unsignedBigInteger` / `bigInteger` dalam Rupiah) dan pengubahan saldo dijalankan di dalam transaksi database dengan `lockForUpdate()`.
   - `finance_tariffs` menyimpan tarif BPPD per `component_type_id` yang ditetapkan melalui antarmuka admin; aplikasi tidak menyertakan tarif klinis bawaan yang di-hardcode di seeder.
2. **Kontrol Pemisahan Tugas & Koreksi Non-Destruktif (`FinanceLedgerService`):**
   - Pemasukan langsung berstatus `posted` dan menambah saldo akun kas/bank, sedangkan pengeluaran masuk dalam status `pending_approval` dan baru mengurangi saldo setelah disetujui oleh pejabat berwenang selain pembuat (`four-eyes check`, dengan pengecualian `super-admin`), sekaligus mencegah saldo akun menjadi negatif.
   - Transaksi yang sudah `posted` tidak dihapus maupun diubah nominalnya; pembatalan dilakukan lewat jurnal balik (`reverse`) sehingga jejak audit tetap utuh.
   - Lampiran bukti transaksi dipindai oleh `UploadedFileScanner`, disimpan pada disk privat `local`, dan disajikan melalui endpoint terotorisasi dengan header `Cache-Control: private, no-store`.
3. **Penagihan BPPD Terhubung Serah Terima Darah (`FinanceInvoiceService`):**
   - Tagihan BPPD dapat dibuat otomatis dari `BloodDispatch` menggunakan tarif aktif tiap komponen darah dengan validasi pencegahan penagihan ganda atas pengiriman darah yang sama.
   - Pencatatan pembayaran (`pay`) memperbarui status tagihan (`issued` -> `partially_paid` -> `paid`) sekaligus memposting transaksi pemasukan berkategori `bppd` ke akun kas/bank tujuan secara atomik.
4. **RBAC & Antarmuka Pengguna (`config/permissions.php`, `routes/finance.php`, `resources/js/pages/finance/*`):**
   - Menambahkan kelompok izin `finance`, `finance-accounts`, `finance-tariffs`, `finance-transactions`, dan `finance-invoices` beserta template peran `keuangan` serta akses penuh bagi `kepala-udd`.
   - Seluruh tabel mutasi dan tagihan mendukung pencarian, pengurutan, paginasi, ekspor XLSX/PDF/CSV teraudit melalui `TabularExporter`, dan pencatatan `AuditLog`.

## Konsekuensi

- Bendahara, staf keuangan, dan Kepala UDD memiliki alur kas, persetujuan pengeluaran, serta penagihan piutang BPPD rumah sakit yang teraudit dan terpisah tegas dari akun portal rumah sakit eksternal.
- Tarif BPPD per komponen darah perlu ditetapkan terlebih dahulu oleh admin/pengurus keuangan sebelum tagihan otomatis dari dokumen serah terima darah dapat diterbitkan.
