<?php

/*
|--------------------------------------------------------------------------
| Modul pendonor & pengambilan darah
|--------------------------------------------------------------------------
|
| Hanya berisi daftar pilihan administratif. Aturan kelayakan, interval
| donor, dan ambang pemeriksaan TIDAK ditetapkan di sini: pertanyaan dan
| ambang "perlu perhatian" diisi admin pada Pengaturan Skrining sesuai SOP,
| dan keputusan kelayakan selalu ditetapkan petugas.
|
*/

return [

    /*
     * Format penomoran. Token: {YYYY} {YY} {MM} {DD} {SEQ:n}.
     * Urutan direset sesuai token tanggal terkecil pada format.
     * Format nomor kantong WAJIB dikonfirmasi dengan SOP/standar pelabelan
     * yang berlaku (mis. ISBT 128 bila diadopsi) sebelum produksi.
     */
    'numbering' => [
        'donor' => env('DONOR_NUMBER_FORMAT', 'PD{YY}{SEQ:6}'),
        'donation' => env('DONATION_NUMBER_FORMAT', 'DN{YY}{MM}{DD}{SEQ:4}'),
        'bag' => env('BAG_NUMBER_FORMAT', 'KB{YY}{SEQ:7}'),
        'request' => env('BLOOD_REQUEST_NUMBER_FORMAT', 'PMT{YY}{MM}{SEQ:4}'),
        'dispatch' => env('DISPATCH_NUMBER_FORMAT', 'SJ{YY}{MM}{SEQ:4}'),
    ],

    /*
     * Pengambilan darah harus memakai skrining "layak" pada hari yang sama
     * (satu kunjungan). Nilai > 0 memperbolehkan selisih hari.
     */
    'screening_valid_days' => (int) env('DONOR_SCREENING_VALID_DAYS', 0),

    'categories' => [
        'voluntary' => 'Donor Sukarela',
        'replacement' => 'Donor Pengganti',
    ],

    'identity_types' => [
        'nik' => 'NIK (KTP)',
        'passport' => 'Paspor',
        'sim' => 'SIM',
        'other' => 'Lainnya',
    ],

    'eligibility' => [
        'unknown' => 'Belum diskrining',
        'eligible' => 'Layak',
        'temporarily_deferred' => 'Penangguhan sementara',
        'permanently_deferred' => 'Tidak layak',
    ],

    'decisions' => [
        'eligible' => 'Layak donor',
        'temporarily_deferred' => 'Penangguhan sementara',
        'permanently_deferred' => 'Tidak layak',
    ],

    'location_types' => [
        'in_house' => 'Gedung UDD',
        'mobile_unit' => 'Mobil unit / kegiatan luar',
        'hospital' => 'Rumah sakit',
    ],

    'donation_statuses' => [
        'completed' => 'Selesai',
        'incomplete' => 'Tidak tuntas',
        'voided' => 'Dibatalkan',
    ],

    'reaction_onsets' => [
        'during' => 'Saat pengambilan',
        'after' => 'Setelah pengambilan',
        'delayed' => 'Tertunda (setelah meninggalkan UDD)',
    ],

    'reaction_severities' => [
        'mild' => 'Ringan',
        'moderate' => 'Sedang',
        'severe' => 'Berat',
    ],

    'reaction_outcomes' => [
        'resolved' => 'Pulih',
        'observed' => 'Masih diobservasi',
        'referred' => 'Dirujuk',
    ],

    'screening_sections' => [
        'anamnesis' => 'Anamnesis (wawancara)',
        'physical' => 'Pemeriksaan fisik',
        'consent' => 'Persetujuan',
    ],

    'answer_types' => [
        'yes_no' => 'Ya/Tidak',
        'number' => 'Angka',
        'text' => 'Teks',
        'select' => 'Pilihan',
    ],

];
