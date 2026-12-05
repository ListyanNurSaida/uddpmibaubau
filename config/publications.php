<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Penomoran & batasan dimensi Studio Publikasi (Task 14, PRD 13)
    |--------------------------------------------------------------------------
    */

    'numbering' => [
        'publication' => 'PUB-{YYYY}-{SEQ:4}',
    ],

    'dimensions' => [
        'min_px' => 320,
        'max_px' => 4096,
        'min_ratio' => 0.25,
        'max_ratio' => 4.0,
    ],

    'media' => [
        'disk' => 'local',
        'max_kb' => 4096,
        'mimes' => 'jpg,jpeg,png,webp',
    ],

    'export' => [
        'jpg_quality' => 92,
        'png_compression' => 6,
    ],

    'default_preset' => 'instagram_square',

    'categories' => [
        'blood_stock' => 'Stok Darah',
        'stock_need' => 'Kebutuhan Stok',
        'donor_schedule' => 'Jadwal Donor',
        'activity' => 'Dokumentasi Kegiatan',
        'greeting' => 'Ucapan & Hari Besar',
        'education' => 'Edukasi Donor Darah',
        'announcement' => 'Pengumuman Resmi',
    ],

    'statuses' => [
        'draft' => 'Draf',
        'in_review' => 'Menunggu Persetujuan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'archived' => 'Arsip',
    ],

    /*
    |--------------------------------------------------------------------------
    | Preset ukuran kanvas platform (dapat diperbarui tanpa ubah kode editor)
    |--------------------------------------------------------------------------
    */

    'presets' => [
        'instagram_square' => [
            'label' => 'Instagram Feed (1:1)',
            'platform' => 'Instagram',
            'width_px' => 1080,
            'height_px' => 1080,
            'aspect_ratio' => '1:1',
            'safe_area' => ['top' => 80, 'right' => 80, 'bottom' => 80, 'left' => 80],
        ],
        'instagram_portrait' => [
            'label' => 'Instagram Portrait (4:5)',
            'platform' => 'Instagram',
            'width_px' => 1080,
            'height_px' => 1350,
            'aspect_ratio' => '4:5',
            'safe_area' => ['top' => 90, 'right' => 72, 'bottom' => 90, 'left' => 72],
        ],
        'instagram_story' => [
            'label' => 'Instagram Story / Reels (9:16)',
            'platform' => 'Instagram',
            'width_px' => 1080,
            'height_px' => 1920,
            'aspect_ratio' => '9:16',
            'safe_area' => ['top' => 250, 'right' => 64, 'bottom' => 280, 'left' => 64],
        ],
        'facebook_post' => [
            'label' => 'Facebook Post (1.91:1)',
            'platform' => 'Facebook',
            'width_px' => 1200,
            'height_px' => 630,
            'aspect_ratio' => '1.91:1',
            'safe_area' => ['top' => 48, 'right' => 48, 'bottom' => 48, 'left' => 48],
        ],
        'facebook_square' => [
            'label' => 'Facebook Square (1:1)',
            'platform' => 'Facebook',
            'width_px' => 1080,
            'height_px' => 1080,
            'aspect_ratio' => '1:1',
            'safe_area' => ['top' => 72, 'right' => 72, 'bottom' => 72, 'left' => 72],
        ],
        'tiktok_vertical' => [
            'label' => 'TikTok (9:16)',
            'platform' => 'TikTok',
            'width_px' => 1080,
            'height_px' => 1920,
            'aspect_ratio' => '9:16',
            'safe_area' => ['top' => 180, 'right' => 140, 'bottom' => 320, 'left' => 64],
        ],
        'a4_portrait' => [
            'label' => 'A4 Portrait (Cetak/PDF)',
            'platform' => 'Cetak A4',
            'width_px' => 1240,
            'height_px' => 1754,
            'aspect_ratio' => '1:1.41',
            'safe_area' => ['top' => 70, 'right' => 70, 'bottom' => 70, 'left' => 70],
        ],
        'a4_landscape' => [
            'label' => 'A4 Landscape (Cetak/PDF)',
            'platform' => 'Cetak A4',
            'width_px' => 1754,
            'height_px' => 1240,
            'aspect_ratio' => '1.41:1',
            'safe_area' => ['top' => 70, 'right' => 70, 'bottom' => 70, 'left' => 70],
        ],
        'custom' => [
            'label' => 'Ukuran Kustom (px)',
            'platform' => 'Kustom',
            'width_px' => 1080,
            'height_px' => 1080,
            'aspect_ratio' => 'Kustom',
            'safe_area' => ['top' => 64, 'right' => 64, 'bottom' => 64, 'left' => 64],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Template resmi UDD PMI yang telah disetujui identitas visualnya
    |--------------------------------------------------------------------------
    */

    'official_templates' => [
        'pmi_stock_update' => [
            'name' => 'Info Stok Darah Resmi PMI',
            'category' => 'blood_stock',
            'preset_key' => 'instagram_portrait',
            'description' => 'Menampilkan agregat stok darah tervalidasi per golongan (A, B, AB, O) lengkap dengan waktu pembaruan dan QR tautan.',
            'design_data' => [
                'theme' => 'pmi_light',
                'background_color' => '#F8FAFC',
                'header_color' => '#0F172A',
                'accent_color' => '#C8102E',
                'text_color' => '#0F172A',
                'eyebrow' => 'INFORMASI STOK DARAH RESMI',
                'headline' => 'Ketersediaan Darah UDD PMI',
                'subheadline' => 'Data agregat kantong tervalidasi siap salur',
                'body_text' => 'Setetes darah Anda sangat berarti bagi keselamatan sesama. Cek ketersediaan dan jadwal donor melalui portal resmi kami.',
                'cta_text' => 'Donor Sekarang · Hubungi UDD PMI',
                'show_logo' => true,
                'show_udd_footer' => true,
                'include_stock_widget' => true,
                'include_qr' => true,
                'qr_label' => 'Cek Stok & Jadwal',
                'qr_target' => 'stock',
                'elements' => [
                    [
                        'id' => 'badge-1',
                        'type' => 'badge',
                        'text' => 'STOK TERVALIDASI',
                        'x_pct' => 8,
                        'y_pct' => 16,
                        'w_pct' => 36,
                        'h_pct' => 5,
                        'bg_color' => '#FEE2E2',
                        'color' => '#991B1B',
                        'font_size' => 22,
                        'align' => 'center',
                    ],
                ],
            ],
        ],
        'pmi_urgent_need' => [
            'name' => 'Ajakan Kebutuhan Stok Darah',
            'category' => 'stock_need',
            'preset_key' => 'instagram_square',
            'description' => 'Desain bernuansa merah PMI untuk mengabarkan kebutuhan stok golongan darah tertentu secara profesional.',
            'design_data' => [
                'theme' => 'pmi_red',
                'background_color' => '#FFFFFF',
                'header_color' => '#C8102E',
                'accent_color' => '#C8102E',
                'text_color' => '#1E293B',
                'eyebrow' => 'PANGGILAN KEMANUSIAAN',
                'headline' => 'Dibutuhkan Pendonor Darah Sukarela',
                'subheadline' => 'Ayo bantu penuhi ketersediaan stok darah bagi pasien yang membutuhkan',
                'body_text' => 'Silakan datang ke UDD PMI pada jam pelayanan atau kunjungi jadwal mobil unit terdekat dalam kondisi sehat.',
                'cta_text' => 'Siap Donor Hari Ini',
                'show_logo' => true,
                'show_udd_footer' => true,
                'include_stock_widget' => true,
                'include_qr' => true,
                'qr_label' => 'Syarat & Jadwal',
                'qr_target' => 'schedules',
                'elements' => [],
            ],
        ],
        'pmi_donor_schedule' => [
            'name' => 'Jadwal Donor & Mobil Unit',
            'category' => 'donor_schedule',
            'preset_key' => 'instagram_story',
            'description' => 'Format vertikal 9:16 untuk Story/Reels dan TikTok dengan zona aman platform.',
            'design_data' => [
                'theme' => 'navy_dark',
                'background_color' => '#0F172A',
                'header_color' => '#C8102E',
                'accent_color' => '#EF4444',
                'text_color' => '#F8FAFC',
                'eyebrow' => 'JADWAL MOBIL UNIT',
                'headline' => 'Ayo Donor Darah Terdekat',
                'subheadline' => 'Catat tanggal, waktu, dan lokasi pelayanan donor darah sukarela',
                'body_text' => 'Membawa kartu identitas dan dalam keadaan fit. Waktu pelayanan mengikuti jadwal resmi UDD PMI.',
                'cta_text' => 'Scan QR untuk Jadwal Lengkap',
                'show_logo' => true,
                'show_udd_footer' => true,
                'include_stock_widget' => false,
                'include_qr' => true,
                'qr_label' => 'Jadwal Donor',
                'qr_target' => 'schedules',
                'elements' => [],
            ],
        ],
        'pmi_education_a4' => [
            'name' => 'Poster Edukasi & Pengumuman (A4)',
            'category' => 'education',
            'preset_key' => 'a4_portrait',
            'description' => 'Poster cetak/PDF ukuran A4 dengan tata letak bersih dan footer kontak resmi UDD.',
            'design_data' => [
                'theme' => 'pmi_light',
                'background_color' => '#FFFFFF',
                'header_color' => '#C8102E',
                'accent_color' => '#0F172A',
                'text_color' => '#1E293B',
                'eyebrow' => 'EDUKASI & INFORMASI PUBLIK',
                'headline' => 'Manfaat & Persiapan Donor Darah',
                'subheadline' => 'Aman, sehat, dan menolong nyawa sesama',
                'body_text' => "1. Istirahat cukup minimal 5 jam sebelum donor.\n2. Konsumsi makanan bergizi dan air putih yang cukup.\n3. Bawa kartu identitas resmi saat mendaftar.",
                'cta_text' => 'Informasi Layanan UDD PMI',
                'show_logo' => true,
                'show_udd_footer' => true,
                'include_stock_widget' => false,
                'include_qr' => true,
                'qr_label' => 'Syarat Donor',
                'qr_target' => 'requirements',
                'elements' => [],
            ],
        ],
    ],

];
