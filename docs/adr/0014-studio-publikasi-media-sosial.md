# ADR-0014: Studio Publikasi Media Sosial, QR tanpa dependensi, dan ekspor PNG/JPG/PDF

- Status: Diterima
- Tanggal: 2026-11-29
- Terkait: Task 14 pada `docs/task.md`, PRD 13

## Konteks

PRD 13 meminta modul **Studio Publikasi** untuk membuat materi media sosial (Instagram 1:1, 4:5, 9:16; Facebook; TikTok; A4; dan ukuran kustom) yang terhubung ke data stok tervalidasi, memiliki preview area aman, QR Code tautan publik, template resmi PMI, penyimpanan draft/duplikasi/versi, persetujuan sebelum publikasi, serta ekspor PNG/JPG/PDF tanpa menambah dependensi eksternal baru.

## Keputusan

1. **Preset & validasi dimensi terpusat.** Daftar preset platform dan margin area amannya disimpan di `config/publications.php` sehingga dapat diperbarui jika pedoman platform berubah. `DimensionValidator` memvalidasi ukuran kustom (`320–4096 px`, rasio `0.25–4.0`) agar tetap terbaca.
2. **QR Code tanpa dependensi.** `App\Support\Barcode\QrMatrix` menghasilkan matriks QR Code Model 2 (Versi 1–5, ECC L) dalam bentuk matriks biner, SVG (untuk preview editor), dan langsung digambar ke kanvas GD saat ekspor.
3. **Sumber data stok tervalidasi.** Snapshot stok di editor dan renderer selalu diambil melalui `PublicBloodStockProvider` lengkap dengan waktu pembaruan dan catatan konfirmasi petugas.
4. **Persetujuan wajib sebelum ekspor resmi.** Desain berstatus `draft`/`in_review`/`rejected` dapat disunting atau diduplikasi; ekspor resmi PNG/JPG/PDF (`publications.export`) hanya diizinkan setelah materi berstatus `approved`, dan materi yang disetujui diubah melalui `revise` (versi baru `draft`) atau `duplicate`.
5. **Ekspor PNG/JPG/PDF berbasis PHP GD.** `PublicationRenderer` merender kanvas persis pada `width_px × height_px` menggunakan ekstensi `gd` (`imagepng`, `imagejpeg`) serta membungkus aliran JPEG resolusi penuh ke dalam PDF 1.4 (`/DCTDecode`) agar ukuran halaman cetak A4 dan rasio media sosial tetap akurat tanpa library pihak ketiga.

## Konsekuensi

- Pengujian otomatis memverifikasi dimensi pixel (`getimagesizefromstring`), header/objek PDF (`%PDF-1.4`, `/DCTDecode`, `/Width`, `/Height`), persetujuan publikasi, serta pencatatan audit ekspor.
- Apabila font TrueType sistem tersedia (`Segoe UI`, `Arial`, `DejaVu Sans`), teks dirender anti-aliased; bila tidak, sistem memakai fallback bitmap GD agar tetap portabel.
