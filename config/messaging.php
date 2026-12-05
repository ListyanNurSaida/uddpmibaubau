<?php

use App\Services\Messaging\MockMessagingProvider;

/*
|--------------------------------------------------------------------------
| Komunikasi penerima (WhatsApp/SMS) — PRD 7.6
|--------------------------------------------------------------------------
|
| Provider dipasang per kanal melalui Pengaturan → Gateway WhatsApp/SMS.
| Belum ada provider produksi; driver `mock` hanya untuk uji dan tidak
| benar-benar mengirim pesan. Driver produksi ditambahkan setelah provider,
| biaya, dan kredensial resmi disetujui (PRD 3.9).
|
*/

return [

    'channels' => [
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
    ],

    /*
     * driver => kelas yang mengimplementasikan App\Contracts\Messaging\MessagingProvider.
     */
    'drivers' => [
        'mock' => MockMessagingProvider::class,
    ],

    // Driver mock ditolak di production kecuali diizinkan eksplisit.
    'allow_mock_in_production' => (bool) env('MESSAGING_ALLOW_MOCK_IN_PRODUCTION', false),

    // Percobaan otomatis per antrean (termasuk percobaan pertama) dan jeda antar percobaan (detik).
    'max_attempts' => 3,
    'backoff' => [60, 300],

    // Kirim ulang manual untuk pesan gagal.
    'manual_resend_limit' => 2,

    // SMS dibatasi agar biaya terkendali (1 segmen GSM = 160 karakter, multipart = 153).
    'sms_max_segments' => 3,

    /*
     * Placeholder yang boleh dipakai template. Sengaja tidak menyediakan
     * diagnosis, golongan darah, hasil pemeriksaan, atau identitas donor.
     */
    'placeholders' => [
        'nama_penerima' => 'Nama kontak penerima pesan',
        'rumah_sakit' => 'Nama rumah sakit yang merawat',
        'status_penggunaan' => 'Status sesuai konfirmasi RS (diterima/digunakan)',
        'tanggal_konfirmasi' => 'Tanggal konfirmasi rumah sakit',
        'nomor_permintaan' => 'Nomor permintaan darah',
        'nama_udd' => 'Nama UDD',
        'telepon_udd' => 'Telepon resmi UDD',
    ],

    /*
     * Istilah yang tidak boleh muncul di template (pencegah kebocoran data klinis/
     * identitas donor). Pemeriksaan sederhana tanpa membedakan huruf besar/kecil;
     * peninjau template tetap wajib membaca isi pesan.
     */
    'blocked_terms' => [
        'diagnosis', 'diagnosa', 'golongan darah', 'rhesus', 'hasil lab', 'hasil pemeriksaan', 'reaktif',
        'hiv', 'hepatitis', 'sifilis', 'malaria', 'pendonor', 'nama donor', 'identitas donor',
    ],

    // Status RS yang boleh diberitahukan (hanya dari konfirmasi RS, bukan asumsi petugas).
    'notifiable_hospital_statuses' => [
        'received' => 'diterima',
        'used' => 'digunakan',
    ],

    /*
     * Dasar komunikasi & metode verifikasi kontak. Sesuaikan dengan kebijakan
     * privasi UDD sebelum dipakai.
     */
    'legal_bases' => [
        'written_consent' => 'Persetujuan tertulis pasien/keluarga',
        'recorded_verbal_consent' => 'Persetujuan lisan yang dicatat petugas',
        'request_form_consent' => 'Persetujuan pada formulir permintaan darah',
    ],

    'verification_methods' => [
        'call_back' => 'Telepon balik ke nomor tersebut',
        'in_person' => 'Bertemu langsung dan mencocokkan identitas',
        'hospital_confirmed' => 'Dikonfirmasi oleh rumah sakit yang merawat',
    ],

    'template_statuses' => [
        'draft' => 'Draf',
        'pending' => 'Menunggu persetujuan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'archived' => 'Diarsipkan',
    ],

    'message_statuses' => [
        'queued' => 'Antre',
        'sending' => 'Mengirim',
        'sent' => 'Terkirim',
        'failed' => 'Gagal',
    ],

    'template_purposes' => [
        'usage_notification' => 'Pemberitahuan penggunaan darah',
    ],

];
