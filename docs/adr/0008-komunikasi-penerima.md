# ADR-0008: Komunikasi penerima melalui WhatsApp/SMS

- Status: Diterima (driver produksi menunggu keputusan provider)
- Tanggal: 2026-11-28
- Terkait: Task 8 pada `docs/task.md`, PRD 3 (prinsip 7 dan 9), 7.6, 22 (no. 12), 23

## Konteks

PRD meminta pemberitahuan kepada pasien/keluarga setelah rumah sakit mengonfirmasi
penggunaan darah. Pesan hanya boleh dikirim ke kontak yang sah melalui provider terkonfigurasi
dan template yang ditinjau, tanpa data klinis maupun identitas donor. Provider WhatsApp/SMS,
biaya, dan kredensial belum ditentukan, dan integrasi tiruan dilarang.

## Keputusan

1. **Kontrak provider** `App\Contracts\Messaging\MessagingProvider` (label, kanal, field
   kredensial, penanda simulasi, `send()` yang mengembalikan `SendResult` dengan penanda
   *retryable*). Driver didaftarkan di `config/messaging.php`. Satu-satunya driver saat ini
   adalah `mock`. Driver ini tidak menghubungi jaringan, ditandai "Simulasi" di seluruh UI,
   dan tidak dapat diaktifkan di production.
2. **Konfigurasi per kanal** (`messaging_channels`). Kredensial disimpan sebagai
   `encrypted:array`, tidak pernah dikirim ke browser, dan tidak dicatat di audit. Field rahasia
   yang dikosongkan berarti nilai lama tetap dipakai. Uji kirim dibatasi lajunya dan nomornya
   disamarkan.
3. **Template dengan empat mata**: draf → diajukan → disetujui/ditolak oleh pengguna lain.
   Template disetujui bersifat immutable, dan revisi menjadi versi baru yang mengarsipkan
   versi lama saat disetujui. Placeholder dibatasi daftar putih (tanpa diagnosis, golongan
   darah, hasil lab, atau identitas donor). Istilah terlarang yang dapat dikonfigurasi juga
   ditolak, begitu pula SMS yang melebihi 3 segmen.
4. **Kontak terverifikasi per permintaan** (`recipient_contacts`): nomor terenkripsi dan
   tersamar, dasar komunikasi, cara verifikasi, serta petugas verifikator. Kontak dapat
   dinonaktifkan (cabut persetujuan), dan pesan yang masih antre ke kontak itu tidak dikirim.
5. **Hanya dari konfirmasi RS**: kantong harus berstatus RS *diterima* atau *digunakan*.
   Status pesan diturunkan oleh sistem ("digunakan" hanya bila semua kantong terpilih
   dikonfirmasi digunakan) dan tidak dipilih petugas.
6. **Pratinjau dan konfirmasi peninjauan** wajib sebelum antre. Isi yang dirender disimpan
   sebagai salinan pada pesan. Pesan ganda untuk kontak dan status yang sama ditolak.
7. **Antrean dan retry terkendali** (`SendRecipientMessage`): hanya kegagalan sementara yang
   diulang (maks. 3, jeda 60/300 detik). Kirim ulang manual hanya untuk pesan gagal, maksimal
   2 kali. Setiap percobaan dicatat di `recipient_message_attempts` (append-only) beserta
   driver, ID provider, galat, dan petugas.

## Konsekuensi

- Fitur siap dipakai begitu driver produksi ditambahkan; driver baru cukup mengimplementasikan
  kontrak dan didaftarkan di config, disertai tes kontrak memakai HTTP fake.
- Status "terkirim" berarti diterima gateway. Laporan pengiriman (delivery receipt/webhook)
  bergantung pada provider dan ditambahkan bersama driver produksi.
- Daftar dasar komunikasi dan istilah terlarang perlu ditinjau bersama kebijakan privasi UDD.
