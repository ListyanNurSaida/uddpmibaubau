# ADR-0005: Pendonor, skrining, dan pengambilan darah

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 5 pada `docs/task.md`, PRD 7.2–7.3

## Konteks

Modul ini menyentuh keselamatan pendonor dan ketertelusuran kantong. PRD melarang penetapan
kelayakan otomatis (PRD 23) dan mewajibkan aturan klinis mengikuti SOP (PRD 3.1). Belum ada
SOP resmi yang diserahkan, dan belum ada persetujuan untuk library QR/barcode.

## Keputusan

1. **Kelayakan selalu diputuskan petugas.** Pertanyaan anamnesis/pemeriksaan disimpan di
   `screening_items` dan dikonfigurasi admin. Ambang yang diisi admin hanya menghasilkan
   penanda "perlu perhatian". Bila ada penanda dan petugas memilih "Layak", pertimbangan
   petugas wajib ditulis. Penangguhan/tidak layak wajib alasan dan tindak lanjut;
   penangguhan sementara wajib tanggal akhir. Tidak ada pertanyaan atau ambang bawaan.
2. **Skrining bersifat final dan menyimpan salinan pertanyaan** (label, satuan, opsi) bersama
   jawaban, sehingga perubahan pengaturan tidak mengubah riwayat. Koreksi = skrining baru.
   Isi jawaban tidak dicatat di audit log.
3. **Interval antar-donasi tidak dipaksakan sistem** (aturan klinis). Formulir menampilkan
   tanggal dan jarak hari donasi terakhir untuk ditinjau petugas.
4. **Penangguhan yang telah lewat menjadi "Penangguhan berakhir"**, bukan otomatis layak.
   Skrining baru saat penangguhan aktif/tidak layak memerlukan konfirmasi petugas.
5. **Kategori donor** (sukarela/pengganti) dipilih per kunjungan pada skrining dan diwarisi
   donasi. Donor pengganti wajib menyebut rumah sakit peminta; identitas/diagnosis pasien
   tidak dicatat di modul ini.
6. **Penomoran** memakai `NumberGenerator` (tabel `number_sequences`, penguncian baris dalam
   transaksi, format dari `config/donor.php`). Nomor kantong dapat dibuat sistem atau
   dipindai dari label pra-cetak. Unique index di database adalah penjaga terakhir.
   Format nomor kantong wajib dikonfirmasi dengan SOP pelabelan (mis. ISBT 128) sebelum
   produksi.
7. **Donasi tidak pernah dihapus.** Pembatalan memakai status `voided` dengan alasan; nomor
   donasi dan kantong tetap terpakai. Satu skrining hanya untuk satu donasi; pengambilan
   hanya dari skrining "Layak" pada hari yang sama (`DONOR_SCREENING_VALID_DAYS`).
8. **Deduplikasi**: pencocokan nomor identitas, nama + tanggal lahir, dan telepon yang
   dinormalisasi. Registrasi yang mirip wajib dikonfirmasi. Penggabungan manual dengan
   alasan memindahkan skrining dan donasi, menyalin kolom terpilih, lalu mengarsipkan data
   sekunder (`merged_into_id`). Data dengan nomor identitas berbeda ditolak.
9. **Barcode Code 128 dibuat sendiri** (`App\Support\Barcode\Code128`, SVG) tanpa dependensi
   baru; hasilnya diverifikasi dengan decoder independen. Pemindaian: scanner mode keyboard
   dan `BarcodeDetector` browser. QR menunggu persetujuan library.
10. **Akses data kesehatan dipisah**: `donor-screenings.view` untuk jawaban dan alasan
    skrining, `donation-reactions.view` untuk reaksi. NIK disamarkan di daftar dan bagi
    pengguna tanpa hak ubah, tidak ikut ekspor, dan dimasking di audit.
11. **Reaksi donor** dicatat append-only per donasi: jenis (master data, sesuai daftar PRD),
    waktu muncul, tingkat keparahan, tindakan, kondisi akhir, dan tindak lanjut.
12. **Grafik laporan** memakai dua warna kategorikal yang lolos validasi buta warna untuk
    mode terang dan gelap. Legenda selalu tampil dan tersedia tampilan tabel.

## Konsekuensi

- UDD wajib mengisi Pengaturan Skrining sesuai SOP sebelum produksi; tanpa itu, form hanya
  mencatat keputusan dan alasan.
- Golongan darah pada data pendonor berstatus "belum terkonfirmasi lab" sampai modul
  laboratorium (Task 6) mengonfirmasinya, dan tidak dicetak pada label kantong.
- Task 6 memakai `donations.bag_number` sebagai identitas kantong asal komponen.
