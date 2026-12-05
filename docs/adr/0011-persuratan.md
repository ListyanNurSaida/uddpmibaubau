# ADR-0011: Persuratan, penomoran atomik, dan dokumen final yang dibekukan

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 11 pada `docs/task.md`, PRD 9

## Konteks

UDD membutuhkan register surat masuk, disposisi, dan surat keluar resmi. Nomor surat
keluar bersifat legal: tidak boleh ganda, tidak boleh dipakai ulang, dan isinya tidak boleh
berubah setelah ditandatangani. Belum ada persetujuan untuk library PDF/XLSX, QR, atau
tanda tangan elektronik.

## Keputusan

1. **Dua penomoran terpisah.** Surat masuk mendapat nomor agenda internal saat diregistrasi.
   Nomor asli pengirim disimpan apa adanya. Surat keluar baru bernomor saat **disetujui**;
   draf dan surat yang diajukan tidak memesan nomor.
2. **Pola dapat diatur** dengan penanda `{SEQ:n}`, `{KODE}`, `{UDD}`, `{BULAN}`,
   `{BULAN_ROMAWI}`, `{TAHUN}`, `{TAHUN2}`. Reset per tahun, per tahun + jenis, per bulan,
   atau tidak pernah. Jenis surat dapat memiliki pola sendiri.
3. **Sequence atomik.** Baris sequence dikunci dengan `SELECT … FOR UPDATE`. Baris baru dibuat
   dengan `insertOrIgnore` hanya bila belum ada, lalu dikunci lagi. Transaksi diulang hingga
   3 kali bila terjadi deadlock. Nomor yang sudah ada di tabel dilewati. Indeks unik menjadi
   pertahanan terakhir. Uji 12 proses paralel di MariaDB menghasilkan 300 nomor unik tanpa
   celah. Pola kunci yang sama kini dipakai `NumberGenerator` (sebelumnya rentan deadlock
   karena `insertOrIgnore` mendahului kunci).
4. **Pemisahan peran.** Pembuat draf tidak dapat menyetujui suratnya sendiri. Persetujuan
   mewajibkan penandatangan aktif berjenis dokumen "Surat".
5. **Dokumen final dibekukan.** Saat terbit disimpan `final_snapshot` (JSON) dan `content_hash`
   (SHA-256). Model menolak perubahan isi setelah terbit, dan surat bernomor tidak dapat
   dihapus. Setiap simpan menambah baris `outgoing_letter_versions` (append-only). Koreksi
   dilakukan melalui ralat (surat baru dengan `parent_id`). Pembatalan menyimpan alasan, dan
   nomornya tidak dipakai ulang.
6. **Berkas tidak ditimpa.** Pindaian, lampiran, pindaian bertanda tangan, dan bukti kirim
   disimpan sebagai baris baru `letter_files` di disk privat, dan diunduh lewat controller
   berizin.
7. **Kerahasiaan.** Surat Terbatas/Rahasia, atau berjenis terbatas, hanya terlihat oleh pembuat,
   penerima disposisi, dan permission `confidential-letters.view`. Notifikasi disposisi hanya
   memuat nomor agenda dan tenggat, tanpa perihal.
8. **Disposisi berjenjang.** Penerima dapat meneruskan disposisi miliknya. Status selesai
   mewajibkan isian tindak lanjut. Pengingat harian (`letters:remind-dispositions`) dikirim
   sekali per hari untuk disposisi yang mendekati atau melewati tenggat.
9. **Cetak tanpa library.** Halaman Inertia A4 dengan kop dari Profil UDD (atau gambar kop)
   dicetak atau disimpan sebagai PDF dari browser. Draf dan surat batal diberi watermark.
   Register diekspor CSV dengan filter dan permission yang sama dengan tabel.

## Konsekuensi

- Nomor bisa "berlubang" hanya bila surat terbit lalu dibatalkan. Hal ini disengaja dan
  tercatat di timeline.
- PDF dari server, XLSX native, QR verifikasi, dan TTE dapat ditambahkan setelah library
  disetujui tanpa mengubah model data (snapshot + hash sudah tersedia).
- Kunci `udd.website` (alamat situs) dipindah ke `udd.website_url` karena bertabrakan dengan
  konten website publik `udd.website.*` dari Task 9.
