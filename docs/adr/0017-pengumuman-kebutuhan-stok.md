# ADR-0017: Pengumuman Kebutuhan Stok Darah

- **Status:** Diterima
- **Tanggal:** 2026-11-30
- **Task Terkait:** Bagian 17 (`docs/task.md`)

## Konteks

PMI UDD memerlukan sarana resmi untuk menginformasikan kebutuhan peningkatan stok golongan atau komponen darah tertentu ke masyarakat secara profesional, transparan, dan terkoordinasi dengan jadwal donor serta Studio Publikasi, tanpa menggunakan bahasa yang bernada memohon/menekan dan tanpa menayangkan informasi usang saat masa tayang berakhir atau stok sudah kembali terpenuhi.

## Keputusan

1. **Entitas & Workflow Pengumuman (`StockAnnouncement` & `StockAnnouncementEvent`):**
   - Menyimpan pengumuman beserta target `blood_groups`, `component_type_ids`, `target_bags`, jadwal tayang (`starts_at`, `ends_at`), `location`, ajakan donor sukarela, jadwal terkait, serta kontak resmi UDD (`official_contact_*`).
   - Draf harus melalui pengajuan (`pending_approval`) dan persetujuan pejabat berwenang dengan pemeriksaan *four-eyes* (pengaju tidak dapat menyetujui pengajuannya sendiri kecuali Super Administrator) sebelum berstatus `approved`.
2. **Validasi Gaya Bahasa Profesional:**
   - `StockAnnouncementService::validateTone()` memeriksa frasa bernada memohon atau menekan (konfigurabel di `config('stock.announcements.blocked_coercive_terms')`) dan menyediakan preset judul resmi PMI di form.
3. **Integrasi Landing Page & Studio Publikasi:**
   - `HomeController` dan `PublicPageController::stock()` menayangkan hanya pengumuman `approved` yang berada dalam rentang tayang (`publishedWindow()`).
   - `PublicationController` menerima parameter `announcement_id` pada `publications.create` untuk mengisi otomatis kanvas poster `stock_need` di Studio Publikasi, serta menampilkan daftar pengumuman aktif pada indeks Studio Publikasi.
4. **Kedaluwarsa Otomatis & Tinjauan Pemenuhan (`stock:expire-announcements`):**
   - Command `stock:expire-announcements` (dijadwalkan tiap 15 menit di `routes/console.php` dan dipicu saat pemuatan publik/internal) menonaktifkan otomatis (`expired`) pengumuman yang melewati `ends_at`.
   - Evaluasi `evaluateFulfillment()` membandingkan jumlah kantong rilis terhadap `target_bags` (atau `StockThreshold::low_below`): bila terpenuhi, pengumuman otomatis ditandai `needs_review` untuk ditinjau (`keep` / `archive`) atau langsung diarsipkan bila opsi `auto_deactivate_when_fulfilled` diaktifkan.

## Konsekuensi

- Pengumuman publik terjaga kualitas redaksi, validitas waktu tayang, dan relevansinya terhadap kondisi stok rilis terkini.
- Tim humas/publikasi dapat langsung membuat materi poster media sosial yang konsisten dengan pengumuman aktif tanpa input ulang konten.
