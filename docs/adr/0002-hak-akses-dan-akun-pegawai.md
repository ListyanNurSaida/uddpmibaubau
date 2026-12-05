# ADR-0002 — Hak akses (RBAC) dan akun pegawai

- **Status:** Diterima
- **Tanggal:** 27 November 2026

## Keputusan

1. **RBAC dibangun sendiri, tanpa paket tambahan.** Tabel `roles`, `permissions`,
   `permission_role`, `role_user`, `permission_user`. Permission efektif = gabungan
   permission dari semua role + permission langsung.
2. **Katalog permission di kode** (`config/permissions.php`), nama `{resource}.{action}`.
   `php artisan access:sync-permissions` (juga dipanggil seeder) membuat permission
   baru, menghapus yang tidak terpakai, dan membuat role bawaan yang belum ada tanpa
   menimpa role yang sudah diubah admin.
3. **Setiap permission otomatis menjadi Gate ability** dengan nama yang sama, sehingga
   dipakai konsisten lewat `can:` middleware, `Gate::authorize`, `$user->can()`, dan
   Policy. Role `is_super_admin` lolos semua Gate; akun nonaktif ditolak semua Gate.
4. **Anti-eskalasi** (`AccessGrantGuard`): pengguna hanya dapat memberikan permission
   yang ia miliki; hanya Super Administrator yang dapat memberikan role Super
   Administrator; sistem menolak menonaktifkan/mencabut Super Administrator aktif terakhir.
5. **User ≠ Employee.** `users` = akun login; `employees` = data kepegawaian, relasi 1–1
   opsional. Registrasi publik dan hapus-akun-sendiri dinonaktifkan; akun dibuat dan
   dinonaktifkan oleh admin (wajib alasan, sesi langsung diakhiri).
6. **Unit kerja & jabatan hanya berubah lewat mutasi** (`employee_mutations`,
   append-only) agar riwayat tidak hilang.
7. **Semua perubahan akses diaudit** dengan nilai sebelum/sesudah (`roles.*`,
   `users.access_updated`, `access.copied`, `users.deactivated`, `users.force_logout`).

## Belum dikerjakan (butuh persetujuan)

- Impor/ekspor Excel & PDF pegawai: memerlukan library (mis. `maatwebsite/excel`,
  `barryvdh/laravel-dompdf`). Akan dipasang bersama service ekspor Task 15.
- 2FA: menunggu kebijakan UDD.
- Cakupan data per unit/rumah sakit: dibuat saat modul yang membutuhkannya dibangun.
