# TASK --- SIMUDD PMI

## Backlog implementasi berdasarkan PRD

**Teknologi:** Laravel 13, MySQL, Laravel Inertia React Starter Kit,
React + TypeScript, Blade untuk landing page.\
**Metode:** Modular monolith, pengembangan bertahap, setiap tahap
memiliki migration, authorization, validasi, audit, dan automated tests.

------------------------------------------------------------------------

## 0. Aturan pelaksanaan proyek

-   [ ] Jadikan `prd.md` sebagai sumber kebutuhan utama.
-   [ ] Jadikan `design.md` sebagai sumber kebutuhan referensi desain aplikasi.
-   [ ] Jadikan `rule.md` sebagai aturan tambahan, serta dapat diubah jika ada tambahan aturan selama proses pembuatan proyek.
-   [x] Buat keputusan arsitektur dan catat keputusan teknis (ADR).
    → `docs/adr/0001-arsitektur-dasar.md`
-   [ ] Pastikan versi PHP, Node, Composer, dan seluruh package
    kompatibel dengan Laravel 13.
-   [ ] Jangan mengimplementasikan aturan klinis tanpa SOP resmi yang
    disetujui UDD.
-   [ ] Jangan membuat integrasi eksternal palsu. Gunakan
    interface/adapter dan status `not_configured` sampai kredensial
    resmi tersedia.
-   [ ] Setiap modul wajib memiliki policy/permission server-side,
    validasi, audit, dan pengujian.
-   [ ] Gunakan transaksi database untuk perubahan stok, distribusi,
    nomor surat, dan proses kritis.
-   [ ] Jangan menghapus transaksi yang sudah diposting; gunakan
    reversal/cancellation dengan alasan.
-   [ ] Semua halaman tabel menggunakan komponen tabel bersama dan
    pagination server-side.
-   [ ] Semua ekspor memeriksa izin dan menerapkan filter yang sama
    dengan tampilan.

## 1. Fondasi proyek dan arsitektur

### 1.1 Bootstrap

-   [ ] Buat proyek Laravel 13.
    → Terpasang Laravel 12.74 dari starter kit. Upgrade ke 13 menunggu
    persetujuan perubahan dependensi (lihat ADR-0001).
-   [x] Pasang dan konfigurasi Laravel Inertia React Starter Kit.
-   [x] Konfigurasi React + TypeScript, linting, formatting, dan
    struktur komponen.
-   [x] Konfigurasi MySQL, queue, cache, filesystem, mail, broadcasting,
    dan logging.
-   [x] Siapkan environment development, staging, dan production.
-   [ ] Buat pipeline CI untuk lint, static analysis, test, dan build.
    → Lint, test, dan build sudah ada di `.github/workflows`. Static analysis
    (Larastan) menunggu persetujuan penambahan dependensi.
-   [x] Siapkan `.env` tanpa secret.
-   [x] Buat dokumentasi instalasi, deployment, scheduler, queue worker,
    dan storage link. → `docs/instalasi-deployment.md`

### 1.2 Struktur domain

Batas domain, namespace, dan prefix ditetapkan di `docs/standar-teknis.md`.

-   [x] Identity & Access
-   [x] Pegawai & Absensi
-   [x] Donor
-   [x] Skrining & Pengambilan
-   [x] Laboratorium
-   [x] Komponen & Stok Darah
-   [x] Rumah Sakit & Permintaan
-   [x] Distribusi & Konfirmasi Pemakaian
-   [x] Persuratan
-   [x] Logistik
-   [x] Keuangan (`Finance`)
-   [x] Target & Pencapaian
-   [x] Kegiatan & Publikasi
-   [x] Landing Page
-   [x] Notifikasi & Integrasi
-   [x] Laporan & Ekspor
-   [x] Pengaturan
-   [x] Backup & Pemulihan
-   [x] Audit

### 1.3 Standar teknis bersama

-   [x] Tetapkan pola folder Controller, Request, Policy,
    Action/Service, Job, Event, Listener, Notification, Resource.
-   [x] Buat komponen UI bersama: PageHeader, DataTable, FilterBar,
    DateRangeFilter, ConfirmDialog, StatusBadge, FileUploader,
    EmptyState.
-   [x] Buat komponen ekspor bersama.
    → Sisi frontend (`ExportButton`); service XLSX/PDF di Task 15.
-   [x] Buat format tanggal, waktu, angka, mata uang, dan zona waktu.
-   [x] Terapkan server-side pagination, sorting, filtering, dan
    pencarian.
-   [x] Terapkan error handling dan pesan validasi Bahasa Indonesia.
-   [x] Buat audit logger terpusat.
-   [x] Buat standar penamaan route, permission, event, job, dan tabel
    database.

### 1.4 Landing page sesuai `design.md` (fondasi Blade)

-   [x] Pisahkan aset publik (`landing.css`, `landing.ts`) dari bundle
    dashboard; Tailwind hanya memindai view publik.
-   [x] Layout Blade publik dengan metadata SEO, Open Graph, canonical,
    JSON-LD `MedicalOrganization`, skip link, dan font Plus Jakarta Sans.
-   [x] Sistem warna, tipografi, radius, dan shadow sesuai `design.md`.
-   [x] Header sticky: transparan + blur di atas hero, putih solid saat
    digulir, drawer mobile dengan dukungan keyboard (Esc).
-   [x] Hero "Heroic & Community" dengan overlay gradien, CTA "JADWAL
    DONOR" dan "Cek Stok Darah"; foto hero dapat diatur via
    `UDD_HERO_IMAGE_PATH`.
-   [x] Kartu akses cepat menumpuk (overlap) di bawah hero: peta (toggle
    Peta/Satelit, tombol Google Maps, dimuat setelah halaman siap),
    jadwal donor terdekat, dan stok darah per golongan dengan status
    Aman/Menipis/Kritis serta detail komponen saat hover/klik.
-   [x] Section alur donor 4 langkah, berita/kegiatan 3 kolom, banner CTA
    undangan mobil unit, dan footer gelap berisi kontak & tautan cepat.
-   [x] Empty state ketika stok/jadwal/berita belum tersedia — tidak ada
    angka stok tanpa validasi; data contoh hanya di lokal dan berlabel.
-   [x] Kontrak data publik (`PublicBloodStockProvider`,
    `DonorScheduleProvider`, `PublicNewsProvider`) untuk dihubungkan ke
    Task 6 dan Task 13.
-   [x] `sitemap.xml`, `robots.txt` (blok area internal), halaman error
    Bahasa Indonesia.
-   [x] Feature test landing page, sitemap, audit, tabel, dan format.
-   [ ] Ganti logo sementara dengan logo resmi PMI (`UDD_LOGO_PATH`) dan
    isi foto hero autentik kegiatan di Baubau.
-   [ ] Isi alamat, telepon darurat 24 jam, WhatsApp, email, dan media
    sosial resmi di `.env` (`UDD_*`).
-   [ ] Tambahkan baris `Sitemap:` di `robots.txt` setelah domain produksi
    ditetapkan.
-   [ ] Halaman terpisah Jadwal, Lokasi, Berita, Tentang Kami (Task 9);
    saat ini menu mengarah ke section beranda.

## 2. Login, pegawai, role, dan permission

### 2.1 Autentikasi

-   [x] Implementasi login pegawai.
    → Registrasi publik ditutup; akun dibuat admin dari profil pegawai.
-   [x] Implementasi logout dan manajemen sesi.
-   [x] Implementasi reset kata sandi.
    → Perlu konfigurasi MAIL_* agar email terkirim.
-   [x] Rate limit percobaan login.
-   [x] Catat login berhasil/gagal, IP, waktu, dan user-agent sesuai
    kebijakan.
-   [ ] Implementasi opsi 2FA jika disetujui.
    → Menunggu persetujuan kebijakan dan dependensi.
-   [x] Implementasi admin force logout dan penonaktifan akun.
    → Force logout memerlukan SESSION_DRIVER=database.

### 2.2 Data pegawai

-   [x] Migration tabel pegawai dan relasi akun.
-   [x] CRUD data pegawai dengan validasi identitas unik.
-   [x] Master unit kerja, jabatan, status pegawai, dan atasan.
-   [x] Riwayat mutasi unit/jabatan.
-   [ ] Impor pegawai dari template Excel dengan preview dan validasi.
    → Menunggu persetujuan library XLSX (lihat ADR-0002).
-   [ ] Ekspor data pegawai Excel/PDF.
    → Menunggu persetujuan library XLSX/PDF (Task 15).
-   [x] Detail profil pegawai dan riwayat aktivitas yang diizinkan.

### 2.3 RBAC

-   [x] Buat tabel roles, permissions, role_permissions,
    user_roles/user_permissions sesuai desain.
    → Tabel: roles, permissions, permission_role, role_user, permission_user.
-   [x] Buat permission granular
    `view/create/update/delete/approve/reject/print/export/manage`.
    → Katalog di `config/permissions.php`; sinkron: `php artisan access:sync-permissions`.
-   [x] Buat middleware dan Laravel Policies/Gates.
-   [x] Buat UI pengelolaan role dan permission.
-   [x] Buat template role bawaan yang dapat diubah.
-   [ ] Implementasi cakupan unit/lokasi/rumah sakit jika diperlukan.
    → Ditunda sampai modul yang membutuhkan (portal rumah sakit, Task 7).
-   [x] Buat fitur salin hak akses dari pegawai/template ke satu atau
    banyak pegawai.
-   [x] Sediakan mode replace dan merge.
-   [x] Tampilkan preview perubahan sebelum konfirmasi.
-   [x] Simpan audit sebelum/sesudah.
-   [x] Test akses: user tanpa izin tidak dapat mengakses
    route/API/export secara langsung.

## 3. Absensi

-   [x] Migration lokasi kerja, shift/jadwal, attendance,
    attendance_evidence, leave_requests, attendance_corrections.
    → Shift ditetapkan per pegawai; jadwal/roster per tanggal belum (lihat ADR-0003).
-   [x] Pengaturan mode: lokasi saja, foto saja, lokasi + foto.
-   [x] Pengaturan titik koordinat dan radius lokasi kerja.
-   [x] Pengaturan toleransi keterlambatan, jam kerja, shift, hari
    libur.
-   [x] UI absen masuk dan pulang yang responsif.
-   [x] Ambil waktu dari server, bukan jam perangkat.
-   [x] Minta izin GPS dan simpan akurasi koordinat bila mode lokasi
    aktif.
    → Wajib HTTPS di produksi (browser memblokir GPS/kamera di HTTP).
-   [x] Validasi jarak radius di server.
-   [x] Ambil foto langsung dari kamera bila mode foto aktif.
    → UI hanya memakai kamera langsung; server tidak dapat menjamin 100% foto berasal dari kamera.
-   [x] Simpan foto di private storage dan batasi aksesnya.
-   [x] Buat riwayat absensi pegawai.
-   [x] Buat pengajuan izin/sakit/cuti/dinas luar.
-   [x] Buat koreksi absensi dengan approval.
-   [x] Buat dashboard SDM dan rekap bulanan.
-   [ ] Ekspor absensi Excel/PDF.
    → Tersedia ekspor CSV (dibuka di Excel) dan cetak browser. Format .xlsx/.pdf
    asli menunggu persetujuan library (Task 15).
-   [x] Uji ketiga mode absensi dan skenario GPS tidak tersedia/izin
    ditolak.

## 4. Master data dan pengaturan umum

-   [x] CRUD profil UDD: nama, kode, alamat, kontak, zona waktu,
    wilayah.
-   [x] Upload logo, favicon, kop surat, dan aset identitas.
-   [x] Pengaturan pejabat/penandatangan.
-   [x] Master golongan darah, rhesus, komponen, jenis kantong, lokasi
    penyimpanan.
-   [x] Master rumah sakit dan fasilitas kesehatan.
-   [x] Master kategori surat, logistik, kegiatan, dan notifikasi.
-   [x] Pengaturan format tanggal, bahasa, zona waktu, dan identitas
    laporan.
-   [x] Pengaturan show entries global: 10, 25, 50, 100, Semua dengan
    batas aman.
-   [x] Preferensi show entries per pengguna.
-   [x] Pastikan semua DataTable menggunakan konfigurasi global dan
    dapat di-override per pengguna.
-   [x] Uji tabel baru otomatis mengikuti komponen dan pengaturan
    bersama.

> Catatan Task 4: nilai klinis (masa simpan komponen, rentang suhu) tidak
> diisi bawaan; wajib diisi admin sesuai SOP resmi. Detail di
> `docs/adr/0004-master-data-dan-pengaturan.md`.

## 5. Modul pendonor dan donor darah

-   [x] Migration donors dan identitas unik pendonor.
-   [x] Field kategori donor: sukarela atau pengganti.
-   [x] CRUD dan pencarian pendonor.
-   [x] Deduplikasi dan penggabungan data dengan audit.
-   [x] Profil pendonor dan tab riwayat.
-   [x] Form skrining/anamnesis yang dapat dikonfigurasi berdasarkan
    SOP.
-   [x] Status kelayakan: layak, penangguhan sementara, tidak layak.
-   [x] Wajib alasan untuk penangguhan/ketidaklayakan.
-   [x] Form pengambilan darah.
-   [x] Generate donation ID dan nomor kantong unik.
-   [x] Integrasi barcode/QR.
-   [x] Catat volume, petugas, waktu, lokasi, dan jenis kantong.
-   [x] Form observasi dan reaksi donor.
-   [x] Kategori dan tingkat keparahan reaksi serta tindakan.
-   [x] Riwayat donor dan laporan donor sukarela/pengganti.
-   [x] Unit test deduplikasi dan unique bag ID.

> Catatan Task 5: pertanyaan skrining dan ambang "perlu perhatian" tidak
> diisi bawaan — diisi admin sesuai SOP di Pengaturan → Pengaturan Skrining.
> Keputusan kelayakan selalu ditetapkan petugas. Barcode memakai Code 128
> (tanpa dependensi); QR menunggu persetujuan library. Format nomor kantong
> wajib dikonfirmasi dengan SOP pelabelan. Detail di
> `docs/adr/0005-pendonor-dan-pengambilan-darah.md`.

## 6. Laboratorium, komponen, dan stok darah

-   [x] Migration lab_tests, lab_test_details, blood_units,
    blood_components, blood_movements.
-   [x] Input hasil lab dan validasi oleh petugas berwenang.
-   [x] Status karantina, rilis, tidak layak, kedaluwarsa.
-   [x] Aturan larangan distribusi sebelum semua persyaratan terpenuhi.
-   [x] Catat pengolahan komponen dan relasi ke unit asal.
-   [x] Catat lokasi, suhu, tanggal produksi, dan kedaluwarsa.
-   [x] Implementasi kartu stok dan ledger pergerakan.
-   [x] Implementasi transaksi penerimaan, transfer, penyesuaian,
    karantina, rilis, distribusi, retur, dan pemusnahan.
-   [x] Penyesuaian stok wajib alasan, bukti, dan approval.
-   [x] Implementasi FEFO/FIFO sesuai SOP.
-   [x] Peringatan stok minimum dan kedaluwarsa.
-   [x] Dashboard stok internal.
-   [x] View stok publik hanya dari data tervalidasi dan tersedia.
-   [x] Uji concurrency agar dua transaksi tidak mengeluarkan unit yang
    sama.

> Catatan Task 6: parameter uji laboratorium, masa simpan, suhu, dan ambang
> stok tidak diisi bawaan — wajib diisi sesuai SOP. Rilis diblokir sampai
> ada parameter wajib rilis. Distribusi di modul ini adalah distribusi
> langsung per kantong; alur permintaan RS & konfirmasi pemakaian di Task 7.
> Detail di `docs/adr/0006-laboratorium-dan-stok-darah.md`.

## 7. Rumah sakit, permintaan, dan distribusi

-   [x] CRUD rumah sakit/fasilitas kesehatan (sudah sejak Task 4; ditambah
    pengelolaan akun portal per rumah sakit).
-   [x] Akun portal rumah sakit dan pembatasan data per rumah sakit.
-   [x] Form permintaan darah rumah sakit.
-   [x] Form permintaan publik masuk status menunggu verifikasi.
-   [x] Simpan referensi pasien rumah sakit secara minimal dan
    terlindungi.
-   [x] Workflow verifikasi, prioritas, pemenuhan, pemenuhan sebagian,
    penolakan.
-   [x] Validasi ketersediaan dan kompatibilitas berdasarkan SOP.
-   [x] Workflow approval dan penyiapan darah.
-   [x] Form serah terima dan bukti penerimaan.
-   [x] Kurangi stok hanya melalui transaksi distribusi sah.
-   [x] Portal rumah sakit untuk konfirmasi
    diterima/digunakan/dikembalikan/dimusnahkan.
-   [x] Wajib alasan dan bukti untuk retur/pemusnahan.
-   [x] Timeline per unit darah dan per permintaan.
-   [x] Laporan distribusi per rumah sakit, komponen, golongan darah,
    dan periode.
-   [x] Uji bahwa status distribusi tidak otomatis menjadi status
    transfusi.

## 8. Komunikasi penerima melalui WhatsApp/SMS

-   [x] Buat interface provider WhatsApp dan SMS.
-   [x] Buat halaman konfigurasi provider dan secret terenkripsi.
-   [x] Buat template pesan dengan approval.
-   [x] Buat form pilih transaksi pemakaian yang sudah dikonfirmasi.
-   [x] Verifikasi kontak penerima/keluarga dan dasar komunikasi.
-   [x] Pilihan kanal WhatsApp atau SMS.
-   [x] Preview isi pesan sebelum dikirim.
-   [x] Masking nomor telepon.
-   [x] Queue pengiriman dan retry terkendali.
-   [x] Simpan log status, provider ID, waktu, petugas, dan template.
-   [x] Hindari data klinis/identitas donor pada pesan.
-   [x] Tampilkan status antrean/terkirim/gagal.
-   [x] Uji provider mock sebelum kredensial produksi tersedia.
-   [ ] Driver provider produksi (WhatsApp Business Platform/SMS gateway)
    — menunggu keputusan provider, biaya, dan kredensial resmi.

## 9. Landing page publik berbasis Blade

-   [x] Buat layout Blade yang ringan dan responsif.
-   [x] Buat metadata SEO, Open Graph, sitemap, robots, canonical URL.
-   [x] Buat halaman profil, layanan, syarat donor, jadwal, kontak,
    berita/kegiatan.
-   [x] Buat halaman stok darah publik.
-   [x] Tampilkan waktu pembaruan stok dan disclaimer perubahan
    ketersediaan.
-   [x] Jangan tampilkan data pribadi/medis atau identitas kantong.
-   [x] Buat formulir permintaan darah publik.
-   [x] Validasi, rate limit, honeypot/CAPTCHA bila diperlukan.
    → Honeypot + throttle; CAPTCHA belum dipasang (perlu library/layanan pihak
    ketiga — menunggu persetujuan bila spam muncul).
-   [x] Simpan consent dan log pengajuan.
-   [x] Masukkan permintaan ke antrean verifikasi petugas.
-   [x] Buat halaman status/nomor referensi yang tidak membocorkan data.

## 10. Notifikasi real-time, suara, dan Web Push

-   [x] Implementasi notifikasi in-app.
-   [x] Implementasi broadcasting/realtime sesuai infrastruktur.
    → Polling ringan (20 detik) tanpa dependensi; Laravel Reverb/WebSocket
    dapat ditambahkan bila server mendukung dan paket disetujui.
-   [x] Notifikasi suara ketika dashboard terbuka dan pengguna telah
    berinteraksi/diizinkan browser.
-   [x] Buat service worker untuk Web Push.
-   [x] Implementasi VAPID/push provider.
-   [x] UI meminta izin notifikasi secara kontekstual.
-   [x] Pengaturan penerima berdasarkan role/unit/shift.
-   [x] Notifikasi permintaan baru dengan payload minimal.
-   [x] Indikator unread, acknowledge, dan riwayat.
-   [x] Fallback WhatsApp/SMS/email bila dikonfigurasi.
-   [x] Uji keterbatasan Web Push pada browser/OS; jangan menjanjikan
    notifikasi jika izin ditolak atau perangkat tidak mendukung.
    → UI menjelaskan status (tidak didukung, non-HTTPS, izin diblokir, iOS
    tanpa PWA). Uji pengiriman nyata ke perangkat dilakukan saat deploy.

## 11. Persuratan

-   [x] Migration surat masuk, surat keluar, disposisi, lampiran,
    klasifikasi, approval, dan nomor urut.
-   [x] Buat master jenis/keperluan surat.
    → Kategori Surat di Master Data (kode klasifikasi, pola khusus, tanda
    terbatas) + tombol memuat 15 jenis bawaan PRD 9.4.
-   [x] Buat pengaturan pola nomor surat keluar.
-   [x] Buat nomor agenda surat masuk terpisah dari nomor asli pengirim.
-   [x] Buat sequence atomik per tahun/klasifikasi sesuai konfigurasi.
    → Baris sequence dikunci `SELECT … FOR UPDATE`; perbaikan yang sama
    menghilangkan deadlock pada `NumberGenerator` modul lain.
-   [x] Nomor final diterbitkan saat surat disahkan.
-   [x] Buat alur registrasi surat masuk.
-   [x] Buat alur disposisi dan tindak lanjut.
-   [x] Buat alur draft surat keluar, review, approval, penerbitan,
    pengiriman, arsip.
-   [x] Buat template kop surat dan layout PDF.
    → Halaman cetak A4 (kop dari Profil UDD atau gambar kop) dan "Simpan
    sebagai PDF" dari browser. PDF di server menunggu persetujuan library.
-   [x] Simpan versi dokumen dan cegah overwrite dokumen final.
-   [x] Buat pencarian, filter, timeline, dan reminder tenggat.
-   [x] Ekspor/cetak surat dan register Excel/PDF.
    → Register surat masuk/keluar diekspor CSV (terbuka di Excel). XLSX/PDF
    native menunggu persetujuan library.
-   [x] Uji pencegahan nomor surat ganda pada transaksi bersamaan.
    → `tests/Concurrency/issue-letter-numbers.php` di MySQL/MariaDB:
    12 proses, 300 surat, 300 nomor unik, tanpa celah.

## 12. Logistik dan inventaris

-   [x] Migration item, category, vendor, warehouse, stock ledger,
    purchase request, purchase order, goods receipt, issue request,
    issue, transfer, return, stock opname, adjustment, asset.
    → Dokumen memakai satu tabel bertipe (`logistic_documents` + baris);
    saldo per lot di `logistic_stock_lots`, kartu stok append-only di
    `logistic_movements` (ADR-0012).
-   [x] CRUD master barang, kategori, vendor, gudang, satuan.
    → Kategori & satuan di Master Data (isian bawaan dari Pengaturan
    Logistik).
-   [x] Field batch/lot, serial, dan expiry bila relevan.
-   [x] Workflow permintaan pengadaan.
-   [x] Workflow penerimaan barang dan pemeriksaan.
-   [x] Penerimaan penuh/sebagian/ditolak.
-   [x] Workflow permintaan dan persetujuan pengeluaran barang.
-   [x] Bukti serah terima dan konfirmasi penerima.
-   [x] Transfer antar gudang.
-   [x] Retur vendor dan retur unit.
-   [x] Barang rusak/hilang/kedaluwarsa.
-   [x] Stock opname dan rekonsiliasi.
    → Gudang dibekukan selama opname; selisih diposting setelah disahkan.
-   [x] Kartu stok dengan saldo berjalan.
-   [x] Alert stok minimum dan kedaluwarsa.
    → Dashboard Logistik + ringkasan harian 07.15 (in-app/Web Push).
-   [x] Asset register dan pemeliharaan bila termasuk ruang lingkup.
-   [x] Laporan penerimaan, pengeluaran, saldo, vendor, batch, dan stock
    opname.
    → CSV (terbuka di Excel). Nilai rupiah dari harga dokumen; metode
    penilaian persediaan (FIFO/rata-rata) menunggu ketetapan keuangan.
-   [x] Pastikan transaksi posted tidak dihapus; gunakan reversal.
    → Uji paralel MariaDB: 12 proses × 25 pengeluaran terhadap stok 250 →
    tepat 250 berhasil, 50 ditolak, saldo 0, tanpa saldo negatif.

## 12A. Modul Keuangan

-   [x] Migration tabel keuangan: `finance_accounts`, `finance_tariffs`,
    `finance_transactions`, `finance_invoices`, `finance_invoice_items`,
    `finance_payments`. → `2026_11_30_000003_create_finance_tables.php`
    (ADR-0021).
-   [x] Model, konfigurasi penomoran (`FIN-{YYYY}-{SEQ:5}`,
    `INV-{YYYY}-{SEQ:4}`, `PAY-{YYYY}-{SEQ:4}`), dan kelompok izin RBAC
    `finance*` beserta template peran `keuangan` dan akses `kepala-udd`.
-   [x] Dashboard Keuangan (`/finance`) dengan ringkasan saldo kas/bank,
    arus kas periode, piutang BPPD terbuka, persetujuan tertunda, dan
    referensi pengadaan logistik.
-   [x] Master akun kas tunai dan rekening bank (`/finance/accounts`).
-   [x] Penetapan tarif BPPD per komponen darah tanpa harga bawaan
    hardcode, menonaktifkan tarif aktif lama komponen yang sama saat
    tarif baru disimpan (`/finance/tariffs`).
-   [x] Buku kas dan mutasi (`FinanceLedgerService`,
    `/finance/transactions`): pemasukan langsung terposting, persetujuan
    pengeluaran *four-eyes* dan pencegahan saldo negatif, penolakan
    dengan alasan, serta koreksi non-destruktif lewat jurnal balik
    (`reversed_from_id`).
-   [x] Upload bukti transaksi aman dengan `UploadedFileScanner` ke
    penyimpanan privat `local`, endpoint unduhan terotorisasi
    (`no-store`), serta ekspor mutasi CSV/XLSX/PDF.
-   [x] Tagihan BPPD rumah sakit (`FinanceInvoiceService`,
    `/finance/invoices`): pembuatan otomatis dari `BloodDispatch` memakai
    tarif aktif atau rincian manual, pencegahan penagihan ganda,
    penerbitan (`issue`), pembayaran sebagian/lunas dengan posting kas
    masuk `bppd` otomatis, `void` sebelum pembayaran, dan ekspor
    CSV/XLSX/PDF.
-   [x] Menu sidebar `Keuangan` dan 6 halaman React Inertia
    (`resources/js/pages/finance/*`) dengan audit trail pada semua aksi
    penting.

## 13. Target, pencapaian, dan kegiatan

-   [x] Migration target, target_period, activity, activity_media,
    activity_approval.
    → Tabel: `target_periods`, `targets`, `target_revisions`, `activities`,
    `activity_media`, `activity_approvals` (ADR-0013).
-   [x] CRUD target mingguan dan bulanan.
-   [x] Target donor total, sukarela, pengganti, donasi berhasil, dan
    target lain.
-   [x] Target distribusi/pelayanan dan rumah sakit.
-   [x] Target jumlah kegiatan per minggu dan per bulan.
-   [x] Definisikan rumus setiap indikator.
    → Katalog rumus baku di `config/targets.php` dan `TargetMetricCalculator`.
-   [x] Dashboard target vs realisasi, persentase, selisih, tren.
-   [x] CRUD kegiatan dengan penanggung jawab, tanggal, lokasi,
    kategori, target, realisasi.
-   [x] Upload banyak foto, caption, foto sampul, dan urutan.
-   [x] Persetujuan publikasi foto.
    → Foto disimpan di disk privat (`local`); hanya foto berstatus
    `publication_approved` (wajib `consent_note`) yang dapat diakses publik.
-   [x] Workflow draft/review/publish/archive.
-   [x] Hubungkan kegiatan dengan target.
-   [x] Landing page menampilkan kegiatan yang disetujui.
    → `DatabaseDonorScheduleProvider` dan `DatabasePublicNewsProvider` aktif
    di `AppServiceProvider`.
-   [x] Laporan kegiatan dan pencapaian Excel/PDF.
    → Tersedia ekspor CSV (terbuka di Excel) dan cetak/Simpan PDF browser.
    Format `.xlsx`/`.pdf` native menunggu persetujuan library (Task 15).

## 14. Studio Publikasi Media Sosial

-   [x] Buat preset Instagram 1:1, 4:5, 9:16.
-   [x] Buat preset Facebook dan TikTok.
-   [x] Buat preset A4 dan ukuran kustom.
-   [x] Buat validasi dimensi dan rasio.
-   [x] Buat template resmi UDD/PMI yang disetujui.
-   [x] Editor teks, warna, gambar, logo, QR, dan elemen layout.
-   [x] Ambil data stok dari sumber publik yang tervalidasi.
-   [x] Preview dan area aman.
-   [x] Simpan draft, template, duplikasi, dan versi.
-   [x] Workflow approval publikasi.
-   [x] Ekspor PNG/JPG/PDF.
    → `PublicationRenderer` mengekspor PNG/JPG/PDF 1.4 melalui PHP GD
    (`ADR-0014`) setelah materi berstatus `approved`.
-   [x] Uji resolusi dan kualitas file hasil ekspor.

## 15. Laporan, grafik, Excel, PDF, dan cetak

-   [x] Buat service ekspor bersama.
    → `TabularExporter` bersama `XlsxWriter` (OOXML ZipArchive) dan
    `TabularPdfWriter` (PDF 1.4 multi-halaman) di `App\Services\Reporting` (`ADR-0015`).
-   [x] Buat export XLSX dan PDF.
-   [x] Buat print stylesheet.
    → Aturan `@media print` A4 pada `resources/css/app.css`.
-   [x] Terapkan permission `export` dan `print`.
-   [x] Catat aktivitas ekspor sensitif.
-   [x] Buat filter periode dan filter domain.
-   [x] Buat job queue untuk ekspor besar.
    → Tabel `report_exports`, `GenerateReportExport` (`ShouldQueue`), dan
    `ReportExportReadyNotification`.
-   [x] Buat grafik tren pendonor.
-   [x] Buat grafik donor sukarela vs pengganti.
-   [x] Buat grafik donor per golongan darah.
-   [x] Buat grafik jumlah donasi per periode.
-   [x] Buat grafik distribusi per bulan.
-   [x] Buat grafik distribusi per rumah sakit.
-   [x] Buat grafik distribusi per komponen/golongan darah.
-   [x] Buat grafik status permintaan.
-   [x] Buat grafik stok masuk/keluar/tersedia.
-   [x] Buat grafik target vs realisasi.
-   [x] Buat grafik kegiatan per kategori.
-   [x] Buat grafik penggunaan logistik.
-   [x] Tambahkan definisi metrik, periode, dan drill-down yang
    diizinkan.
-   [x] Sediakan ekspor untuk setiap modul/tabel yang relevan.
    → Termasuk `employees.export`, `audit.export`, serta dukungan `?format=xlsx|pdf|csv`
    pada modul bisnis dan antrean ekspor `/reports`.

## 16. Pengeluaran darah dan komunikasi jejak pemakaian

-   [x] Buat halaman daftar pengeluaran darah.
-   [x] Filter berdasarkan tanggal, rumah sakit, komponen, golongan
    darah, dan status.
-   [x] Tampilkan nomor kantong/komponen, rumah sakit, referensi
    permintaan, petugas, dan waktu.
-   [x] Tampilkan approval dan bukti serah terima.
-   [x] Tampilkan status
    diterima/digunakan/dikembalikan/dimusnahkan/belum dikonfirmasi.
-   [x] Tampilkan timeline lengkap.
-   [x] Hubungkan ke form komunikasi WhatsApp/SMS hanya untuk status
    yang memenuhi syarat.
-   [x] Batasi identitas pasien sesuai permission.
-   [x] Buat laporan pengeluaran dan status pemakaian.

## 17. Pengumuman kebutuhan stok

-   [x] Buat master/pengelolaan pengumuman stok.
-   [x] Pilih komponen/golongan darah yang membutuhkan peningkatan stok.
-   [x] Tulis pesan dengan gaya informatif dan profesional.
-   [x] Atur tanggal mulai/akhir dan lokasi.
-   [x] Tambahkan ajakan donor sukarela, jadwal, dan kontak resmi.
-   [x] Approval sebelum tayang.
-   [x] Tampilkan di landing page dan Studio Publikasi.
-   [x] Otomatis nonaktif saat kedaluwarsa dan sediakan tinjau saat
    kebutuhan terpenuhi.

## 18. Pengaturan terpusat

-   [x] Buat halaman pengaturan dengan akses khusus.
-   [x] Profil UDD dan aset/logo.
-   [x] Default show entries dan preferensi per pengguna.
-   [x] Pengaturan absensi.
-   [x] Role/permission.
-   [x] Format nomor surat.
-   [x] Master data.
-   [x] Ambang stok.
-   [x] Provider WhatsApp/SMS.
-   [x] Web Push dan penerima.
-   [x] Template pesan.
-   [x] Preset ukuran dan template publikasi.
-   [x] Target dan periode.
-   [x] Pengaturan SEO dan landing page.
-   [x] Pengaturan ekspor.
-   [x] Backup/retensi.
-   [x] Integrasi API.
-   [x] Audit dan retensi data.
-   [x] Pastikan setiap perubahan pengaturan tercatat.

## 19. Backup dan pemulihan

-   [x] Buat halaman backup khusus administrator.
-   [x] Buat backup manual database MySQL ke SQL/SQL.GZ.
-   [x] Pastikan dump menyertakan schema, data, index, foreign key, dan
    objek DB yang dibutuhkan.
-   [x] Buat backup otomatis terjadwal.
-   [x] Buat penamaan file konsisten dan checksum.
-   [x] Buat daftar riwayat backup, ukuran, status, dan pembuat.
-   [x] Sediakan download backup dengan otorisasi kuat dan audit.
-   [x] Buat retensi harian/mingguan/bulanan.
-   [x] Buat backup terpisah untuk media/dokumen.
-   [x] Simpan salinan di lokasi terpisah/off-site dan enkripsi.
-   [x] Buat dokumentasi restore.
-   [x] Uji restore ke database/lingkungan terpisah.
-   [x] Catat hasil restore dan waktu pemulihan.
-   [x] Tampilkan peringatan bahwa dump SQL mengandung data sensitif.
-   [x] Jangan izinkan restore produksi tanpa konfirmasi berlapis dan
    prosedur pemulihan.

## 20. Audit, keamanan, dan privasi

-   [x] Audit log login, CRUD penting, approval, stok, distribusi,
    ekspor, backup, dan pengaturan.
-   [x] Simpan before/after untuk perubahan penting dengan masking data
    sensitif.
-   [x] Terapkan private storage untuk dokumen/foto sensitif.
-   [x] Terapkan signed/authorized download.
-   [x] Terapkan validasi jenis dan ukuran file.
-   [x] Terapkan antivirus/file scanning jika infrastruktur mendukung.
-   [x] Terapkan rate limiting dan proteksi formulir publik.
-   [x] Terapkan HTTPS dan secure cookie di produksi.
-   [x] Tinjau izin akses data medis dan data pasien.
-   [x] Buat kebijakan retensi dan pemusnahan data.
-   [x] Buat halaman kebijakan privasi dan persetujuan.
-   [x] Lakukan security review sebelum go-live.

## 21. Pengujian wajib

-   [x] Unit test service kritis.
-   [x] Feature test authorization seluruh modul.
-   [x] Test hak akses salin replace/merge.
-   [x] Test absensi untuk ketiga mode verifikasi.
-   [x] Test penolakan GPS di luar radius.
-   [x] Test nomor surat bersamaan untuk mencegah duplikasi.
-   [x] Test transaksi stok bersamaan.
-   [x] Test larangan distribusi produk belum rilis/kedaluwarsa.
-   [x] Test pencegahan double distribution.
-   [x] Test konfirmasi rumah sakit tidak otomatis terisi.
-   [x] Test permintaan publik masuk status menunggu verifikasi.
-   [x] Test ekspor mengikuti filter dan permission.
-   [ ] Test Web Push pada browser/perangkat yang didukung.
-   [x] Test kegagalan provider WhatsApp/SMS dan retry.
-   [x] Test backup, checksum, dan restore.
-   [x] Test modul Keuangan (RBAC, akun kas, tarif BPPD, four-eyes approval, reversal non-destruktif, bukti aman, dan tagihan BPPD dari distribusi). → `tests/Feature/Finance/FinanceModuleTest.php`
-   [x] Test responsive desktop/tablet/mobile. → `tests/Feature/PublicWebsite/ResponsiveLayoutTest.php`
-   [ ] UAT bersama perwakilan tiap unit kerja.

## 22. Tahapan rilis yang disarankan

### Rilis 1 --- Fondasi dan administrasi

-   [ ] Fondasi Laravel/Inertia/Blade.
-   [ ] Login, pegawai, role, permission, salin hak akses.
-   [ ] Pengaturan profil UDD dan show entries.
-   [ ] Audit log dasar.
-   [ ] Komponen tabel dan ekspor dasar.

### Rilis 2 --- Donor dan stok darah

-   [ ] Pendonor sukarela/pengganti.
-   [ ] Skrining dan pengambilan darah.
-   [ ] Laboratorium dan komponen.
-   [ ] Stok dan barcode/QR.
-   [ ] Dashboard stok internal.

### Rilis 3 --- Permintaan dan distribusi

-   [ ] Rumah sakit dan portal.
-   [ ] Permintaan darah.
-   [ ] Distribusi dan konfirmasi pemakaian.
-   [ ] Pengeluaran darah dan timeline.
-   [ ] Komunikasi WhatsApp/SMS setelah provider siap.

### Rilis 4 --- Landing page dan notifikasi

-   [ ] Landing page Blade.
-   [ ] Stok publik dan form permintaan.
-   [ ] In-app, suara, dan Web Push.
-   [ ] Pengumuman kebutuhan stok.

### Rilis 5 --- Pegawai, persuratan, logistik

-   [ ] Absensi lokasi/foto.
-   [ ] Surat masuk/keluar dan disposisi.
-   [ ] Logistik lengkap dan stock opname.
-   [ ] Modul keuangan (kas/bank, tarif BPPD, mutasi kas & tagihan rumah sakit).

### Rilis 6 --- Target, kegiatan, publikasi, laporan

-   [ ] Target mingguan/bulanan.
-   [ ] Kegiatan dan galeri.
-   [ ] Studio publikasi.
-   [ ] Grafik dan laporan menyeluruh.

### Rilis 7 --- Backup, hardening, dan go-live

-   [x] Backup SQL dan media. → `udd-pmi-baubau-db-20261203-164410-daily.sql.gz` & `udd-pmi-baubau-media-20261203-164412-daily.zip`
-   [x] Restore drill. → `RestoreService::testIsolatedRestore` (101 tabel dalam 10 ms, 3 berkas media dalam 28 ms, SHA-256 valid)
-   [x] Security review. → `SecurityPrivacyTest`, `composer audit` (0 advisory keamanan), & `docs/security-review-dan-retensi.md`
-   [ ] Performance review.
-   [ ] UAT dan pelatihan.
-   [ ] SOP operasional dan dukungan.
-   [ ] Go-live bertahap dan pemantauan.

## 23. Definisi Selesai (Definition of Done)

Sebuah task dianggap selesai hanya jika: - \[ \] Migration dan relasi
database tersedia. - \[ \] UI responsif selesai. - \[ \] Validasi
frontend dan backend tersedia. - \[ \] Policy/permission server-side
diterapkan. - \[ \] Audit log diterapkan untuk aksi penting. - \[ \]
Loading, empty, success, dan error state tersedia. - \[ \] Unit/feature
test relevan lulus. - \[ \] Dokumentasi penggunaan dan konfigurasi
diperbarui. - \[ \] Ekspor/cetak tersedia bila modul memiliki data. - \[
\] Tidak ada data sensitif yang bocor ke publik/log/frontend. - \[ \]
Lulus review pemilik proses/UDD.
