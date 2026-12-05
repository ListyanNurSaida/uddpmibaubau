# ADR-0016: Pengeluaran Darah dan Jejak Pemakaian Unit

- **Status:** Diterima
- **Tanggal:** 2026-11-30
- **Task Terkait:** Bagian 16 (`docs/task.md`)

## Konteks

Unit Donor Darah PMI membutuhkan tampilan operasional yang berfokus pada **unit darah keluar (`blood_request_allocations` berstatus `dispatched`)** untuk menjawab pertanyaan audit secara langsung: kantong mana yang keluar, ke rumah sakit mana, atas permintaan dan persetujuan siapa, siapa petugas yang menyerahkan beserta bukti serah terima, status pemakaian aktual di rumah sakit, riwayat lengkap per kantong, serta laporan pemakaian. Di saat yang sama, identitas pasien tidak boleh terbuka untuk petugas yang tidak berwenang dan notifikasi WhatsApp/SMS hanya boleh dikirim jika status rumah sakit memenuhi syarat.

## Keputusan

1. **Pusat Jejak Berbasis Alokasi Terserah-terimakan (`BloodOutflowService` & `BloodOutflowController`):**
   - Menambahkan halaman daftar `/distributions` (`distributions.index`), detail jejak unit `/distributions/{allocation}` (`distributions.show`), dan laporan pemakaian `/distributions/usage-report` (`distributions.report`) beserta ekspor XLSX/PDF/CSV teraudit menggunakan `TabularExporter`.
   - Query memfilter alokasi berstatus `dispatched` dan menggabungkan data `blood_dispatches`, `blood_requests` (verifikator & pemberi persetujuan), `blood_components`, `hospitals`, serta log konfirmasi RS dan `recipient_messages`.
2. **Pembatasan Identitas Pasien Berbasis Permission:**
   - Menambahkan grup permission `distributions` (`view`, `view-patient`, `export`, `print`) di `config/permissions.php`.
   - Daftar pengeluaran (`/distributions`) dan berkas ekspor secara bawaan selalu menyamarkan referensi rekam medis pasien (`maskedPatientReference()`).
   - Halaman detail (`/distributions/{allocation}`) hanya menampilkan `patient_reference` utuh, `patient_initials`, `indication`, dan nomor kontak pemohon utuh apabila pengguna memiliki permission `distributions.view-patient`.
3. **Pembatasan Komunikasi WhatsApp/SMS & Penggabungan Timeline:**
   - Tautan ke `communications.create` hanya diaktifkan jika pengguna memiliki `recipient-communications.create` **dan** `hospital_status` kantong berada di `config('messaging.notifiable_hospital_statuses')` (`received` atau `used`).
   - Timeline unit menyatukan event permintaan induk, event spesifik kantong dari `blood_request_events`, konfirmasi retur UDD (`return_received_at`), serta log pengiriman `recipient_messages` secara kronologis.

## Konsekuensi

- Petugas pengawasan maupun Kepala UDD dapat memantau jejak pengeluaran darah dan ekspor laporannya tanpa membuka identitas medis pasien.
- Pembaruan status RS tetap memakai `ConfirmHospitalUsage` sehingga aturan alasan, bukti retur/pemusnahan, dan histori audit tetap seragam antara modul permintaan dan modul pengeluaran.
