# ADR-0007: Permintaan darah, portal rumah sakit, dan distribusi

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 7 pada `docs/task.md`, PRD 3, 7.5, 8.3

## Konteks

Permintaan datang dari tiga sumber: petugas UDD, portal rumah sakit, dan masyarakat. PRD
menegaskan stok hanya berkurang melalui transaksi distribusi sah, data pasien minimal dan
terlindungi, data antar-RS terisolasi, dan distribusi tidak sama dengan transfusi. Belum ada
SOP uji kompatibilitas atau substitusi golongan yang diserahkan.

## Keputusan

1. **Model data**: `blood_requests` (referensi pasien, indikasi, dan telepon pemohon
   dienkripsi; telepon juga disimpan tersamar), `blood_request_items`,
   `blood_request_allocations` (satu baris = satu kantong untuk satu item),
   `blood_dispatches` (serah terima), `blood_request_events` (timeline append-only), dan
   `blood_request_attachments` (berkas privat).
2. **Status permintaan**: menunggu verifikasi (publik) / diajukan → diverifikasi (+prioritas)
   → disetujui → terpenuhi sebagian / terpenuhi, atau ditolak / dibatalkan / ditutup. Transisi
   diperiksa pada baris terkunci. Penolakan, pembatalan, dan penutupan wajib beralasan dan
   melepas kantong yang dialokasikan.
3. **Alokasi memesan kantong** lewat `StockLedger` (`released → reserved`, kuantitas 0), sehingga
   kantong tidak tampil di stok publik dan tidak dapat dipesan permintaan lain. Kantong
   dialokasikan yang menjadi tidak layak atau kedaluwarsa otomatis membatalkan alokasinya.
4. **Tidak ada aturan klinis bawaan.** Hasil uji kompatibilitas dicatat petugas. Hasil
   "inkompatibel" selalu ditolak. "Tidak diperlukan" hanya boleh bila komponen ditandai
   tidak wajib uji silang di master data. Golongan berbeda tidak pernah diusulkan otomatis
   dan wajib alasan tertulis. Melompati urutan FEFO/FIFO juga wajib alasan.
5. **Stok berkurang hanya saat serah terima** (`reserved → distributed`, −1). Rute distribusi
   langsung dari halaman kantong dihapus. Serah terima menghasilkan berita acara bernomor dan
   ber-barcode; bukti bertanda tangan diunggah.
6. **Distribusi ≠ transfusi.** Setelah serah terima status RS = "dikirim". Status berubah hanya
   melalui konfirmasi: dikirim → diterima → digunakan, atau dikembalikan / dimusnahkan
   (wajib alasan + bukti). Bila petugas UDD mencatat atas nama RS, sumber informasinya wajib
   ditulis. Retur fisik tetap dicatat terpisah di stok (masuk karantina).
7. **Isolasi portal**: akun RS memiliki `hospital_id`. Gate menolak semua ability selain
   `hospital-portal.*` untuk akun RS, sehingga salah memberi permission internal tetap tidak
   membuka data UDD. Query portal dibatasi per RS, dan data RS lain menjawab 404. Menu internal
   disembunyikan dan permission yang dibagikan ke frontend ikut difilter.
8. **Formulir publik** (Blade): honeypot, throttle, persetujuan wajib, pernyataan bukan
   jaminan ketersediaan, dan halaman `noindex`.

## Konsekuensi

- SOP uji silang/substitusi golongan harus dituangkan ke master data dan prosedur kerja; sistem
  hanya menegakkan pencatatan dan alasan.
- Laporan distribusi dihitung dari alokasi yang benar-benar dikirim.
- Notifikasi ke pemohon (WhatsApp/SMS) menunggu Task 8; belum ada integrasi palsu.
