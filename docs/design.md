# Website Design System & UI/UX Specification: UDD PMI Kota Baubau

**Referensi Konsep:** Option 1 - *Heroic & Community*  
**Karakteristik Utama:** Modern, Clean, Humanis, Informatif, dan *User-Friendly* (Mobile-First).  
**Target Audiens:** Masyarakat umum Kota Baubau, pendonor rutin, calon pendonor pemula, serta pihak rumah sakit/instansi yang membutuhkan informasi stok darah dan jadwal kegiatan secara cepat.

---

## 1. Filosofi Desain & Struktur Visual
Desain ini menggabungkan kredibilitas institusi medis (PMI) dengan kehangatan komunitas lokal Kota Baubau. 
* **Visual Hierarchy:** Fokus utama langsung tertuju pada ajakan bertindak (*Call-to-Action*) di bagian *Hero*, diikuti oleh akses cepat informasi krusial (Peta Lokasi, Jadwal Mobil Unit/Kegiatan, dan Stok Darah Real-time) yang ditempatkan secara tumpang tindih (*overlapping cards*) di batas bawah *Hero Section* agar langsung terlihat tanpa perlu banyak menggulir (*above the fold*).
* **Whitespace & Cleanliness:** Menggunakan latar belakang dominan putih bersih dan abu-abu sangat muda untuk bagian konten informasi guna menjaga keterbacaan tinggi, kontras dengan *Hero Section* yang gelap dan dramatis.

---

## 2. Sistem Warna (Color Palette)

### Primary Colors (Identitas PMI)
* **PMI Crimson Red (Primary):** `#D32F2F` — Digunakan untuk tombol CTA utama, aksen aktif, ikon darurat, dan elemen penekanan.
* **PMI Red Hover:** `#B71C1C` — Digunakan untuk state *hover* pada tombol dan tautan interaktif.
* **Soft Red Tint:** `#FFEBEE` — Digunakan untuk latar belakang *badge*, indikator status stok rendah, atau *highlight* halus.

### Neutral Colors (Latar & Teks)
* **Pure White:** `#FFFFFF` — Latar belakang kartu (*cards*) dan area konten utama.
* **Off-White / Surface:** `#F8FAFC` — Latar belakang halaman keseluruhan agar kartu putih terlihat menonjol secara halus.
* **Deep Slate / Navy Overlay:** `#0F172A` (dengan opasitas `75%` - `85%`) — Digunakan sebagai gradien gelap di atas foto *Hero* agar teks putih terbaca sangat jelas.
* **Heading Text:** `#1E293B` — Warna teks judul utama pada latar terang.
* **Body Text:** `#475569` — Warna teks paragraf dan deskripsi sekunder untuk kenyamanan mata.
* **Border / Divider:** `#E2E8F0` — Garis pemisah tipis yang bersih antar elemen.

### Semantic / Status Colors (Untuk Indikator Stok Darah)
* **Stok Aman (High):** `#16A34A` (Teks/Ikon) dengan latar `#DCFCE7`.
* **Stok Menipis (Medium/Warning):** `#D97706` (Teks/Ikon) dengan latar `#FEF3C7`.
* **Stok Kritis/Kosong (Critical):** `#DC2626` (Teks/Ikon) dengan latar `#FEE2E2`.

---

## 3. Tipografi (Typography)
Gunakan kombinasi font sans-serif modern yang bersih dan memiliki keterbacaan tinggi di berbagai ukuran layar (Google Fonts).

* **Font Utama (Headings & Body):** `Plus Jakarta Sans` atau `Inter`.
* **Skala Tipografi (Desktop -> Mobile):**
  * **Hero Headline (H1):** `48px` (Desktop) / `32px` (Mobile), *Bold (700)*, *Line-height: 1.2*, *Letter-spacing: -0.02em*, Uppercase/Title Case.
  * **Section Title (H2):** `32px` (Desktop) / `24px` (Mobile), *Bold (700)*, *Line-height: 1.3*.
  * **Card Title (H3):** `18px` - `20px`, *SemiBold (600)*, *Line-height: 1.4*.
  * **Body Text:** `16px`, *Regular (400)*, *Line-height: 1.6*.
  * **Caption / Meta Info / Badge:** `12px` - `14px`, *Medium (500)*.

---

## 4. Layout & Grid System
* **Container Max-Width:** `1280px` (di tengah layar dengan *padding* horizontal `24px` di desktop dan `16px` di mobile).
* **Grid System:** 12-kolom CSS Grid dengan jarak antar kolom (*gap*) `24px`.
* **Border Radius:**
  * Kartu (*Cards*) & Container Besar: `16px` (`rounded-2xl`).
  * Tombol (*Buttons*) & Input Form: `8px` (`rounded-lg`) atau `9999px` (`rounded-full` untuk tombol *pill* seperti pada referensi).
  * Badge / Tag: `6px` (`rounded-md`).
* **Elevation / Shadows (Clean & Subtle):**
  * Default Card Shadow: `0 4px 20px -2px rgba(15, 23, 42, 0.06)`.
  * Floating / Overlapping Hero Cards Shadow: `0 10px 30px -5px rgba(15, 23, 42, 0.12)`.

---

## 5. Spesifikasi Komponen UI (Section by Section)

### A. Navigation Bar (Header)
* **Posisi:** *Sticky* di bagian atas layar (`top: 0`, `z-index: 50`).
* **State Awal (Di atas Hero):** Transparan dengan efek *subtle backdrop-blur* (`backdrop-filter: blur(8px)`), teks menu berwarna putih (`#FFFFFF`).
* **State Scrolled:** Berubah menjadi latar putih solid (`#FFFFFF`) dengan bayangan tipis, teks menu berubah menjadi `#1E293B`.
* **Struktur Elemen:**
  * **Kiri:** Logo resmi PMI + Teks **"UDD PMI KOTA BAUBAU"** (Bold, bersih).
  * **Tengah:** Link navigasi bersih: `Beranda`, `Jadwal`, `Lokasi`, `Berita`, `Tentang Kami`.
  * **Kanan:** Tombol CTA sekunder berbentuk *pill* putih dengan teks merah (`Hubungi Kami` atau `Darurat Darah`).
  * **Mobile:** Menu berubah menjadi *Hamburger Icon* yang membuka *slide-over drawer* bersih.

### B. Hero Section (Heroic & Community)
* **Tinggi:** Minimal `600px` hingga `720px` (memiliki ruang ekstra di bawah untuk kartu yang menumpuk).
* **Latar Belakang:** Foto autentik kegiatan donor darah di Baubau (menampilkan senyum pendonor dan petugas medis PMI yang ramah), diberi *overlay* gradien dari kiri ke kanan (`linear-gradient(90deg, rgba(15,23,42,0.88) 0%, rgba(15,23,42,0.55) 60%, rgba(15,23,42,0.2) 100%)`).
* **Konten Kiri (Max-width 600px):**
  * **Headline:** `"DONOR DARAH: PAHLAWAN KOTA BAUBAU"` (Putih, Bold).
  * **Subheadline:** `"Setetes Darah Anda, Harapan Bagi Sesama. Selamatkan Nyawa Bersama UDD PMI Kota Baubau."` (Putih keabuan `#E2E8F0`).
  * **Action Buttons:** 
    * Primary Button: `"JADWAL DONOR"` (Latar `#D32F2F`, teks putih, ikon kalender kecil).
    * Secondary Button (Opsional): `"Cek Stok Darah"` (Transparan dengan border putih).

### C. Quick-Access Overlapping Cards (Fitur Kunci Referensi 1)
Ditempatkan dengan margin negatif ke atas (`margin-top: -80px` di desktop) sehingga menumpuk di perbatasan bawah *Hero Section* dan latar putih halaman. Menggunakan layout 3 kolom dengan proporsi `4 : 4 : 4` (atau `3.5 : 4.5 : 4`).

1. **Card 1: Peta Lokasi & Mobil Unit (Interactive Map Widget)**
   * Menampilkan embed peta interaktif Kota Baubau (fokus ke Markas UDD PMI Baubau & titik lokasi mobil unit hari ini).
   * Dilengkapi *toggle* kecil di pojok kiri atas kartu: `Peta` | `Satelit` dan tombol `"Buka di Google Maps"`.
2. **Card 2: Jadwal Kegiatan Donor Terdekat (Upcoming Events)**
   * **Header Kartu:** `"Jadwal Donor Kota Baubau"` + link `"Lihat Semua →"`.
   * **Isi:** Daftar 2–3 jadwal terdekat dalam bentuk baris ringkas:
     * *Badge Tanggal* (misal: `28 NOV`) di sisi kiri.
     * *Nama Lokasi/Instansi* (misal: `Lippo Plaza Buton` atau `Kantor Walikota Baubau`).
     * *Jam Operasional* (misal: `09:00 - 14:00 WITA`).
3. **Card 3: Informasi Stok Darah Real-Time (Blood Stock Stats)**
   * **Header Kartu:** `"Stok Darah Terkini"` + indikator waktu pembaruan (`Update: Hari ini, 17:00 WITA`).
   * **Isi:** Grid 4 kotak melingkar atau persegi membulat untuk golongan darah **A**, **B**, **O**, dan **AB**.
   * Masing-masing kotak menampilkan huruf golongan darah besar, jumlah kantong (misal: `42 Kantong`), dan indikator warna status (Aman/Menipis/Kritis).

### D. Section Lanjutan (Melengkapi Kebutuhan Website Modern)
Setelah bagian *Overlapping Cards*, lanjutkan aliran halaman secara bersih dan terstruktur:
1. **Alur & Syarat Donor Darah (3-4 Langkah Mudah):** Kartu horizontal dengan ikon minimalis untuk mengedukasi calon pendonor pemula (Cek Kesehatan -> Pendaftaran -> Proses Donor -> Pemulihan).
2. **Berita & Dokumentasi Kegiatan UDD PMI Baubau:** Grid 3 kolom kartu berita terbaru untuk meningkatkan transparansi dan kedekatan dengan komunitas.
3. **Call-to-Action Banner (Ajakan Instansi/Komunitas):** Banner membulat berwarna merah gelap/navy untuk instansi di Baubau yang ingin mengundang Mobil Unit Donor Darah.
4. **Footer:** Latar `#0F172A` (Dark Slate), berisi alamat lengkap UDD PMI Kota Baubau, nomor telepon darurat 24 jam, tautan cepat, dan ikon media sosial.

---

## 6. Prinsip User-Friendly & Aksesibilitas (UX Guidelines)
* **Kecepatan Akses Informasi:** Pengguna tidak perlu melakukan lebih dari 1 klik untuk melihat stok darah atau jadwal donor hari ini.
* **Micro-interactions:** Berikan transisi halus (`transition: all 0.2s ease-in-out`) saat kursor diarahkan ke kartu jadwal, tombol CTA, dan indikator golongan darah (misalnya menampilkan detail komponen darah seperti *Whole Blood*, *PRC*, *TC* saat golongan darah diklik/di-hover).
* **Kontras & Keterbacaan:** Semua teks di atas foto *Hero* wajib memiliki rasio kontras minimal `4.5:1` (standar WCAG AA).
* **Responsivitas Penuh (Mobile View):** Pada layar mobile (`< 768px`), 3 kartu yang menumpuk di bawah *Hero* akan tersusun vertikal ke bawah (`1 kolom`) secara rapi tanpa terpotong.
```

Dokumen `design.md` di atas sudah disesuaikan dengan elemen visual pada gambar pertama dan siap digunakan sebagai instruksi bagi model AI Anda untuk menghasilkan kode frontend (HTML/Tailwind CSS/React/Next.js). Apakah ada bagian spesifik seperti detail komponen atau stack teknologi yang ingin ditambahkan?