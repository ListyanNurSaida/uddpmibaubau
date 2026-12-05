# PRD --- SIMUDD PMI

## Sistem Informasi Manajemen Unit Donor Darah PMI

**Versi dokumen:** 1.0\
**Status:** Draft kebutuhan produk untuk dasar desain, estimasi, dan
pengembangan\
**Platform:** Web responsif --- desktop, tablet, dan ponsel\
**Bahasa antarmuka:** Bahasa Indonesia\
**Zona waktu:** Dapat dikonfigurasi; default Asia/Makassar atau zona
waktu operasional UDD\
**Teknologi yang ditetapkan:** Laravel 13, MySQL, Laravel Inertia React
Starter Kit untuk aplikasi internal, dan Blade untuk landing page publik
yang SEO-friendly.

------------------------------------------------------------------------

## 1. Ringkasan Produk

SIMUDD PMI adalah sistem terpadu untuk mengelola operasional Unit Donor
Darah (UDD) PMI, mulai dari pendonor, pemeriksaan, pengambilan darah,
pengolahan komponen, stok, permintaan dan distribusi darah, rumah sakit,
pegawai, absensi, surat-menyurat, logistik, keuangan, kegiatan,
pencapaian, pelaporan, komunikasi, hingga informasi publik.

Sistem terdiri atas: 1. **Landing page publik berbasis Blade** untuk
informasi UDD, stok darah yang layak ditampilkan ke publik, informasi
kebutuhan stok, berita/kegiatan, dan formulir permintaan darah. 2.
**Aplikasi internal berbasis Inertia React** untuk pegawai dan
administrator UDD. 3. **Portal rumah sakit** dengan akses terbatas untuk
permintaan darah dan konfirmasi penerimaan/pemakaian sesuai hak akses.
4. **Layanan integrasi** untuk WhatsApp/SMS, notifikasi, backup, dan
integrasi eksternal yang telah disetujui.

Sistem harus menjadi sumber data operasional yang konsisten. Setiap unit
darah dan komponen harus dapat ditelusuri dari pendonor hingga proses,
penyimpanan, distribusi, rumah sakit, serta status pemakaian atau
pengembalian/pemusnahan.

## 2. Tujuan dan Hasil yang Diharapkan

-   Mengurangi pencatatan manual dan data ganda.
-   Mempercepat pencarian pendonor, stok, permintaan, surat, dan
    logistik.
-   Memastikan stok publik berasal dari stok tervalidasi yang
    benar-benar tersedia.
-   Memperkuat akuntabilitas pegawai melalui login, absensi, dan audit
    aktivitas.
-   Mempermudah pengaturan hak akses dalam jumlah pegawai besar.
-   Menghasilkan laporan Excel dan PDF dari setiap menu yang memiliki
    data.
-   Menyediakan dashboard target dan pencapaian mingguan/bulanan.
-   Memudahkan pembuatan materi publikasi media sosial sesuai ukuran
    platform.
-   Menyediakan backup database SQL dan prosedur pemulihan yang teruji.
-   Menyampaikan informasi kebutuhan stok darah secara profesional,
    informatif, dan tidak bernada memohon.

## 3. Prinsip Produk dan Aturan Kritis

1.  **Keselamatan pasien dan mutu produk diutamakan.** Aturan kelayakan
    pendonor, pemeriksaan laboratorium, pengolahan komponen,
    penyimpanan, kompatibilitas, dan pelepasan produk harus mengikuti
    SOP serta ketentuan regulator yang berlaku.
2.  **Stok tidak boleh diubah sembarangan.** Stok dihitung dari
    transaksi pergerakan stok yang sah; koreksi dilakukan melalui
    transaksi penyesuaian dengan alasan, bukti, otorisasi, dan audit
    trail.
3.  **Unit darah memiliki identitas unik.** Gunakan nomor
    kantong/barcode/QR unik dan cegah duplikasi.
4.  **Produk tidak dapat didistribusikan** sebelum pemeriksaan dan
    validasi wajib selesai, statusnya dirilis oleh petugas berwenang,
    belum kedaluwarsa, serta lolos pemeriksaan kompatibilitas sesuai
    prosedur.
5.  **Pisahkan donor dan penerima/pasien.** Data identitas dan diagnosis
    pasien dilindungi. Donor tidak boleh melihat identitas atau
    diagnosis penerima.
6.  **Bedakan distribusi dan transfusi.** Darah keluar dari UDD tidak
    otomatis berarti sudah ditransfusikan. Rumah sakit harus
    mengonfirmasi pemakaian, pengembalian, atau pemusnahan.
7.  **Notifikasi pasien harus berizin dan terverifikasi.** Komunikasi
    hanya dilakukan kepada kontak yang sah, sesuai dasar pemrosesan data
    dan kebijakan privasi. Isi pesan tidak boleh membocorkan data medis
    kepada pihak yang tidak berwenang.
8.  **Semua tindakan penting tercatat.** Simpan pengguna, waktu,
    perubahan, alasan, dan sumber tindakan.
9.  **Integrasi eksternal tidak boleh diasumsikan tersedia.** Koneksi
    SATUSEHAT/Kemenkes, WhatsApp Business Platform, SMS gateway, dan
    layanan lain memerlukan verifikasi akses, kredensial, biaya, serta
    persetujuan.
10. **Backup harus dapat dipulihkan.** Keberhasilan backup tidak cukup
    hanya ditandai file tersimpan; lakukan uji restore berkala.

## 4. Pengguna, Peran, dan Hak Akses

### 4.1 Kelompok pengguna

-   Kepala UDD
-   Kepala Tata Usaha/KTU
-   Keuangan
-   Humas
-   Petugas pelayanan donor
-   Petugas pengambilan darah
-   Petugas laboratorium
-   Petugas pengolahan dan penyimpanan darah
-   Petugas distribusi/pelayanan darah
-   Petugas logistik
-   Petugas persuratan/administrasi
-   Petugas SDM/absensi
-   IT/administrator sistem
-   Auditor/pimpinan dengan akses baca
-   Petugas rumah sakit
-   Masyarakat/publik (tanpa akun untuk informasi publik dan formulir)

### 4.2 Manajemen pegawai

Menu **Pegawai** mencakup: - Data identitas pegawai, NIP/NIK atau nomor
internal sesuai kebijakan, jabatan, unit/bagian, status kerja, kontak,
tanggal mulai kerja, dan dokumen pendukung. - Status aktif/nonaktif,
riwayat jabatan/unit, dan penanggung jawab atasan. - Akun login pegawai
yang terhubung ke data pegawai. - Aktivasi, penonaktifan, reset kata
sandi, dan pencatatan login terakhir. - Impor pegawai melalui template
Excel dan ekspor data pegawai. - Pencegahan akun ganda berdasarkan
identitas unik yang ditetapkan.

### 4.3 Hak akses berbasis peran dan izin

Terapkan RBAC (Role-Based Access Control) dengan permission granular.
Izin minimal dibedakan menjadi: - `view` --- melihat - `create` ---
menambah - `update` --- mengubah - `delete` --- menghapus jika
diizinkan - `approve` --- menyetujui - `reject` --- menolak - `print`
--- mencetak - `export` --- ekspor - `manage` --- mengatur konfigurasi

Izin juga dapat dibatasi berdasarkan unit kerja, cabang/lokasi,
kepemilikan data, atau cakupan rumah sakit.

**Fitur salin hak akses:** - Administrator memilih pegawai sumber atau
template peran. - Sistem menampilkan ringkasan izin yang akan disalin. -
Administrator memilih satu atau banyak pegawai tujuan. - Sistem menyalin
izin/role sesuai pilihan tanpa mengubah data pegawai lain. - Tersedia
pilihan **Ganti seluruh hak akses** atau **Gabungkan hak akses**. -
Sebelum diterapkan, tampilkan konfirmasi dan daftar dampak. - Simpan
audit log: pelaku, sumber, penerima, izin sebelum/sesudah, waktu, dan
mode penyalinan. - Hak akses tidak disalin diam-diam; perubahan harus
dapat ditinjau dan dibatalkan melalui proses administrasi yang tercatat.

## 5. Login dan Keamanan Akun

-   Login pegawai dengan identitas akun dan kata sandi.
-   Lupa/reset kata sandi melalui mekanisme aman.
-   Pengelolaan sesi, logout, pembatasan percobaan login, dan opsi
    autentikasi dua faktor.
-   Administrator dapat memaksa logout atau menonaktifkan akun.
-   Kebijakan kata sandi dan masa sesi dapat diatur.
-   Login dan aktivitas sensitif dicatat.
-   Portal rumah sakit memiliki akun dan ruang lingkup data terpisah.
-   Gunakan middleware authorization di server; menyembunyikan tombol di
    frontend bukan pengamanan yang cukup.

## 6. Absensi Pegawai

Menu absensi memiliki konfigurasi yang dapat diubah administrator di
**Pengaturan \> Absensi**.

### 6.1 Mode verifikasi yang dapat dipilih

Pengaturan menyediakan tiga mode: 1. **Lokasi saja** --- validasi
lokasi/GPS dan radius lokasi kerja. 2. **Foto saja** --- pegawai
mengambil foto langsung melalui kamera saat absen. 3. **Lokasi + foto**
--- kedua verifikasi wajib dipenuhi.

Administrator dapat mengaktifkan atau menonaktifkan masing-masing
metode. Jangan mengunci sistem hanya pada satu kombinasi. Jika keduanya
nonaktif, sistem harus meminta administrator menentukan metode
alternatif atau menampilkan peringatan konfigurasi; jangan menganggap
absensi tanpa verifikasi otomatis sah.

### 6.2 Alur absensi

-   Pegawai login.
-   Membuka menu Absen Masuk atau Absen Pulang.
-   Sistem membaca waktu server dan, jika diaktifkan, meminta lokasi
    perangkat.
-   Validasi jarak dari titik lokasi kerja berdasarkan radius yang
    dikonfigurasi.
-   Jika foto diwajibkan, kamera dibuka untuk mengambil foto langsung;
    hindari unggah foto lama dari galeri jika kebijakan mengharuskan
    foto langsung.
-   Sistem menyimpan waktu server, koordinat dan akurasi GPS (jika
    aktif), jarak dari titik kerja, foto (jika aktif),
    perangkat/browser, status validasi, dan catatan.
-   Pegawai melihat status berhasil/perlu koreksi.
-   Atasan/SDM memeriksa keterlambatan, ketidakhadiran, koreksi, dan
    pengajuan izin.
-   Koreksi absensi memerlukan alasan serta persetujuan pejabat
    berwenang.

### 6.3 Fitur absensi

-   Jadwal dan shift kerja.
-   Hari kerja, hari libur, toleransi keterlambatan, jam masuk/pulang.
-   Beberapa titik lokasi kerja dan radius masing-masing.
-   Riwayat absensi harian/bulanan.
-   Izin, sakit, cuti, dinas luar, dan koreksi absensi.
-   Rekap keterlambatan, ketidakhadiran, lembur jika digunakan.
-   Ekspor Excel/PDF.
-   Retensi foto dan data lokasi yang dapat dikonfigurasi sesuai
    kebijakan privasi.
-   Informasi yang jelas kepada pegawai tentang data lokasi/foto yang
    direkam.

## 7. Modul Operasional UDD

### 7.1 Dashboard

Menampilkan ringkasan sesuai hak akses: - Jumlah pendonor hari ini/bulan
ini. - Donor sukarela dan donor pengganti. - Jumlah pengambilan darah. -
Stok tersedia per golongan darah dan komponen. - Produk mendekati
kedaluwarsa. - Permintaan darah masuk, diproses, terpenuhi, atau
ditolak. - Distribusi ke rumah sakit. - Kegiatan dan pencapaian. - Surat
masuk/keluar yang perlu ditindaklanjuti. - Ringkasan logistik dan
peringatan stok minimum. - Grafik tren dan daftar pekerjaan yang perlu
tindakan.

### 7.2 Data pendonor

-   Registrasi, pencarian, verifikasi identitas, deduplikasi.
-   Kategori wajib: **Donor Sukarela** dan **Donor Pengganti**.
-   Riwayat donor, pemeriksaan, penangguhan, reaksi, dan notifikasi.
-   Status aktif/nonaktif sesuai definisi operasional.
-   Pencarian berdasarkan nama, ID, golongan darah, nomor telepon, dan
    tanggal donor.
-   Data kesehatan hanya dapat dilihat petugas berwenang.

### 7.3 Skrining dan pengambilan darah

-   Anamnesis dan pemeriksaan sesuai SOP.
-   Keputusan: layak, penangguhan sementara, atau tidak layak; wajib
    alasan dan tindak lanjut.
-   Nomor donasi dan nomor kantong unik.
-   Petugas, tanggal/waktu, volume, jenis kantong, lokasi, dan
    barcode/QR.
-   Observasi pascadonor dan pencatatan reaksi.
-   Reaksi: tidak ada, pusing, mual, sinkop, hematoma, atau lainnya;
    tingkat keparahan, tindakan, dan tindak lanjut.

### 7.4 Laboratorium, komponen, dan stok

-   Hasil pemeriksaan, validasi, dan status rilis.
-   Pengolahan komponen dengan relasi ke kantong asal.
-   Lokasi penyimpanan, suhu, tanggal produksi, kedaluwarsa, status
    karantina/rilis/tidak layak.
-   Pergerakan stok: penerimaan hasil produksi, pemindahan lokasi,
    penyesuaian, karantina, pelepasan, distribusi, pengembalian, dan
    pemusnahan.
-   Riwayat suhu dan alarm bila ambang batas terlampaui, jika
    perangkat/integrasi mendukung.
-   FIFO/FEFO sesuai SOP; produk mendekati kedaluwarsa ditandai.
-   Stok publik hanya menampilkan stok yang telah dirilis, tersedia, dan
    layak ditampilkan.

### 7.5 Permintaan dan distribusi darah

-   Rumah sakit mengajukan permintaan melalui portal atau petugas UDD
    memasukkan permintaan.
-   Catat pasien dengan ID referensi rumah sakit; minimalkan data
    identitas yang disimpan.
-   Komponen, golongan darah, jumlah, urgensi, indikasi sesuai kebutuhan
    operasional, dan dokumen pendukung.
-   Verifikasi permintaan, ketersediaan, pemeriksaan kompatibilitas,
    persetujuan, penyiapan, dan serah terima.
-   Setiap distribusi mengurangi stok melalui transaksi resmi.
-   Rumah sakit mengonfirmasi diterima, ditransfusikan/digunakan,
    dikembalikan, atau dimusnahkan; alasan wajib untuk
    pengembalian/pemusnahan.
-   Jangan menyamakan "keluar dari UDD" dengan "telah ditransfusikan".

### 7.6 Pemberitahuan penggunaan darah kepada pasien/keluarga

Buat fitur **Komunikasi Penerima** yang hanya digunakan oleh petugas
berwenang: - Pilih transaksi distribusi/pemakaian yang telah
dikonfirmasi rumah sakit. - Pilih kontak penerima/keluarga yang sudah
diverifikasi dan memiliki dasar komunikasi yang sah. - Pilih kanal:
**WhatsApp** atau **SMS** (keduanya hanya tersedia jika gateway telah
dikonfigurasi). - Pilih template pesan yang telah disetujui, lalu tinjau
isi sebelum mengirim. - Catat persetujuan/landasan komunikasi, nomor
tujuan tersamarkan, petugas, waktu, kanal, status terkirim/gagal, dan ID
provider. - Sediakan status antrean, terkirim, gagal, dan kirim ulang
dengan pembatasan. - Hindari mengirim diagnosis, hasil pemeriksaan,
identitas donor, atau informasi sensitif yang tidak diperlukan. - Pesan
bersifat edukatif dan informatif; tidak boleh menyatakan darah pasti
menyelamatkan pasien atau mengungkap detail klinis yang belum
dikonfirmasi. - Contoh isi: "Kami menginformasikan bahwa komponen darah
yang disalurkan melalui UDD PMI untuk kebutuhan perawatan Anda telah
dikonfirmasi diterima/digunakan oleh fasilitas kesehatan. Untuk
informasi klinis lebih lanjut, silakan menghubungi rumah sakit yang
merawat. Terima kasih telah mempercayakan pelayanan darah kepada
kami." - Status pemakaian hanya boleh dipilih berdasarkan konfirmasi
rumah sakit, bukan asumsi petugas UDD.

## 8. Landing Page Publik

Landing page dibuat menggunakan Blade, semantic HTML, metadata SEO,
structured data yang relevan, sitemap, dan performa halaman yang baik.

### 8.1 Halaman publik

-   Beranda dan profil UDD.
-   Informasi layanan dan alur donor.
-   Syarat umum donor (dengan penegasan mengikuti pemeriksaan petugas).
-   Jadwal/lokasi layanan.
-   Stok darah publik.
-   Permintaan darah.
-   Informasi kebutuhan stok.
-   Berita dan kegiatan.
-   Kontak, alamat, peta, dan kanal resmi.
-   Kebijakan privasi dan syarat penggunaan.

### 8.2 Informasi stok darah publik

Tampilkan stok berdasarkan golongan darah, rhesus, dan komponen sesuai
kebijakan UDD. Tampilkan waktu pembaruan terakhir dan keterangan bahwa
stok dapat berubah serta konfirmasi akhir dilakukan petugas. Jangan
menampilkan nomor kantong, identitas donor, pasien, atau informasi
internal.

### 8.3 Formulir permintaan darah masyarakat

Formulir publik sekurang-kurangnya memuat: - Nama pemohon dan hubungan
dengan pasien. - Nomor kontak yang dapat diverifikasi. - Rumah
sakit/fasilitas kesehatan tempat pasien dirawat. - Golongan darah jika
diketahui. - Komponen dan jumlah yang dibutuhkan. - Tingkat urgensi dan
waktu kebutuhan. - Nomor registrasi/referensi rumah sakit jika
tersedia. - Unggah dokumen pendukung sesuai kebijakan. - Persetujuan
pemrosesan data dan pernyataan bahwa pengajuan bukan jaminan
ketersediaan/penyaluran.

Permintaan publik berstatus **menunggu verifikasi** dan tidak otomatis
mengurangi stok. Petugas UDD harus memverifikasi pemohon, rumah sakit,
kebutuhan, dan dokumen sebelum memproses.

### 8.4 Notifikasi permintaan baru

-   Petugas menerima notifikasi real-time di dashboard dan notifikasi
    suara saat aplikasi terbuka.
-   Untuk notifikasi saat website tidak terbuka, gunakan **Web Push
    Notification** melalui service worker dan izin browser; perangkat
    harus mendukung, pengguna harus memberi izin, dan browser/OS harus
    mengizinkan notifikasi latar belakang.
-   Jika perlu, tambahkan fallback melalui WhatsApp/SMS/email.
-   Notifikasi tidak boleh mengandung data medis sensitif; cukup nomor
    permintaan dan status prioritas.
-   Sediakan pengaturan penerima notifikasi berdasarkan shift, unit, dan
    peran.
-   Sediakan indikator jumlah permintaan belum dibaca dan mekanisme
    acknowledge.

### 8.5 Informasi kebutuhan stok secara profesional

Buat pengumuman seperti **"Informasi Ketersediaan dan Kebutuhan Stok
Darah"**, **"Jadwal Donor dan Kebutuhan Golongan Darah"**, atau
**"Pembaruan Ketersediaan Darah"**. Bahasa harus informatif, transparan,
dan mengajak partisipasi secara sukarela; hindari kalimat yang bernada
memohon/mengemis atau menekan masyarakat. - Admin memilih golongan
darah/komponen yang perlu ditingkatkan stoknya. - Admin menetapkan masa
tayang, lokasi, kontak resmi, dan pesan. - Tampilkan ajakan donor
sukarela dan tautan jadwal/pendaftaran. - Publikasi memerlukan
persetujuan pejabat berwenang. - Pengumuman otomatis berhenti/ditinjau
saat kebutuhan sudah terpenuhi atau masa tayang habis.

## 9. Surat-Menyurat

Buat modul **Persuratan** yang memisahkan surat masuk dan surat keluar,
dengan disposisi, klasifikasi, nomor otomatis, lampiran, status, dan
arsip digital.

### 9.1 Pola nomor surat

Jangan memaksakan satu format untuk semua surat. Sediakan konfigurasi
pola per jenis surat dan tahun, mengikuti pedoman tata naskah dinas/PMI
yang berlaku di organisasi. Format awal yang direkomendasikan untuk
surat keluar:

`[Nomor Urut]/[Kode Klasifikasi]/[Kode UDD]/[Bulan Romawi]/[Tahun]`

Contoh ilustratif: `012/UND/UDD-PMI/ XI /2026`.

Nomor urut harus: - Berjalan per tahun dan/atau per klasifikasi sesuai
kebijakan. - Dihasilkan saat surat disahkan/diterbitkan, bukan saat
draft dibuat. - Atomik dan aman dari nomor ganda ketika beberapa pegawai
menerbitkan surat bersamaan. - Tidak digunakan ulang setelah surat
dibatalkan; simpan status batal dan jejaknya. - Memiliki konfigurasi
reset nomor, kode, pemisah, urutan segmen, dan bulan Romawi/angka.

Surat masuk **tidak diberi nomor surat keluar**. Sistem memberikan nomor
agenda/registrasi internal, misalnya `IN/2026/00125`, sedangkan nomor
asli dari pengirim tetap dicatat pada kolom terpisah.

### 9.2 Alur surat masuk

1.  Terima surat fisik/email/kanal resmi.
2.  Registrasi: tanggal terima, nomor/tanggal surat asli, pengirim,
    perihal, klasifikasi, tingkat urgensi/kerahasiaan, lampiran, dan
    petugas penerima.
3.  Sistem membuat nomor agenda masuk otomatis.
4.  Scan/unggah dokumen.
5.  Ajukan kepada Kepala UDD/pejabat yang berwenang untuk disposisi.
6.  Pejabat memberi instruksi, penerima disposisi, tenggat, dan
    prioritas.
7.  Penerima disposisi menindaklanjuti dan mengisi catatan/hasil.
8.  Petugas persuratan memantau status: baru, diregistrasi, menunggu
    disposisi, didisposisikan, dalam proses, selesai, atau arsip.
9.  Surat ditutup dan diarsipkan dengan audit trail.

### 9.3 Alur surat keluar

1.  Pegawai membuat draft dan memilih jenis/keperluan surat.
2.  Isi penerima, perihal, dasar, isi, lampiran, penandatangan,
    tembusan, dan klasifikasi.
3.  Sistem menyusun nomor sementara/pratinjau; nomor final diberikan
    saat penerbitan.
4.  Draft diperiksa oleh atasan/KTU sesuai alur persetujuan.
5.  Pejabat berwenang menyetujui/menolak dengan catatan.
6.  Setelah disetujui, sistem menetapkan nomor final secara atomik.
7.  Cetak/unduh PDF, tandatangani manual atau tanda tangan elektronik
    yang sah jika integrasi tersedia.
8.  Catat tanggal kirim, metode pengiriman, penerima, bukti kirim, dan
    status.
9.  Arsipkan versi final; perubahan setelah terbit dilakukan sebagai
    revisi/ralat, bukan menimpa dokumen asli.

### 9.4 Jenis keperluan surat

Daftar dapat dikonfigurasi, minimal: - Undangan - Permohonan -
Pemberitahuan - Tugas/perintah tugas - Keterangan - Rekomendasi -
Pengantar - Balasan/konfirmasi - Kerja sama/MoU - Permintaan data -
Laporan - Keputusan/penetapan internal - Serah terima -
Teguran/administrasi kepegawaian (akses terbatas) - Lainnya

Sediakan template surat dengan kop/logo, alamat, nomor, lampiran,
perihal, isi, tanda tangan, tembusan, dan footer. Pengaturan klasifikasi
dan format harus dapat disesuaikan dengan aturan resmi UDD/PMI.

## 10. Logistik dan Inventaris

Buat modul logistik berbasis **kartu stok dan transaksi**, bukan sekadar
kolom jumlah yang diedit manual.

### 10.1 Master data

-   Kategori barang: alat kesehatan, bahan medis habis pakai, reagen,
    kantong darah, APD, ATK, perlengkapan kantor, bahan kebersihan, suku
    cadang, dan kategori lain.
-   Kode barang/SKU, nama, spesifikasi, satuan, merek, lokasi
    penyimpanan, stok minimum/maksimum, batch/lot, nomor seri bila
    relevan, tanggal kedaluwarsa bila relevan.
-   Pemasok/vendor, harga, pajak, dan dokumen pembelian.
-   Gudang/lokasi penyimpanan dan penanggung jawab.

### 10.2 Alur pemasukan

1.  Buat dokumen permintaan pembelian/pengadaan bila diperlukan.
2.  Catat pesanan/purchase order dan vendor.
3.  Terima barang berdasarkan surat jalan/faktur.
4.  Petugas memeriksa jumlah, kondisi, spesifikasi, batch/lot,
    kedaluwarsa, dan dokumen.
5.  Catat barang diterima penuh/sebagian/ditolak.
6.  Barang yang perlu pemeriksaan masuk status karantina/menunggu
    pemeriksaan.
7.  Setelah disetujui, transaksi penerimaan menambah kartu stok.
8.  Simpan bukti penerimaan dan petugas pemeriksa.

### 10.3 Alur pengeluaran

-   Pengeluaran berdasarkan permintaan unit/petugas.
-   Pemohon memilih barang, jumlah, unit tujuan, kegiatan/keperluan, dan
    tanggal.
-   Atasan atau petugas gudang menyetujui sesuai batas kewenangan.
-   Petugas gudang menyiapkan barang dan mencatat batch/lot yang
    dikeluarkan.
-   Penerima mengonfirmasi barang diterima.
-   Sistem mengurangi stok dan menghasilkan bukti pengeluaran.
-   Pengeluaran darurat tetap wajib dicatat dan disahkan sesuai batas
    waktu kebijakan.

### 10.4 Alur lain

-   Transfer antar-gudang/lokasi.
-   Retur ke vendor.
-   Retur dari unit.
-   Barang rusak/hilang/kedaluwarsa.
-   Penyesuaian stok hasil stock opname dengan alasan, bukti, dan
    persetujuan.
-   Stock opname berkala dan rekonsiliasi selisih.
-   Peringatan stok minimum, barang kedaluwarsa, dan batch yang
    mendekati kedaluwarsa.
-   Pemeliharaan aset, peminjaman, pengembalian, dan riwayat servis jika
    modul aset diaktifkan.

### 10.5 Kontrol logistik

-   Tidak boleh menghapus transaksi yang sudah diposting; gunakan
    pembatalan/reversal dengan alasan.
-   Kartu stok harus menampilkan saldo berjalan.
-   Gunakan metode penilaian persediaan yang ditetapkan bagian keuangan
    (misalnya FIFO atau rata-rata tertimbang); jangan mengasumsikan
    metode akuntansi tanpa persetujuan.
-   Barang medis/reagen harus memiliki pelacakan batch dan kedaluwarsa
    bila relevan.
-   Hak akses pengadaan, penerimaan, persetujuan, dan pembayaran
    dipisahkan bila memungkinkan.

## 10A. Modul Keuangan

Buat modul **Keuangan** untuk pengelolaan kas/bank, penetapan tarif BPPD,
pencatatan mutasi pemasukan/pengeluaran, dan penagihan BPPD rumah sakit
secara teraudit.

### 10A.1 Ringkasan keuangan & master akun kas/bank

-   Halaman ringkasan menampilkan total saldo akun aktif, total
    pemasukan dan pengeluaran terposting pada rentang tanggal terpilih,
    total piutang BPPD terbuka (`issued` / `partially_paid`), jumlah
    transaksi menunggu persetujuan, daftar piutang jatuh tempo,
    transaksi terbaru, serta referensi dokumen pengadaan logistik
    (`purchase_order` / `goods_receipt`) yang telah disetujui/diterima.
-   Kelola master akun kas tunai (`cash`) dan rekening bank (`bank`)
    dengan kode unik, saldo awal, saldo berjalan (integer Rupiah),
    status aktif, dan catatan.

### 10A.2 Tarif BPPD komponen darah

-   Tetapkan tarif Biaya Pengganti Pengolahan Darah (BPPD) per jenis
    komponen darah (`blood-components`), tanggal mulai berlaku, dan
    dasar hukum/SK penetapan.
-   Sistem tidak menyertakan harga tarif klinis hardcode; tarif resmi
    diisi oleh administrator/pengurus keuangan.
-   Saat tarif baru dibuat untuk suatu komponen darah, tarif aktif
    sebelumnya pada komponen yang sama dinonaktifkan secara otomatis.

### 10A.3 Buku kas & mutasi keuangan

-   Nomor transaksi otomatis mengikuti format `FIN-{YYYY}-{SEQ:5}` dan
    kategori transaksi terstandar (`bppd`, `grant`, `procurement`,
    `operational`, `salary`, `other`).
-   Pemasukan langsung berstatus `posted` dan menambah saldo akun tujuan
    secara atomik (`lockForUpdate`).
-   Pengeluaran masuk dalam status `pending_approval` dan baru mengurangi
    saldo akun setelah disetujui oleh petugas berwenang yang berbeda
    dari pembuat (*four-eyes check*, dengan pengecualian `super-admin`),
    disertai validasi agar saldo akun tidak menjadi negatif.
-   Transaksi menunggu persetujuan dapat ditolak (`rejected`) dengan
    alasan wajib tanpa mengubah saldo.
-   Transaksi `posted` tidak boleh dihapus maupun diubah nominalnya;
    koreksi dilakukan melalui jurnal balik non-destruktif (`reversed`)
    yang membuat transaksi lawan (`reversed_from_id`) serta memulihkan
    saldo secara atomik.
-   Lampiran bukti transaksi (`pdf`, `jpg`, `jpeg`, `png`, maksimal 4 MB)
    dipindai dengan `UploadedFileScanner`, disimpan di penyimpanan
    privat (`local`), dan hanya dapat diakses pengguna berwenang dengan
    header `Cache-Control: private, no-store`.
-   Daftar mutasi mendukung pencarian, filter tanggal/akun/jenis/kategori/status,
    pengurutan, paginasi server-side, serta ekspor CSV/XLSX/PDF.

### 10A.4 Tagihan BPPD rumah sakit & pembayaran

-   Buat tagihan (`INV-{YYYY}-{SEQ:4}`) secara otomatis dari dokumen
    serah terima darah (`BloodDispatch`) yang belum tertagih memakai
    tarif BPPD aktif tiap komponen, atau melalui rincian item manual.
-   Cegah penagihan ganda aktif pada `blood_dispatch_id` yang sama.
-   Alur status tagihan: `draft` → diterbitkan (`issued`) → dibayar
    sebagian (`partially_paid`) / lunas (`paid`), atau dibatalkan (`void`)
    dengan alasan selama belum terdapat pembayaran masuk.
-   Pencatatan pembayaran (`PAY-{YYYY}-{SEQ:4}` melalui metode
    `transfer`, `cash`, atau `giro`) memblokir pembayaran melebihi sisa
    tagihan dan otomatis memposting transaksi pemasukan berkategori
    `bppd` ke akun kas/bank penerima.
-   Daftar tagihan mendukung filter status/rumah sakit, paginasi
    server-side, dan ekspor CSV/XLSX/PDF.

### 10A.5 Hak akses & audit keuangan

-   Pisahkan izin untuk ringkasan (`finance`), akun (`finance-accounts`),
    tarif (`finance-tariffs`), mutasi (`finance-transactions`), dan
    tagihan (`finance-invoices`), dengan template peran `keuangan` dan
    akses penuh bagi `kepala-udd`.
-   Akun portal rumah sakit diblokir dari seluruh rute keuangan internal.
-   Seluruh pembuatan/perubahan akun dan tarif, mutasi, persetujuan,
    penolakan, reversal, tagihan, pembayaran, void, dan ekspor dicatat
    dalam `audit_logs`.

## 11. Target dan Pencapaian

Buat modul **Target & Pencapaian** dengan periode mingguan dan bulanan.

### 11.1 Target donor

Target dapat ditetapkan berdasarkan: - Jumlah pendonor total. - Donor
sukarela. - Donor pengganti. - Jumlah donasi berhasil. - Target per
golongan darah bila dibutuhkan. - Target per lokasi/kegiatan/unit.

### 11.2 Target distribusi dan pelayanan

-   Jumlah unit/komponen yang disalurkan.
-   Jumlah rumah sakit yang dilayani.
-   Waktu respons permintaan.
-   Tingkat pemenuhan permintaan.
-   Target indikator mutu yang disetujui pimpinan.

### 11.3 Target kegiatan

-   Target jumlah kegiatan per minggu.
-   Target jumlah kegiatan per bulan.
-   Kegiatan edukasi, sosialisasi, donor darah, kerja sama, dan kategori
    lain.
-   Setiap kegiatan memiliki rencana, penanggung jawab, tanggal, lokasi,
    target peserta/hasil, realisasi, dokumentasi, dan evaluasi.

### 11.4 Perhitungan

-   Dashboard menampilkan target, realisasi, persentase capaian,
    selisih, dan tren.
-   Target dapat diubah dengan versi dan catatan persetujuan.
-   Definisi metrik harus jelas agar angka tidak dihitung ganda.
-   Periode mingguan mengikuti konfigurasi awal minggu dan zona waktu
    UDD.

## 12. Kegiatan dan Dokumentasi

-   Tambah/edit kegiatan dengan judul, kategori, tanggal, lokasi,
    penanggung jawab, deskripsi, hasil, target, dan status.
-   Unggah beberapa foto, caption, dan keterangan.
-   Pilih foto sampul dan urutan galeri.
-   Simpan persetujuan publikasi foto, terutama jika ada wajah atau data
    pribadi.
-   Pilih status: draft, menunggu persetujuan, terbit, arsip.
-   Kegiatan terbit dapat tampil di landing page.
-   Hubungkan kegiatan dengan target mingguan/bulanan.
-   Ekspor daftar kegiatan dan laporan realisasi.

## 13. Studio Desain dan Publikasi Media Sosial

Buat modul **Studio Publikasi** untuk menghasilkan materi stok darah,
kebutuhan stok, jadwal donor, kegiatan, ucapan, edukasi, dan pengumuman.

### 13.1 Ukuran kanvas

Sediakan preset yang dapat dipilih dan ukuran kustom: - Instagram Feed:
1080 × 1080 (1:1). - Instagram Portrait: 1080 × 1350 (4:5). - Instagram
Story/Reels: 1080 × 1920 (9:16). - Facebook Post: preset fleksibel,
misalnya 1200 × 630 (1.91:1) atau 1080 × 1080. - TikTok: 1080 × 1920
(9:16). - A4 portrait/landscape untuk PDF/cetak. - Ukuran kustom dalam
px, dengan validasi batas dimensi.

Preset harus dapat diperbarui jika pedoman platform berubah. Hindari
mengunci desain pada satu ukuran.

### 13.2 Fitur desain

-   Template siap pakai dengan identitas visual PMI/UDD yang telah
    disetujui.
-   Editor teks, warna, gambar, logo, latar, bentuk, dan tata letak.
-   Data dinamis dari stok tervalidasi (dengan waktu pembaruan).
-   QR code/link menuju landing page atau formulir donor.
-   Preview sesuai rasio dan area aman platform.
-   Simpan sebagai draft/template, duplikasi, dan versi.
-   Persetujuan sebelum publikasi.

### 13.3 Ekspor

-   PNG.
-   JPG.
-   PDF untuk kebutuhan cetak/dokumen.
-   Unduh hasil akhir ke perangkat.
-   Ekspor harus mempertahankan rasio, resolusi, dan keterbacaan.
-   Jangan menjanjikan file sumber desain yang dapat diedit jika fitur
    editor tidak mendukungnya.

## 14. Laporan, Diagram, dan Ekspor

Setiap menu/tabel yang relevan wajib menyediakan: - Ekspor Excel
`.xlsx`. - Ekspor PDF. - Cetak langsung melalui browser bila sesuai. -
Filter periode, unit, status, kategori, dan kolom yang diizinkan. - Nama
file yang informatif dan timestamp ekspor. - Header laporan berisi logo
dan identitas UDD jika diaktifkan. - Hak akses `export` dan `print`
diperiksa di server. - Ekspor data sensitif harus dibatasi dan dicatat
di audit log. - Ekspor besar diproses melalui queue dan dapat diunduh
setelah selesai.

### 14.1 Diagram dashboard minimal

-   Tren jumlah pendonor per hari/minggu/bulan.
-   Donor sukarela dibanding donor pengganti.
-   Pendonor berdasarkan golongan darah.
-   Jumlah donasi berhasil per periode.
-   Darah/komponen yang disalurkan per bulan.
-   Distribusi per rumah sakit (bar chart/ranking).
-   Distribusi per komponen dan golongan darah.
-   Permintaan terpenuhi, sebagian, ditolak, dan belum diproses.
-   Tren stok masuk/keluar dan stok tersedia.
-   Target vs realisasi donor, distribusi, dan kegiatan.
-   Kegiatan per kategori/periode.
-   Grafik logistik stok minimum dan penggunaan barang.

Diagram distribusi per rumah sakit harus bersumber dari transaksi
distribusi yang sah, bukan data perkiraan. Sediakan drill-down ke daftar
transaksi sesuai hak akses. Tampilkan definisi metrik dan rentang
tanggal pada grafik.

### 14.2 Daftar laporan yang disarankan

Pendonor; donor sukarela/pengganti; riwayat donasi; skrining; reaksi
donor; hasil lab (akses terbatas); stok dan kedaluwarsa; pergerakan
stok; permintaan darah; distribusi per rumah sakit; konfirmasi
pemakaian; surat masuk/keluar; disposisi; pegawai; absensi; izin/cuti;
logistik; pengadaan; penerimaan/pengeluaran; stock opname;
target/pencapaian; kegiatan; keuangan; audit; notifikasi; backup; dan
integrasi.

## 15. Menu Pengeluaran dan Jejak Distribusi

Menu **Pengeluaran Darah** harus menjawab: - Kantong/komponen apa yang
dikeluarkan? - Kapan dan oleh siapa? - Dikeluarkan ke rumah sakit
mana? - Untuk permintaan/referensi pasien yang mana? - Berapa jumlah dan
komponen? - Siapa yang menyetujui dan menerima? - Apakah telah
digunakan, dikembalikan, atau dimusnahkan? - Kapan rumah sakit
mengonfirmasi status tersebut?

Sediakan tampilan timeline per unit darah dan per permintaan. Identitas
pasien dibatasi; gunakan kode referensi rumah sakit pada tampilan umum.
Semua perubahan status memerlukan pelaku, waktu, dan bukti/catatan.

## 16. Pengaturan Terpusat

Seluruh konfigurasi operasional berada pada menu **Pengaturan**, dengan
submenu dan izin khusus.

### 16.1 Profil UDD

-   Nama resmi, nama singkat, alamat, telepon, email, website, kode UDD,
    wilayah, zona waktu.
-   Logo utama, logo alternatif, favicon, kop surat, tanda
    tangan/stempel sesuai otorisasi.
-   Data pejabat/penandatangan.
-   Identitas visual dan informasi footer landing page.

### 16.2 Tampilan tabel global

Sediakan pengaturan **Show entries** global dan override per pengguna: -
10, 25, 50, 100, dan Semua (opsional sesuai batas aman). - Berlaku pada
seluruh tabel aplikasi, termasuk tabel yang ditambahkan kemudian. -
Pilihan default sistem dan pilihan pribadi pegawai. - Paginasi
server-side; opsi Semua harus dibatasi/diwaspadai untuk tabel besar. -
Pengaturan kolom terlihat, urutan kolom, dan preferensi filter bila
diperlukan.

### 16.3 Pengaturan lain

-   Absensi: mode lokasi/foto, titik kerja, radius, jadwal, toleransi,
    retensi.
-   Hak akses dan role.
-   Format nomor surat dan klasifikasi.
-   Master data dan kategori.
-   Stok minimum dan ambang peringatan.
-   Template WhatsApp/SMS dan kanal provider.
-   Web Push dan penerima notifikasi.
-   Template desain dan ukuran publikasi.
-   Target dan periode.
-   Backup dan retensi.
-   Integrasi API dan kredensial (rahasia disimpan terenkripsi).
-   SEO, menu publik, banner, dan pengumuman.
-   Preferensi ekspor, logo laporan, dan format tanggal.
-   Audit log dan kebijakan retensi data.

## 17. Backup, Restore, dan Ekspor Database SQL

Sediakan menu **Backup & Pemulihan** untuk administrator yang sangat
terbatas.

### 17.1 Fitur

-   Backup database MySQL penuh ke berkas `.sql` atau `.sql.gz`.
-   Opsi mencakup struktur tabel, data, indeks, foreign key, trigger,
    dan objek database yang relevan.
-   Penamaan file berisi nama sistem, tanggal, dan waktu.
-   Download backup ke perangkat administrator.
-   Backup otomatis terjadwal dan backup manual.
-   Riwayat backup: waktu, ukuran, status, checksum, pembuat, lokasi
    penyimpanan.
-   Retensi harian/mingguan/bulanan yang dapat diatur.
-   Backup file upload/media disediakan sebagai proses terpisah atau
    arsip pendamping; dump SQL saja tidak mencakup foto dan dokumen.
-   Backup disimpan di lokasi terpisah dari server produksi, idealnya
    terenkripsi dan aksesnya dibatasi.

### 17.2 Pemulihan

-   Dokumentasikan prosedur restore.
-   Restore produksi tidak boleh berjalan hanya dengan satu klik tanpa
    konfirmasi berlapis.
-   Sediakan verifikasi integritas dan uji restore pada lingkungan
    terpisah.
-   Catat siapa yang memulai restore, file sumber, waktu, hasil, dan
    persetujuan.
-   Jangan mengizinkan pengguna biasa mengunduh dump yang berisi data
    pribadi/medis.
-   Beri peringatan bahwa file SQL mengandung data sensitif dan harus
    disimpan aman.

## 18. Notifikasi dan Integrasi

-   Notifikasi dalam aplikasi.
-   Web Push untuk notifikasi ketika aplikasi tidak terbuka, sesuai
    dukungan browser/OS dan izin pengguna.
-   Notifikasi suara saat dashboard aktif.
-   WhatsApp Business Platform atau penyedia resmi yang disetujui.
-   SMS gateway sebagai alternatif.
-   Email jika dibutuhkan.
-   QR/barcode untuk kantong, dokumen, dan pelacakan.
-   Peta kegiatan/layanan bila dibutuhkan.
-   Integrasi Kemenkes/SATUSEHAT hanya setelah spesifikasi API, akses,
    dan persetujuan dikonfirmasi.
-   Setiap integrasi memiliki log request/response yang disanitasi,
    retry, idempotency, dan pemantauan kegagalan.

## 19. Keamanan, Privasi, dan Audit

-   Otorisasi server-side untuk setiap route, action, API, ekspor, dan
    file.
-   Enkripsi koneksi HTTPS; enkripsi data sensitif saat tersimpan bila
    sesuai.
-   Password hashing standar Laravel.
-   Validasi input, proteksi CSRF, XSS, SQL injection, rate limiting,
    dan upload file.
-   Pemisahan data publik, internal, dan medis.
-   Pembatasan akses berdasarkan peran dan unit.
-   Audit log untuk login, perubahan data, persetujuan, distribusi,
    stok, ekspor, backup, dan konfigurasi.
-   Masking nomor telepon/identitas pada layar dan laporan yang tidak
    memerlukan data lengkap.
-   Retensi dan penghapusan data mengikuti kebijakan hukum/organisasi.
-   Persetujuan dan dasar pemrosesan data untuk foto, lokasi, dan
    komunikasi.
-   Jangan menaruh token/API secret di source code atau frontend.

## 20. Rekomendasi Arsitektur Teknis

### 20.1 Stack

-   Backend: Laravel 13.
-   Database: MySQL.
-   Aplikasi internal: Laravel Inertia React Starter Kit.
-   Frontend internal: React + TypeScript sesuai starter kit.
-   Landing page: Blade, semantic HTML, metadata SEO.
-   Queue/cache: Laravel Queue dan cache; Redis direkomendasikan untuk
    produksi bila infrastruktur mendukung.
-   File storage: Laravel Filesystem dengan local private storage atau
    object storage kompatibel S3.
-   Realtime: Laravel Broadcasting dengan driver yang sesuai.
-   Web Push: service worker dan VAPID/push provider.
-   Export: library XLSX dan PDF yang kompatibel dengan Laravel 13.
-   Testing: PHPUnit atau Pest, feature tests, unit tests, browser tests
    bila tersedia.

### 20.2 Pola arsitektur

Mulai sebagai **modular monolith** dengan batas domain yang jelas, bukan
microservices sejak awal. Modul inti: Identity & Access, HR/Attendance,
Donor, Collection, Laboratory, Inventory/Blood Stock, Hospital Requests,
Distribution, Correspondence, Logistics, Finance, Activities, Public
Website, Notifications, Reporting, Backup, Settings, Audit,
Integrations.

### 20.3 Prinsip implementasi

-   Gunakan Form Requests, Policies/Gates, Services/Actions,
    Events/Listeners, Jobs, Notifications, dan API Resources sesuai
    kebutuhan.
-   Gunakan database transaction untuk proses kritis.
-   Gunakan unique constraints dan locking/sequence yang aman untuk
    nomor surat dan transaksi stok.
-   Gunakan soft delete hanya untuk master data yang sesuai; transaksi
    penting dibatalkan melalui reversal, bukan dihapus.
-   Gunakan server-side pagination, filtering, sorting, dan export.
-   Semua tanggal disimpan konsisten dan ditampilkan sesuai zona waktu
    UDD.
-   Pisahkan route publik Blade dan route aplikasi internal Inertia.
-   Gunakan migrations, seeders, factories, dan automated tests.

## 21. Kebutuhan Nonfungsional

-   Responsif pada desktop, tablet, dan ponsel.
-   Aksesibilitas dasar: kontras, label form, navigasi keyboard.
-   Performa: pagination server-side, indeks database, caching untuk
    data publik yang aman.
-   Keandalan: queue retry, logging, monitoring, backup, dan restore
    test.
-   Skalabilitas: modul dapat dikembangkan tanpa mengubah seluruh
    sistem.
-   Ketersediaan: target uptime ditetapkan bersama pemilik sistem dan
    penyedia infrastruktur.
-   Auditabilitas: transaksi kritis dapat ditelusuri.
-   SEO: landing page dirender server-side melalui Blade.

## 22. Kriteria Penerimaan Tingkat Produk

1.  Pegawai dapat login dan hanya melihat/melakukan tindakan sesuai
    izin.
2.  Administrator dapat menyalin hak akses ke banyak pegawai dengan mode
    replace/merge dan audit.
3.  Absensi mendukung lokasi saja, foto saja, atau keduanya sesuai
    pengaturan.
4.  Setiap tabel yang relevan mendukung pilihan jumlah baris
    global/pribadi dan ekspor Excel/PDF.
5.  Surat masuk memiliki nomor agenda internal; surat keluar memiliki
    nomor otomatis saat diterbitkan dan tidak duplikat.
6.  Logistik mencatat penerimaan, pengeluaran, transfer, retur,
    penyesuaian, stock opname, dan kartu stok.
7.  Target mingguan/bulanan dapat dibandingkan dengan realisasi.
8.  Studio publikasi dapat membuat ukuran preset/kustom dan mengekspor
    PNG/JPG/PDF.
9.  Dashboard memiliki grafik donor dan distribusi per rumah sakit.
10. Sistem membedakan donor sukarela dan donor pengganti.
11. Riwayat unit darah dapat ditelusuri sampai rumah sakit dan status
    penggunaan/retur/pemusnahan.
12. Pesan WhatsApp/SMS hanya dikirim melalui provider yang
    terkonfigurasi dan template yang ditinjau.
13. Landing page menampilkan stok tervalidasi dan formulir permintaan
    yang masuk ke antrean verifikasi.
14. Notifikasi suara tampil saat aplikasi aktif; Web Push dapat diterima
    saat aplikasi tidak terbuka jika izin dan dukungan perangkat
    tersedia.
15. Kegiatan dapat diunggah dan dikaitkan dengan target
    mingguan/bulanan.
16. Administrator dapat mengunduh dump SQL; dokumentasi menyebutkan
    bahwa media/file perlu backup terpisah.
17. Restore diuji pada lingkungan terpisah dan hasilnya dicatat.
18. Semua proses sensitif memiliki audit trail.
19. Modul Keuangan mengelola akun kas/bank, tarif BPPD komponen darah
    tanpa harga hardcode, persetujuan pengeluaran empat mata, reversal
    non-destruktif, serta tagihan BPPD rumah sakit yang memposting kas
    masuk saat pembayaran dicatat.

## 23. Di Luar Cakupan Tahap Awal

-   Diagnosis atau pengambilan keputusan klinis otomatis.
-   Penetapan kelayakan donor otomatis tanpa petugas.
-   Integrasi SATUSEHAT/Kemenkes sebelum akses dan spesifikasi resmi
    tersedia.
-   Pengiriman WhatsApp/SMS tanpa persetujuan dan konfigurasi provider.
-   Tanda tangan elektronik tersertifikasi sebelum penyedia dan proses
    legal ditentukan.
-   Aplikasi mobile native terpisah; tahap awal menggunakan web
    responsif dan PWA bila diperlukan.

## 24. Keputusan yang Harus Dikonfirmasi Sebelum Produksi

-   Format nomor surat resmi dan kode klasifikasi yang berlaku di
    UDD/PMI.
-   Struktur jabatan, unit, role, dan pejabat penandatangan.
-   SOP donor, lab, komponen, penyimpanan, distribusi, retur, dan
    pemusnahan.
-   Daftar rumah sakit dan alur konfirmasi pemakaian.
-   Kebijakan data pasien, donor, foto absensi, lokasi, retensi, dan
    persetujuan.
-   Provider WhatsApp/SMS dan biaya.
-   Dukungan Web Push pada perangkat pegawai.
-   API Kemenkes/SATUSEHAT dan persyaratan akses.
-   Kebijakan keuangan dan metode penilaian persediaan logistik.
-   Target operasional dan definisi indikator.
-   Infrastruktur hosting, RPO/RTO, retensi backup, dan penanggung jawab
    pemulihan.
