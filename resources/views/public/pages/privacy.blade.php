<x-layouts.public title="Kebijakan Privasi &amp; Persetujuan" description="Kebijakan privasi, perlindungan data pribadi, dasar persetujuan layanan darah, dan masa retensi data pada {{ config('udd.name') }}.">
    <x-public.page-hero
        title="Kebijakan Privasi &amp; Persetujuan"
        eyebrow="Privasi &amp; Perlindungan Data"
        description="Komitmen {{ config('udd.name') }} dalam menjaga kerahasiaan data pendonor, pasien, rumah sakit, dan pegawai."
    />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public grid max-w-4xl gap-6">
            <article class="card grid gap-3 p-6 md:p-8">
                <h2 class="text-lg font-bold text-slate-900">1. Pemisahan Data Publik, Internal, dan Medis</h2>
                <p class="text-sm leading-relaxed text-slate-700">
                    Website publik hanya menayangkan ringkasan stok darah teragregasi per golongan/komponen, jadwal mobil unit resmi, pengumuman kebutuhan stok yang disetujui, serta informasi layanan. Identitas pendonor, rekam medis pasien, hasil uji laboratorium, dan dokumen klinis tidak pernah dipublikasikan.
                </p>
            </article>

            <article class="card grid gap-3 p-6 md:p-8">
                <h2 class="text-lg font-bold text-slate-900">2. Dasar Hukum &amp; Persetujuan Permintaan serta Komunikasi</h2>
                <p class="text-sm leading-relaxed text-slate-700">
                    Pengajuan permintaan darah melalui formulir publik mencatat waktu dan versi persetujuan aktif (versi <span class="font-mono font-semibold">{{ $consentVersion }}</span>). Data referensi rekam medis pasien, indikasi klinis, dan kontak pemohon disimpan terenkripsi serta hanya diakses petugas yang memiliki otorisasi khusus. Pemberitahuan WhatsApp/SMS kepada penerima hanya dilakukan setelah rumah sakit mengonfirmasi status penerimaan/penggunaan darah dan memiliki dasar persetujuan yang sah.
                </p>
            </article>

            <article class="card grid gap-3 p-6 md:p-8">
                <h2 class="text-lg font-bold text-slate-900">3. Penyimpanan Privat, Enkripsi, dan Audit</h2>
                <p class="text-sm leading-relaxed text-slate-700">
                    Dokumen pendukung, bukti serah terima, tanda tangan pejabat, dan berkas ekspor disimpan pada direktori privat non-publik yang hanya dapat diunduh melalui endpoint berotorisasi atau tautan bertanda tangan sementara. Setiap akses administratif, ekspor, perubahan konfigurasi, maupun unduhan cadangan tercatat dalam log audit append-only dengan penyamaran otomatis pada atribut sensitif.
                </p>
            </article>

            <article class="card grid gap-3 p-6 md:p-8">
                <h2 class="text-lg font-bold text-slate-900">4. Kebijakan Retensi &amp; Pemusnahan Data Sementara</h2>
                <p class="text-sm leading-relaxed text-slate-700">
                    Berkas ekspor laporan sementara dihapus otomatis setelah <strong>{{ $exportRetentionDays }} hari</strong>, sedangkan log audit sistem disimpan sesuai kebijakan retensi selama <strong>{{ $auditRetentionDays }} hari</strong> sebelum pembersihan terjadwal. Rekaman operasional pelayanan darah tetap disimpan mengikuti peraturan kesehatan dan ketatausahaan UDD PMI yang berlaku.
                </p>
            </article>

            <article class="card grid gap-3 p-6 md:p-8">
                <h2 class="text-lg font-bold text-slate-900">5. Kontak Resmi Perlindungan Data</h2>
                <p class="text-sm leading-relaxed text-slate-700">
                    Untuk pertanyaan privasi, koreksi data, atau pencabutan persetujuan komunikasi non-klinis, silakan menghubungi {{ config('udd.name') }} melalui
                    @if (config('udd.email'))
                        email <a href="mailto:{{ config('udd.email') }}" class="text-pmi-red font-semibold hover:underline">{{ config('udd.email') }}</a>
                    @endif
                    @if (config('udd.phone'))
                        atau telepon resmi {{ config('udd.phone') }}
                    @endif
                    pada halaman <a href="{{ route('public.contact') }}" class="text-pmi-red font-semibold hover:underline">Kontak Resmi</a>.
                </p>
            </article>
        </div>
    </section>
</x-layouts.public>
