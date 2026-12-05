@php
    use App\Support\Format;

    $heroImage = config('udd.hero_image_path');
    $mapQuery = trim(collect([config('udd.map_query'), config('udd.city')])->filter()->unique()->implode(', '));
    $mapsUrl = 'https://www.google.com/maps/search/?api=1&query='.urlencode($mapQuery);

    $stockUpdatedLabel = null;
    if ($stock->updatedAt) {
        $stockUpdatedLabel = $stock->updatedAt->isToday()
            ? 'Hari ini, '.Format::time($stock->updatedAt).' '.Format::timezoneAbbreviation()
            : Format::dateTime($stock->updatedAt);
    }

    $whatsapp = preg_replace('/[^0-9]/', '', (string) config('udd.whatsapp'));
    $inviteHref = match (true) {
        $whatsapp !== '' => 'https://wa.me/'.$whatsapp.'?text='.rawurlencode('Halo '.config('udd.name').', kami ingin mengundang Mobil Unit Donor Darah.'),
        filled(config('udd.email')) => 'mailto:'.config('udd.email').'?subject='.rawurlencode('Undangan Mobil Unit Donor Darah'),
        default => '#kontak',
    };
@endphp

<x-layouts.public>
    @if (config('udd.seo.banner_enabled') && filled(config('udd.seo.banner_text')))
        <div class="bg-red-700 px-4 py-2 text-center text-xs font-medium text-white md:text-sm">
            <div class="container-public flex flex-wrap items-center justify-center gap-2">
                <span>{{ config('udd.seo.banner_text') }}</span>
                @if (filled(config('udd.seo.banner_url')))
                    <a href="{{ config('udd.seo.banner_url') }}" class="underline hover:text-red-100">Selengkapnya &rarr;</a>
                @endif
            </div>
        </div>
    @endif

    {{-- HERO --}}
    <section id="beranda" class="relative isolate flex min-h-[600px] items-center overflow-hidden pt-24 pb-36 md:min-h-[680px] md:pb-44 lg:min-h-[660px]">
        @if ($heroImage)
            <img src="{{ asset($heroImage) }}" alt="Kegiatan donor darah {{ config('udd.name') }}" class="absolute inset-0 -z-20 size-full object-cover" fetchpriority="high" decoding="async">
        @else
            <div class="hero-fallback absolute inset-0 -z-20" aria-hidden="true"></div>
        @endif
        <div class="hero-overlay absolute inset-0 -z-10" aria-hidden="true"></div>

        <div class="container-public">
            <div class="flex flex-col items-start justify-between gap-10 lg:flex-row lg:items-center">
                <div class="max-w-[580px]">
                    <p class="mb-4 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium tracking-wider text-white uppercase backdrop-blur-sm">
                        <span class="bg-pmi-red size-2 rounded-full"></span>
                        {{ config('udd.name') }}
                    </p>
                    <h1 class="text-[32px] leading-[1.2] font-bold tracking-[-0.02em] text-white uppercase md:text-5xl">
                        Donor Darah: <span class="text-red-300">Pahlawan</span> {{ config('udd.city') }}
                    </h1>
                    <p class="mt-5 text-base leading-relaxed text-slate-200 md:text-lg">
                        Setetes Darah Anda, Harapan Bagi Sesama. Selamatkan Nyawa Bersama {{ config('udd.name') }}.
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="#jadwal" class="btn-primary">
                            <x-public.icon name="calendar" class="size-4" />
                            JADWAL DONOR
                        </a>
                        <a href="#stok" class="btn-outline-light">Cek Stok Darah</a>
                    </div>
                </div>

                <div class="bg-navy/90 relative isolate mx-auto flex size-[330px] shrink-0 flex-col items-center justify-center overflow-hidden rounded-full border border-white/15 p-8 text-center shadow-2xl backdrop-blur-sm sm:size-[360px] sm:p-10 lg:mx-0 lg:size-[380px]">
                    <div class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_75%_25%,rgba(211,47,47,0.55),transparent_55%),radial-gradient(circle_at_15%_85%,rgba(183,28,28,0.38),transparent_50%)]" aria-hidden="true"></div>
                    <span class="inline-flex size-10 items-center justify-center rounded-xl bg-white/10 text-white">
                        <x-public.icon name="truck" class="size-5" />
                    </span>
                    <h2 class="mt-3 text-lg leading-snug font-bold text-white sm:text-xl">
                        Undang Mobil Unit<br>Donor Darah ke Instansi Anda
                    </h2>
                    <p class="mt-2.5 max-w-[260px] text-xs leading-relaxed text-slate-200 sm:text-[13px]">
                        Kantor, sekolah, kampus, rumah ibadah, dan komunitas di {{ config('udd.city') }} dapat bekerja sama menyelenggarakan kegiatan donor darah sukarela bersama kami.
                    </p>
                    <a href="{{ $inviteHref }}" @if (str_starts_with($inviteHref, 'http')) target="_blank" rel="noopener" @endif class="btn-primary mt-4 px-5 py-2.5 text-xs">
                        Ajukan Kerja Sama
                        <x-public.icon name="arrow-right" class="size-3.5" />
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- QUICK ACCESS: kartu menumpuk di batas bawah hero --}}
    <section class="relative z-10 -mt-20 md:-mt-28" aria-label="Akses cepat informasi">
        <div class="container-public grid gap-6 lg:grid-cols-12">
            {{-- Card 1: Peta lokasi --}}
            <article id="lokasi" class="card shadow-float flex flex-col overflow-hidden lg:col-span-4">
                <div class="relative h-64 bg-slate-100 lg:h-auto lg:flex-1">
                    <iframe
                        title="Peta lokasi {{ config('udd.name') }}"
                        class="absolute inset-0 size-full border-0"
                        data-map-frame
                        data-query="{{ $mapQuery }}"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        allowfullscreen
                    ></iframe>
                    <noscript>
                        <a href="{{ $mapsUrl }}" class="text-pmi-red absolute inset-0 flex items-center justify-center text-sm font-semibold">Lihat peta di Google Maps</a>
                    </noscript>
                    <div class="absolute top-3 left-3 inline-flex rounded-lg bg-white p-1 text-xs font-semibold shadow-md" role="group" aria-label="Jenis peta">
                        <button type="button" class="aria-pressed:bg-pmi-red rounded-md px-3 py-1.5 transition-all duration-200 aria-pressed:text-white" data-map-type="m" aria-pressed="true">Peta</button>
                        <button type="button" class="aria-pressed:bg-pmi-red rounded-md px-3 py-1.5 transition-all duration-200 aria-pressed:text-white" data-map-type="k" aria-pressed="false">Satelit</button>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3 p-5">
                    <div class="min-w-0">
                        <h2 class="text-lg leading-snug font-semibold">Lokasi UDD &amp; Mobil Unit</h2>
                        <p class="truncate text-sm">{{ config('udd.address') ?: config('udd.city') }}</p>
                    </div>
                    <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="text-pmi-red hover:bg-pmi-tint inline-flex shrink-0 items-center gap-1 rounded-full border border-red-200 px-3 py-2 text-xs font-semibold transition-all duration-200">
                        Buka di Google Maps
                        <x-public.icon name="external" class="size-3.5" />
                    </a>
                </div>
            </article>

            {{-- Card 2: Jadwal donor --}}
            <article id="jadwal" class="card shadow-float flex flex-col p-6 lg:col-span-4">
                <div class="mb-5 flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        @if (count($schedules) > 0)
                            <img src="{{ asset('images/icon-24-jam.svg') }}" alt="Layanan Donor 24 Jam" class="size-10 shrink-0 object-contain" />
                        @endif
                        <div>
                            <h2 class="text-lg leading-snug font-semibold md:text-xl">Jadwal Donor {{ config('udd.city') }}</h2>
                            @if (collect($schedules)->contains('isSample', true))
                                <span class="badge-sample mt-1 inline-block">Data contoh</span>
                            @endif
                        </div>
                    </div>
                    @if (count($schedules) > 0)
                        <a href="{{ route('public.schedules') }}" class="text-pmi-red hover:text-pmi-red-hover inline-flex shrink-0 items-center gap-1 text-sm font-semibold">
                            Lihat Semua <x-public.icon name="arrow-right" class="size-4" />
                        </a>
                    @endif
                </div>

                @forelse ($schedules as $schedule)
                    <div class="not-last:mb-3">@include('public.partials.schedule-item', ['schedule' => $schedule])</div>
                @empty
                    <div class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 p-6 text-center">
                        <img src="{{ asset('images/icon-24-jam.svg') }}" alt="Layanan Donor 24 Jam" class="size-24 object-contain" />
                        <p class="text-heading mt-3 font-semibold">Belum ada jadwal terdekat</p>
                        <p class="mt-1 text-sm">Jadwal donor dan mobil unit akan tampil di sini setelah dipublikasikan petugas. Donor juga dapat dilakukan langsung di kantor UDD.</p>
                    </div>
                @endforelse
            </article>

            {{-- Card 3: Stok darah --}}
            <article id="stok" class="card shadow-float flex flex-col p-6 lg:col-span-4">
                <div class="mb-5 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg leading-snug font-semibold md:text-xl">Stok Darah Terkini</h2>
                        @if ($stockUpdatedLabel)
                            <p class="mt-1 flex items-center gap-1.5 text-xs font-medium">
                                <span class="bg-stock-safe size-2 animate-pulse rounded-full"></span>
                                Update: {{ $stockUpdatedLabel }}
                            </p>
                        @endif
                    </div>
                    @if ($stock->isSample)
                        <span class="badge-sample">Data contoh</span>
                    @endif
                </div>

                @if ($stock->isEmpty())
                    <div class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 p-6 text-center">
                        <x-public.icon name="droplet" class="size-10 text-slate-300" />
                        <p class="text-heading mt-3 font-semibold">Data stok belum tersedia</p>
                        <p class="mt-1 text-sm">Informasi stok tervalidasi sedang disiapkan. Untuk kebutuhan mendesak, hubungi petugas UDD.</p>
                    </div>
                @else
                    <ul class="grid grid-cols-2 gap-3">
                        @foreach ($stock->groups as $group)
                            <li class="relative">
                                <button type="button" class="stock-tile group flex w-full flex-col items-center rounded-2xl px-3 py-4 text-center transition-all duration-200 ease-in-out hover:-translate-y-0.5 hover:shadow-card" data-level="{{ $group->level->value }}" data-stock-toggle aria-expanded="false" aria-label="Golongan darah {{ $group->bloodGroup }}: {{ $group->totalBags }} kantong, status {{ $group->level->label() }}">
                                    <span class="text-4xl leading-none font-bold">{{ $group->bloodGroup }}</span>
                                    <span class="text-heading mt-2 text-sm font-semibold">{{ Format::number($group->totalBags) }} Kantong</span>
                                    <span class="mt-1 inline-flex items-center gap-1 text-xs font-semibold">
                                        <span class="size-1.5 rounded-full bg-current"></span>{{ $group->level->label() }}
                                    </span>

                                    @if ($group->components !== [])
                                        <span class="text-body pointer-events-none absolute inset-x-1 bottom-full z-20 mb-2 hidden rounded-xl bg-white p-3 text-left text-xs shadow-float group-hover:block group-focus-visible:block group-aria-expanded:block">
                                            <span class="text-heading mb-1 block font-semibold">Komponen {{ $group->bloodGroup }}</span>
                                            @foreach ($group->components as $component => $bags)
                                                <span class="flex justify-between gap-2"><span>{{ $component }}</span><span class="text-heading font-semibold">{{ Format::number($bags) }}</span></span>
                                            @endforeach
                                        </span>
                                    @endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <p class="mt-4 flex gap-2 text-xs leading-relaxed text-slate-500">
                    <x-public.icon name="info" class="mt-0.5 size-4 shrink-0" />
                    Ketersediaan dapat berubah sewaktu-waktu. Konfirmasi akhir dilakukan oleh petugas UDD.
                </p>
                <a href="{{ route('public.stock') }}" class="text-pmi-red mt-3 inline-flex items-center gap-1.5 text-sm font-semibold hover:underline">
                    Detail stok per komponen
                    <x-public.icon name="arrow-right" class="size-4" />
                </a>
            </article>
        </div>
    </section>

    {{-- MANFAAT DONOR DARAH --}}
    @php
        $benefits = [
            [
                'icon' => 'heart-ecg-check',
                'title' => 'Menjaga kesehatan jantung',
                'text' => 'Donor darah rutin membantu sirkulasi dan kesehatan jantung secara keseluruhan.',
            ],
            [
                'icon' => 'droplet-circulation',
                'title' => 'Melancarkan sirkulasi darah',
                'text' => 'Memperlancar aliran darah dan menstabilkan zat besi di dalam tubuh.',
            ],
            [
                'icon' => 'smile-pmi',
                'title' => 'Membantu menurunkan risiko penyakit',
                'text' => 'Dapat membantu mendeteksi masalah kesehatan dini dan mengurangi risiko penyakit tertentu.',
            ],
            [
                'icon' => 'shield-pmi-check',
                'title' => 'Membantu sesama, menyelamatkan nyawa',
                'text' => 'Setiap tetes darah Anda sangat berharga bagi pasien yang membutuhkan.',
            ],
        ];
    @endphp
    <section id="manfaat" aria-label="Manfaat Donor Darah" class="border-divider border-t bg-white py-16 md:py-20">
        <div class="container-public">
            <div class="relative rounded-3xl border border-red-200/80 bg-[#FDF2F2] px-6 pt-12 pb-8 shadow-sm md:px-10 md:pt-14 md:pb-10">
                <div class="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2">
                    <h2 class="bg-pmi-red inline-flex items-center rounded-full px-7 py-2.5 text-center text-xs font-bold tracking-wider whitespace-nowrap text-white uppercase shadow-md md:text-sm">
                        Manfaat Donor Darah
                    </h2>
                </div>

                <div class="grid grid-cols-1 divide-y divide-red-200/70 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x lg:divide-y-0 lg:divide-red-200/70">
                    @foreach ($benefits as $benefit)
                        <article class="flex flex-col items-center px-5 py-6 text-center lg:py-2">
                            @include('public.partials.benefit-icon', ['type' => $benefit['icon']])
                            <h3 class="text-heading mt-4 text-base leading-snug font-bold">{{ $benefit['title'] }}</h3>
                            <p class="mt-2 text-xs leading-relaxed text-slate-600 md:text-sm">{{ $benefit['text'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    @include('public.partials.stock-announcements', ['stockAnnouncements' => $stockAnnouncements ?? collect()])

    {{-- BERITA --}}
    <section id="berita" class="border-divider border-t bg-surface py-16 md:py-20">
        <div class="container-public">
            <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                <div class="max-w-2xl">
                    <p class="text-pmi-red text-sm font-semibold tracking-wider uppercase">Berita &amp; Dokumentasi</p>
                    <h2 class="section-title mt-2">Kegiatan {{ config('udd.name') }}</h2>
                </div>
                <div class="flex items-center gap-3 self-start md:self-auto">
                    @if (collect($news)->contains('isSample', true))
                        <span class="badge-sample">Data contoh</span>
                    @endif
                    <a href="{{ route('public.news') }}" class="text-pmi-red hover:text-pmi-red-hover inline-flex items-center gap-1 text-sm font-semibold">
                        Semua berita <x-public.icon name="arrow-right" class="size-4" />
                    </a>
                </div>
            </div>

            @if (count($news) > 0)
                <div class="mt-10 grid gap-6 md:grid-cols-3">
                    @foreach ($news as $item)
                        @include('public.partials.news-card', ['item' => $item])
                    @endforeach
                </div>
            @else
                <div class="mt-10 flex flex-col items-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                    <x-public.icon name="newspaper" class="size-12 text-slate-300" />
                    <p class="text-heading mt-4 font-semibold">Belum ada berita yang dipublikasikan</p>
                    <p class="mt-1 max-w-md text-sm">Dokumentasi kegiatan donor darah akan tampil di sini setelah disetujui untuk publikasi.</p>
                </div>
            @endif
        </div>
    </section>
</x-layouts.public>
