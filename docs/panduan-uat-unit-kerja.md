# Panduan User Acceptance Test (UAT) Tiap Unit Kerja — UDD PMI Kota Baubau

Dokumen ini digunakan sebagai lembar skenario dan persetujuan UAT bersama perwakilan unit kerja sebelum go-live produksi.

## 1. Perwakilan Unit Kerja & Skenario Uji

| No | Unit Kerja | Akun / Role Uji | Skenario Utama yang Harus Diuji | Status | Paraf Perwakilan |
|---|---|---|---|---|---|
| 1 | **Kepegawaian & Tata Usaha** | `admin-kepegawaian` | Input/edit pegawai, aktivasi akun, salin hak akses (replace/merge), verifikasi 3 mode absensi, uji penolakan GPS di luar radius, pengajuan izin/cuti & koreksi absen | [ ] Lulus | ........................ |
| 2 | **Pelayanan Donor & AFTAP** | `pelayanan-donor` | Pendaftaran pendonor sukarela/pengganti, deteksi duplikasi & merge, skrining & cek kelayakan donor, pengambilan darah & catatan reaksi donor | [ ] Lulus | ........................ |
| 3 | **Laboratorium IMLTD & Pengolahan** | `laboratorium` & `penyimpanan-darah` | Input hasil lab & validasi *four-eyes* (beda petugas), pengolahan komponen darah, rilis kantong & cetak barcode/QR | [ ] Lulus | ........................ |
| 4 | **Distribusi & Rumah Sakit** | `penyimpanan-darah` & `portal-rumah-sakit` | Terima permintaan internal & publik (masuk status verifikasi), approval, alokasi FEFO/FIFO, serah terima + bukti, konfirmasi status pemakaian RS (terpisah dari pengiriman), pengeluaran darah, komunikasi WhatsApp/SMS setelah status diterima/digunakan | [ ] Lulus | ........................ |
| 5 | **Persuratan** | `persuratan` | Registrasi surat masuk, disposisi & pengingat tenggat, penyusunan surat keluar dengan nomor urut otomatis bebas duplikasi, penandatangan & cetak | [ ] Lulus | ........................ |
| 6 | **Logistik & Aset** | `logistik` | Permintaan barang, PO, penerimaan terpisah (*four-eyes*), pengeluaran gudang, stock opname, write-off, dan inventaris aset/pemeliharaan | [ ] Lulus | ........................ |
| 7 | **Publikasi, Target & Kehumasan** | `kepala-udd` / `pelayanan-donor` | Input target & periode, kegiatan & galeri, pengumuman kebutuhan stok (bahasa profesional & persetujuan tayang), pembuatan poster di Studio Publikasi, tampilan landing page | [ ] Lulus | ........................ |
| 8 | **Pimpinan & Super Administrator** | `kepala-udd` & `super-administrator` | Pusat Laporan (12 grafik & antrean ekspor XLSX/PDF/CSV), Pusat Pengaturan Terpusat, Log Audit, Backup DB & Media, Uji Restore Terisolasi, uji tampilan Desktop/Tablet/Mobile & Web Push browser | [ ] Lulus | ........................ |

## 2. Daftar Periksa Kesiapan Perangkat Keras & Browser (Manual)

- [ ] **Web Push:** Uji langganan notifikasi & penerimaan push pada Chrome Desktop dan Chrome Android pada koneksi HTTPS valid.
- [ ] **Responsive:** Uji tampilan tanpa scroll horizontal terpotong pada lebar 1440px (Desktop), 768px (Tablet), dan 390px (Mobile).
- [ ] **Cetak & Scanner:** Uji cetak label kantong barcode Code128, QR dokumentasi/poster publikasi, serta pemindaian dengan barcode scanner USB/kamera.
