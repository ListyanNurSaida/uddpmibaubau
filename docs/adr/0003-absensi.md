# ADR-0003 — Absensi pegawai

- **Status:** Diterima
- **Tanggal:** 28 November 2026

## Keputusan

1. **Waktu dari server.** Jam absen selalu `now()` server (zona `APP_TIMEZONE`). Field waktu
   dari perangkat diabaikan. Layar menampilkan jam yang disinkronkan dengan server.
2. **Mode verifikasi** (Pengaturan Absensi): `location`, `photo`, atau `location_photo`.
   Satu pengaturan berlaku untuk seluruh pegawai.
3. **Validasi lokasi di server** (`AttendanceVerifier`): koordinat wajib ada, akurasi ≤ batas
   (default 100 m), dan jarak haversine ke lokasi kerja ≤ radius. Pegawai yang punya
   lokasi kerja tetap hanya boleh absen di lokasi itu; lainnya di lokasi aktif mana pun.
   Catatan: GPS palsu (fake GPS) tidak dapat dicegah sepenuhnya oleh aplikasi web;
   akurasi, jarak, IP, dan user-agent dicatat untuk penelusuran.
4. **Foto** diambil lewat `getUserMedia` (kamera langsung, bukan galeri), disimpan di disk
   privat `local` (`storage/app/private/attendance/Y/m`), beserta hash SHA-256. Foto hanya
   dapat dibuka pemiliknya atau pengguna dengan `attendance.view` (dan dicatat di audit).
5. **Shift & tanggal kerja.** Shift ditetapkan per pegawai. Terlambat bila masuk melewati
   jam masuk + toleransi; `late_minutes` dihitung dari jam masuk shift. Shift yang melewati
   tengah malam memakai tanggal mulai shift sebagai tanggal kerja.
6. **Satu absensi per pegawai per tanggal kerja** (unique index + transaksi).
7. **Izin/sakit/cuti/dinas & koreksi** memakai alur pengajuan → persetujuan/penolakan
   (penolakan wajib alasan, tidak dapat memproses pengajuan sendiri). Koreksi yang
   disetujui mengubah/membuat absensi (`source = correction`) dan menyimpan nilai asli.
8. **Rekap.** Hari kerja = hari sesuai pengaturan, bukan hari libur, sampai kemarin.
   "Tanpa keterangan" = hari kerja tanpa absen masuk dan tanpa pengajuan yang disetujui.

## Belum dikerjakan

- Jadwal/roster per tanggal (pergantian shift harian) — saat ini shift tetap per pegawai.
- Ekspor `.xlsx`/`.pdf` asli (sementara CSV + cetak browser) — menunggu library Task 15.
- Persetujuan berjenjang oleh atasan langsung — saat ini oleh pemegang permission.
