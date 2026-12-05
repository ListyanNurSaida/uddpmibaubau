# ADR-0001 — Arsitektur dasar SIMUDD PMI

- **Status:** Diterima (dengan satu catatan terbuka: versi Laravel)
- **Tanggal:** 27 November 2026

## Konteks

PRD menetapkan Laravel 13, MySQL, Inertia React untuk aplikasi internal, dan Blade
untuk landing page publik yang SEO-friendly. Proyek dimulai dari Laravel React
Starter Kit yang sudah terpasang.

## Keputusan

1. **Modular monolith.** Satu aplikasi Laravel dengan batas domain yang jelas
   (lihat `docs/standar-teknis.md`). Tidak ada microservice pada tahap awal.
2. **Dua lapisan tampilan yang dipisah tegas.**
   - Publik: Blade + Tailwind (`resources/css/landing.css`, `resources/js/landing.ts`),
     controller di `App\Http\Controllers\PublicWebsite`, view di `resources/views/public`.
     Tidak memuat React agar halaman ringan dan dirender server-side.
   - Internal: Inertia React + TypeScript (`resources/js`), komponen bersama di
     `resources/js/components/shared`.
3. **Data publik melalui kontrak.** Landing page membaca stok, jadwal, dan berita
   lewat interface di `App\Contracts\PublicWebsite`. Sebelum modul stok (Task 6) dan
   kegiatan (Task 13) tersedia, dipakai `EmptyPublicWebsiteProvider` yang
   menampilkan empty state. Data contoh (`SamplePublicWebsiteProvider`) hanya aktif
   bila `APP_ENV=local` **dan** `LANDING_DEMO_DATA=true`, serta selalu berlabel
   "Data contoh". Ini mencegah angka stok tidak tervalidasi tampil ke publik.
4. **Audit terpusat append-only.** Tabel `audit_logs` + `App\Services\Audit\AuditLogger`.
   Model `AuditLog` menolak update/delete. Nilai sensitif dimasking otomatis.
   Login berhasil/gagal dan logout sudah tercatat.
5. **Identitas UDD sementara di `config/udd.php`** (dibaca dari `.env`). Akan dipindah
   ke tabel pengaturan pada Task 4/18 tanpa mengubah view (view hanya membaca
   satu sumber).
6. **Zona waktu & bahasa.** Default `Asia/Makassar` (WITA) dan locale `id`.
   Format tampilan memakai `App\Support\Format` (PHP) dan `resources/js/lib/format.ts`.
7. **Tabel server-side.** `App\Support\TableQuery` (whitelist sort/pencarian, show
   entries 10/25/50/100/Semua dengan batas aman) dipasangkan dengan komponen React
   `DataTable`.

## Catatan terbuka — versi Laravel

Starter kit terpasang memakai **Laravel 12.74** (`composer.json`: `laravel/framework ^12.0`),
sedangkan PRD menetapkan **Laravel 13**. Upgrade **belum** dilakukan karena mengubah
dependensi memerlukan persetujuan (AGENTS.md). Rekomendasi: lakukan upgrade pada
cabang terpisah sebelum modul bisnis (Task 2 dst.) dibangun, lalu jalankan seluruh
test. Seluruh kode baru ditulis kompatibel dengan Laravel 12 dan 13.

## Konsekuensi

- Halaman publik baru (Task 9) cukup menambah controller di `PublicWebsite`, view di
  `resources/views/public`, dan entri di `SitemapController`.
- Implementasi stok publik berbasis database pada Task 6 cukup mengikat ulang
  `PublicBloodStockProvider` di `AppServiceProvider`.
