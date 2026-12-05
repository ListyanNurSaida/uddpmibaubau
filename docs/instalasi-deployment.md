# Instalasi & Deployment SIMUDD PMI

## Kebutuhan

- PHP 8.2+ (disarankan 8.4) dengan ekstensi: `bcmath`, `ctype`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `intl` (disarankan).
- Composer 2, Node.js 22 + npm, MySQL 8.0+ (atau MariaDB 10.6+).

## Instalasi development

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
# isi DB_* di .env (atau pakai sqlite lokal: DB_CONNECTION=sqlite)
php artisan migrate --seed   # permission, role bawaan, dan Super Administrator pertama
php artisan storage:link
composer run dev        # server, queue, log, dan vite sekaligus
```

Untuk meninjau tampilan landing page dengan data contoh di lokal: `LANDING_DEMO_DATA=true` (hanya aktif saat `APP_ENV=local`).

## Environment

| Variabel | Development | Staging | Production |
| --- | --- | --- | --- |
| `APP_ENV` | `local` | `staging` | `production` |
| `APP_DEBUG` | `true` | `false` | `false` |
| `DB_CONNECTION` | `sqlite`/`mysql` | `mysql` | `mysql` |
| `SESSION_SECURE_COOKIE` | `false` | `true` | `true` |
| `LOG_LEVEL` | `debug` | `info` | `warning` |
| `QUEUE_CONNECTION` | `database` | `database`/`redis` | `redis` bila tersedia |
| `LANDING_DEMO_DATA` | opsional | `false` | `false` |

Jangan menyimpan secret di repository. `.env` sudah ada di `.gitignore`.

## Deployment (production/staging)

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan access:sync-permissions   # wajib setiap ada perubahan config/permissions.php
php artisan optimize          # config, route, view, event cache
php artisan queue:restart
php artisan up
```

- Document root web server diarahkan ke `public/`.
- Wajib HTTPS (aplikasi memaksa skema https saat `APP_ENV=production`).
- `php artisan storage:link` sekali setelah deploy pertama.

## Scheduler

Tambahkan cron (Linux):

```
* * * * * cd /path/ke/aplikasi && php artisan schedule:run >> /dev/null 2>&1
```

Windows Server: Task Scheduler menjalankan `php artisan schedule:run` setiap menit.

## Queue worker

Gunakan Supervisor (Linux):

```ini
[program:simudd-worker]
command=php /path/ke/aplikasi/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
numprocs=2
user=www-data
stopwaitsecs=3600
```

## Identitas & aset landing page

Isi variabel `UDD_*` di `.env` (alamat, telepon darurat, WhatsApp, email, media sosial).
Logo resmi dan foto hero diletakkan di `public/images/` lalu diisi:

```
UDD_LOGO_PATH=images/logo-pmi.svg
UDD_HERO_IMAGE_PATH=images/hero-donor.webp   # disarankan WebP, lebar 1920px, < 250 KB
```

Field kosong tidak ditampilkan di website (tidak ada data palsu).

## Akun Super Administrator pertama

`php artisan db:seed` membuat role bawaan dan satu Super Administrator bila belum ada.
Email dari `SUPERADMIN_EMAIL`; kata sandi dari `SUPERADMIN_PASSWORD`, atau dibuat acak dan
ditampilkan **sekali** di konsol. Segera ganti kata sandi setelah login pertama, lalu buat
data pegawai untuk akun tersebut agar tampil di menu Data Pegawai.

Fitur **Paksa Keluar** dan penonaktifan akun mengakhiri sesi dengan menghapus baris di tabel
`sessions`, sehingga `SESSION_DRIVER=database` wajib dipakai.

## Absensi (GPS & kamera)

- Browser hanya mengizinkan GPS dan kamera pada **HTTPS** (atau `localhost`). Pastikan
  produksi memakai sertifikat SSL yang valid.
- Foto absensi dan lampiran izin disimpan di `storage/app/private` (tidak dapat diakses
  langsung lewat URL). Sertakan folder ini dalam backup media (Task 19).
- Setelah update, jalankan `php artisan access:sync-permissions` agar permission absensi
  baru otomatis diberikan ke role bawaan.

## Master data & pengaturan umum (Task 4)

Setelah update ke Task 4 jalankan:

```bash
php artisan migrate
php artisan db:seed --class=MasterDataSeeder   # golongan darah ABO & rhesus saja
php artisan access:sync-permissions
php artisan storage:link                        # logo/favicon/kop surat di storage/app/public/identity
```

- Profil UDD, logo, zona waktu, format tanggal, dan show entries diatur dari menu
  **Pengaturan → Pengaturan Umum**; nilai di sana menimpa variabel `UDD_*` pada `.env`.
- Pengaturan di-cache (`settings.all`). Bila mengubah tabel `settings` langsung di database,
  jalankan `php artisan cache:clear`.
- Tanda tangan dan stempel pejabat disimpan privat di `storage/app/private/signatories`
  dan hanya dapat dibuka pengguna dengan permission `signatories.view`. Sertakan dalam backup.
- Master klinis (masa simpan komponen, suhu lokasi penyimpanan) **sengaja kosong**; isi
  sesuai SOP resmi UDD sebelum modul stok (Task 6) dipakai.

## Pendonor & pengambilan darah (Task 5)

Setelah update ke Task 5 jalankan:

```bash
php artisan migrate
php artisan db:seed --class=MasterDataSeeder   # menambah jenis reaksi donor (PRD 7.3)
php artisan access:sync-permissions            # menambah role "Petugas Pelayanan Donor"
npm run build
```

Sebelum dipakai melayani pendonor:

1. **Pengaturan → Pengaturan Skrining**: isi pertanyaan anamnesis dan item pemeriksaan fisik
   sesuai SOP resmi, termasuk ambang "perlu perhatian" dan rujukan SOP-nya. Sistem tidak
   menyediakan pertanyaan atau ambang bawaan.
2. **Pengaturan → Master Data → Jenis Kantong**: isi jenis kantong yang dipakai.
3. **Master Data → Alasan Penangguhan** (opsional): kategori alasan sesuai SOP.
4. Konfirmasi format nomor dengan SOP pelabelan, lalu atur di `.env` bila perlu:
   ```
   DONOR_NUMBER_FORMAT=PD{YY}{SEQ:6}
   DONATION_NUMBER_FORMAT=DN{YY}{MM}{DD}{SEQ:4}
   BAG_NUMBER_FORMAT=KB{YY}{SEQ:7}
   DONOR_SCREENING_VALID_DAYS=0   # pengambilan harus di hari yang sama dengan skrining
   ```
   Token: `{YYYY} {YY} {MM} {DD} {SEQ:n}`. Jangan mengubah format di tengah tahun berjalan
   tanpa perencanaan; nomor yang sudah terpakai tidak pernah dipakai ulang.

Scanner barcode USB/Bluetooth (mode keyboard) langsung dapat dipakai pada kolom pindai.
Pemindaian kamera memakai fitur browser `BarcodeDetector` (Chrome/Edge Android) dan hanya
berjalan di HTTPS. Label kantong dicetak dari halaman donasi (ukuran 70 × 35 mm).

## Laboratorium & stok darah (Task 6)

Setelah update ke Task 6 jalankan:

```bash
php artisan migrate
php artisan access:sync-permissions   # role "Petugas Laboratorium" & "Petugas Pengolahan & Penyimpanan Darah"
npm run build
```

**Scheduler wajib aktif** agar produk yang lewat tanggal kedaluwarsa ditandai otomatis
(`php artisan stock:expire` tiap 15 menit). Tambahkan cron di server:

```
* * * * * cd /path/ke/udd-pmi-baubau && php artisan schedule:run >> /dev/null 2>&1
```

Sebelum stok dipakai:

1. **Pengaturan → Parameter Laboratorium**: isi uji saring sesuai SOP beserta hasil yang
   memenuhi syarat rilis. Tanpa parameter wajib rilis, hasil lab tidak dapat divalidasi dan
   tidak ada produk yang dapat dirilis.
2. **Master Data → Komponen Darah**: isi komponen (mis. WB, PRC, TC, FFP) beserta masa simpan,
   suhu, dan tanda "Tampil di stok publik".
3. **Master Data → Lokasi Penyimpanan**: isi rentang suhu tiap lemari/freezer.
4. **Pengaturan → Pengaturan Stok**: kebijakan FEFO/FIFO, penanda mendekati kedaluwarsa,
   ambang stok minimum, dan tampil/tidaknya stok di landing page.
5. Validasi hasil lab harus dilakukan pengguna yang berbeda dari penginput; penyesuaian stok
   disetujui pengguna yang berbeda dari pengaju. Pastikan minimal dua petugas berwenang.

Bukti pemusnahan dan penyesuaian disimpan privat di `storage/app/private/stock-evidence`;
sertakan dalam backup.

## Permintaan & distribusi darah (Task 7)

Setelah update ke Task 7 jalankan:

```bash
php artisan migrate
php artisan access:sync-permissions   # permission permintaan/distribusi + role "Portal Rumah Sakit"
npm run build
```

Sebelum dipakai:

1. **Master Data → Komponen Darah**: isi "Wajib uji silang" per komponen sesuai SOP. Bila
   tidak diisi, sistem menganggap uji kompatibilitas **wajib** dicatat sebelum alokasi.
2. **Rumah Sakit & Faskes → ikon kunci**: buat akun portal untuk petugas bank darah RS.
   Kata sandi sementara hanya tampil sekali; sampaikan melalui saluran resmi. Akun portal
   hanya melihat data rumah sakitnya sendiri dan tidak dapat membuka menu internal UDD,
   sekalipun diberi permission internal.
3. Formulir publik tersedia di `/permintaan-darah` (tautan di kartu stok landing page),
   dibatasi 5 kiriman per 10 menit per IP. Permintaan publik selalu berstatus
   "Menunggu verifikasi" dan tidak menyentuh stok.
4. Isi `UDD_EMERGENCY_PHONE` di `.env` agar nomor darurat tampil di formulir publik.

Alur: verifikasi → persetujuan → alokasi kantong (stok berstatus *dialokasikan*, tidak tampil
di stok publik) → serah terima (stok berkurang, dokumen berita acara dicetak) → konfirmasi
RS (diterima/digunakan/dikembalikan/dimusnahkan). Lampiran permintaan dan bukti disimpan
privat di `storage/app/private/blood-requests`, `usage-evidence`, dan `dispatch-evidence`;
sertakan dalam backup.

## Komunikasi penerima WhatsApp/SMS (Task 8)

Setelah update ke Task 8 jalankan:

```bash
php artisan migrate
php artisan access:sync-permissions   # komunikasi penerima, template pesan, gateway
npm run build
```

**Queue worker wajib berjalan** (lihat bagian Queue worker). Pesan masuk antrean dan dikirim
oleh worker dengan retry terkendali (maks. 3 percobaan, jeda 1 dan 5 menit). Tanpa worker,
pesan tetap berstatus "Antre".

Status provider: **belum ada provider produksi**. Saat ini hanya ada provider *uji (mock)*,
yang tidak mengirim pesan sungguhan dan tidak dapat diaktifkan di production
(`MESSAGING_ALLOW_MOCK_IN_PRODUCTION=false`). Driver WhatsApp Business Platform atau SMS
gateway ditambahkan setelah provider, biaya, dan kredensial resmi disetujui.

Sebelum dipakai:

1. **Pengaturan → Gateway WhatsApp/SMS**: pilih provider per kanal, isi kredensial, lalu
   lakukan uji kirim. Kredensial tersimpan terenkripsi dengan `APP_KEY`, jadi jangan mengganti
   `APP_KEY` di server yang sudah berjalan.
2. **Komunikasi Penerima → Template Pesan**: buat template, ajukan, lalu minta pengguna lain
   menyetujuinya. Placeholder dibatasi, dan istilah klinis/identitas donor ditolak.
3. Sesuaikan daftar "dasar komunikasi" dan "cara verifikasi" di `config/messaging.php`
   dengan kebijakan privasi UDD.

Pemberitahuan dikirim dari halaman permintaan (tombol "Kirim pemberitahuan"). Tombol ini
hanya muncul setelah rumah sakit mengonfirmasi kantong diterima/digunakan.

## Website publik (Task 9)

Setelah update ke Task 9 jalankan:

```bash
php artisan migrate
php artisan access:sync-permissions   # permission "Konten Website Publik"
npm run build
```

Halaman publik: `/profil`, `/layanan`, `/syarat-donor`, `/jadwal-donor`, `/stok-darah`,
`/berita`, `/kontak`, `/permintaan-darah`, dan `/permintaan-darah/status`. Semuanya tercantum
di `sitemap.xml`, kecuali halaman status dan halaman "terkirim" yang berlabel `noindex`.

Isi konten di **Pengaturan → Konten Website**: profil, visi, misi, layanan, persyaratan
donor, dan persiapan donor. Persyaratan donor sengaja kosong secara bawaan. Isilah sesuai
SOP UDD; selama kosong, halaman hanya mengarahkan pengunjung untuk menghubungi petugas.
Identitas, alamat, telepon, WhatsApp, dan jam pelayanan diatur di **Pengaturan Umum**.

Setelah domain produksi ditetapkan, tambahkan baris `Sitemap: https://domain/sitemap.xml`
di `public/robots.txt`.

## Notifikasi real-time, suara, dan Web Push (Task 10)

Setelah update ke Task 10 jalankan:

```bash
php artisan migrate
php artisan access:sync-permissions   # permission "Penerima Notifikasi"
php artisan push:vapid-keys           # salin 3 baris VAPID_* ke .env
php artisan config:cache
npm run build
```

- **Notifikasi in-app** (lonceng di header) diperbarui setiap 20 detik melalui polling ringan,
  tanpa server WebSocket. Suara berbunyi bila dashboard terbuka, pengguna pernah
  berinteraksi dengan halaman, dan suara tidak dimatikan (ikon speaker di lonceng).
- **Web Push** wajib memakai **HTTPS** (kecuali `localhost`) dan **queue worker** yang berjalan.
  Setiap petugas mengaktifkan push per perangkat di menu **Notifikasi** (izin diminta saat
  tombol ditekan). Di iPhone/iPad, push hanya berfungsi setelah situs ditambahkan ke Layar
  Utama. Mode hemat daya dan pengaturan sistem operasi dapat menunda atau memblokir push,
  jadi jangan menjadikannya satu-satunya kanal.
- **Jangan mengganti kunci VAPID** setelah dipakai. Bila kunci diganti, semua perangkat harus
  mengaktifkan ulang notifikasinya.
- **Pengaturan → Penerima Notifikasi** mengatur penerima berdasarkan role, unit, dan shift
  (opsional: hanya pegawai yang sedang dalam jam shift-nya). Tanpa aturan, semua pengguna
  dengan permission verifikasi permintaan menerima notifikasi in-app dan push. Kanal cadangan
  (email/WhatsApp/SMS) hanya untuk urgensi Segera/Darurat. Email butuh `MAIL_MAILER` selain
  `log`; WhatsApp/SMS butuh gateway aktif dan nomor HP pegawai.
- Isi notifikasi hanya nomor permintaan, urgensi, dan sumber, tanpa data pasien.

## Persuratan (Task 11)

Setelah update ke Task 11 jalankan:

```bash
php artisan migrate                   # tabel persuratan + pindah kunci alamat situs
php artisan access:sync-permissions   # permission persuratan + role "Petugas Persuratan"
php artisan config:cache
npm run build
```

- Buka **Pengaturan → Persuratan**, tekan **Muat jenis bawaan**, lalu isi kode klasifikasi
  tiap jenis di **Master Data → Kategori Surat** sesuai tata naskah UDD. Isi juga
  **Kode UDD** di Pengaturan Umum karena dipakai penanda `{UDD}`.
- Pola nomor bawaan surat keluar `{SEQ:3}/{KODE}/{UDD}/{BULAN_ROMAWI}/{TAHUN}` dan agenda
  `IN/{TAHUN}/{SEQ:5}`. Perubahan pola hanya berlaku untuk nomor berikutnya.
- Nomor surat keluar baru diberikan saat **disetujui** oleh pejabat (bukan pembuat draf).
  Isi surat dibekukan (versi + sidik SHA-256). Koreksi dilakukan lewat **Buat ralat**.
  Nomor yang dibatalkan tetap tercatat dan tidak pernah dipakai ulang.
- Penandatangan surat diatur di **Pengaturan → Penandatangan** dengan jenis dokumen
  "Surat". Tanda tangan dibubuhkan basah atau secara elektronik tersertifikasi bila
  tersedia; aplikasi tidak menempelkan gambar tanda tangan otomatis.
- Pengingat disposisi dikirim **setiap hari pukul 07.30** (`letters:remind-dispositions`),
  jadi **scheduler wajib berjalan**.
- Berkas surat (pindaian, lampiran, bukti kirim) disimpan privat di
  `storage/app/private/letters` dan hanya dapat diunduh oleh pengguna yang berhak.
  Sertakan folder ini dalam backup.
- Surat berklasifikasi Terbatas/Rahasia, atau berjenis terbatas (mis. kepegawaian), hanya
  terlihat oleh pembuat, penerima disposisi, dan pemegang permission **Surat rahasia**.
- Uji nomor ganda di MySQL/MariaDB (opsional, database uji):
  `php tests/Concurrency/issue-letter-numbers.php`.
- Alamat situs UDD (Pengaturan Umum) kini disimpan di kunci `udd.website_url`; migrasi
  memindahkan nilai lama secara otomatis. `.env` tetap memakai `UDD_WEBSITE`.

## Logistik & inventaris (Task 12)

Setelah update ke Task 12 jalankan:

```bash
php artisan migrate
php artisan access:sync-permissions   # permission logistik + role "Petugas Logistik & Gudang"
php artisan config:cache
npm run build
```

- Buka **Pengaturan → Logistik**, tekan **Muat isian bawaan** untuk kategori (alkes, BMHP, reagen,
  kantong darah, APD, ATK, dst.) dan satuan. Lalu isi **Master Barang & Gudang**: gudang, vendor,
  dan barang beserta stok minimum. Aktifkan **lacak batch/kedaluwarsa** untuk reagen, BMHP, dan
  kantong darah sebelum transaksi pertama; setelah barang dipakai, pengaturan ini terkunci.
- **Stok awal**: catat sebagai *Penerimaan Barang* tanpa PO (vendor = pemasok terakhir atau vendor
  "Saldo awal"), atau lakukan *Stock Opname* pertama dan catat barang sebagai "ditemukan". Jangan
  mengisi saldo langsung di database.
- **Pemisahan tugas**: pemeriksa penerimaan (`goods-receipts.approve`) berbeda dari petugas yang
  mencatat (dapat dimatikan di Pengaturan Logistik bila SDM terbatas). Persetujuan pengadaan,
  permintaan barang, berita acara barang rusak/hilang, dan opname selalu oleh orang lain.
  Berikan `goods-receipts.approve` kepada pemeriksa yang ditunjuk.
- Semua pegawai dapat mengajukan **Permintaan Barang**. Pengeluaran darurat dicatat petugas gudang
  dan wajib disahkan dalam batas jam yang diatur (bawaan 24 jam).
- Transaksi yang sudah diposting tidak dapat dihapus; gunakan **Reversal** (permission
  `logistic-transactions.void`). Reversal ditolak bila stok sudah terpakai.
- Selama **stock opname** berjalan, gudang tersebut menolak transaksi lain sampai opname disahkan
  atau dibatalkan. Jadwalkan opname di luar jam sibuk.
- Ringkasan peringatan (stok minimum, kedaluwarsa, aset, persetujuan) dikirim **setiap hari pukul
  07.15** (`logistics:alerts`) — **scheduler wajib berjalan**. Penerima diatur di
  **Pengaturan → Penerima Notifikasi** (event "Ringkasan harian logistik").
- Pola nomor dokumen dapat diubah lewat `.env`: `LOGISTIC_PR_NUMBER_FORMAT`, `LOGISTIC_PO_NUMBER_FORMAT`,
  `LOGISTIC_GR_NUMBER_FORMAT`, `LOGISTIC_ISSUE_NUMBER_FORMAT`, `LOGISTIC_TRANSFER_NUMBER_FORMAT`,
  `LOGISTIC_VENDOR_RETURN_NUMBER_FORMAT`, `LOGISTIC_UNIT_RETURN_NUMBER_FORMAT`,
  `LOGISTIC_WRITEOFF_NUMBER_FORMAT`, `LOGISTIC_OPNAME_NUMBER_FORMAT`, `ASSET_NUMBER_FORMAT`
  (wajib memuat `{SEQ:n}`).
- Bukti (surat jalan, faktur, foto, berita acara) disimpan privat di `storage/app/private/logistics`.
  Sertakan dalam backup.
- Uji stok paralel di MySQL/MariaDB (opsional, database uji kosong): lihat petunjuk di
  `tests/Concurrency/issue-logistic-stock.php`.
