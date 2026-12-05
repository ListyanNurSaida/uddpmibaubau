# ADR-0010: Notifikasi in-app, suara, dan Web Push tanpa dependensi baru

- Status: Diterima
- Tanggal: 2026-11-28
- Terkait: Task 10 pada `docs/task.md`, PRD 8.4, 18

## Konteks

Petugas perlu tahu segera saat ada permintaan darah baru, baik ketika dashboard terbuka
maupun tidak. Server target diperkirakan hosting/XAMPP tanpa jaminan proses WebSocket, dan
penambahan dependensi (Reverb, laravel-echo, minishlink/web-push) memerlukan persetujuan.

## Keputusan

1. **In-app** memakai kanal `database` Laravel (tabel `notifications` dengan kolom tambahan
   `acknowledged_at`), dikirim sinkron saat permintaan tersimpan (`DB::afterCommit`).
   Dashboard melakukan polling ke `/notifications/feed` setiap `push.poll_interval` detik.
   Broadcasting WebSocket dapat menggantikan polling kelak tanpa mengubah model data.
2. **Suara** dihasilkan Web Audio (tanpa berkas), hanya bila pengguna sudah berinteraksi
   dengan halaman dan tidak mematikan suara. Ada nada lebih panjang untuk urgensi darurat.
3. **Web Push** diimplementasikan langsung dengan OpenSSL PHP:
   - Enkripsi RFC 8291/8188 (aes128gcm) dan JWT VAPID ES256 (RFC 8292).
   - Hasilnya diverifikasi silang dengan pustaka Python independen (`http_ece`,
     `cryptography`) sebanyak 300 kali tanpa kegagalan.
   - Tes Pest melakukan dekripsi dari sisi penerima.
   - Langganan yang dijawab 404/410, atau gagal berulang, dihapus.
4. **Service worker** `public/sw.js` hanya menangani push dan klik (tanpa cache offline).
   Izin diminta secara kontekstual lewat tombol di halaman Notifikasi. UI menjelaskan dengan
   jujur kondisi tidak didukung, non-HTTPS, izin diblokir, atau iOS tanpa PWA.
5. **Penerima** ditentukan oleh `notification_rules` (event × role × unit × shift, opsi
   hanya saat jam shift, filter urgensi, kanal). Penerima selalu dibatasi pada pengguna
   internal aktif yang memiliki permission event (`blood-requests.view`). Akun rumah sakit
   tidak pernah menerima notifikasi ini.
6. **Payload minimal**: nomor permintaan, urgensi, dan sumber, ditambah URL internal. Tidak
   memuat data pasien, rumah sakit pemohon publik, atau indikasi klinis.
7. **Fallback** email/WhatsApp/SMS hanya untuk urgensi yang dikonfigurasi dan hanya bila
   kanalnya benar-benar aktif. Setiap pengiriman tercatat di `notification_deliveries`.
   Kegagalan notifikasi tidak pernah menggagalkan pencatatan permintaan.

## Konsekuensi

- Keterlambatan in-app paling lama satu interval polling. WebSocket bisa ditambahkan bila
  server mendukung dan paketnya disetujui.
- Uji pengiriman push ke perangkat nyata dilakukan di server HTTPS produksi/staging. Sandbox
  pengembangan tidak dapat menjangkau layanan push browser.
