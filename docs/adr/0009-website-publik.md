# ADR-0009: Halaman website publik dan cek status permintaan

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 9 pada `docs/task.md`, PRD 8.3, design.md

## Keputusan

1. **Blade murni** untuk semua halaman publik (profil, layanan, syarat donor, jadwal, stok,
   berita, kontak, formulir, dan cek status) dengan layout, SEO, Open Graph, dan canonical
   bersama. Tidak ada bundle React di sisi publik.
2. **Konten dapat diubah tanpa kode** (Pengaturan → Konten Website, permission
   `website-content`). Nilai disimpan di tabel `settings` sebagai `udd.website.*`.
   Persyaratan donor tidak berisi angka klinis bawaan; isinya wajib mengikuti SOP UDD.
3. **Stok publik** hanya berupa agregat per golongan dan per komponen dari
   `PublicBloodStockProvider` (kantong yang sudah dirilis, belum kedaluwarsa, dan bertanda
   tampil publik), lengkap dengan waktu pembaruan dan disclaimer. Nomor kantong maupun data
   pasien tidak pernah ditampilkan.
4. **Formulir permintaan** kini dapat diindeks mesin pencari. Persetujuan dicatat beserta
   versinya (`consent_at`, `consent_version`), dan setiap pengajuan tercatat di audit log.
   Perlindungan anti-spam berupa honeypot dan pembatasan laju; CAPTCHA belum dipasang
   karena membutuhkan layanan pihak ketiga.
5. **Cek status** memerlukan nomor permintaan plus 4 digit terakhir telepon pemohon, dan hanya
   berlaku untuk permintaan bersumber publik. Pesan galatnya sama untuk nomor yang tidak ada
   maupun telepon yang salah, lajunya dibatasi 10 per 10 menit, dan setiap pengecekan dicatat
   di audit. Yang ditampilkan hanya status umum: tanpa rumah sakit, rincian kebutuhan, data
   pasien, atau alasan penolakan internal.
