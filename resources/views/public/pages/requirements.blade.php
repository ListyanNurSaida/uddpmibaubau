<x-layouts.public title="Syarat Donor Darah" description="Syarat umum dan persiapan donor darah di {{ config('udd.name') }}. Kelayakan donor ditentukan petugas setelah pemeriksaan.">
    <x-public.page-hero title="Syarat Donor Darah" eyebrow="Alur & Syarat Donor" description="Persiapan sebelum datang dan persyaratan umum pendonor." />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public grid gap-6 lg:grid-cols-2">
            <article class="card p-6 md:p-8">
                <h2 class="text-heading flex items-center gap-2 text-xl font-semibold">
                    <x-public.icon name="clipboard" class="text-pmi-red size-6" /> Persyaratan umum
                </h2>
                @if ($requirements !== [])
                    <ul class="mt-4 grid gap-2.5">
                        @foreach ($requirements as $item)
                            <li class="flex gap-3"><span class="bg-pmi-red mt-2 size-1.5 shrink-0 rounded-full"></span><span>{{ $item }}</span></li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-4 leading-relaxed">
                        Persyaratan rinci (usia, berat badan, hasil pemeriksaan, dan jarak antar-donor) mengikuti ketentuan dan SOP yang berlaku di {{ config('udd.name') }}.
                        Silakan datang atau hubungi petugas untuk informasi terkini.
                    </p>
                @endif
            </article>

            <article class="card p-6 md:p-8">
                <h2 class="text-heading flex items-center gap-2 text-xl font-semibold">
                    <x-public.icon name="coffee" class="text-pmi-red size-6" /> Persiapan sebelum donor
                </h2>
                <ul class="mt-4 grid gap-2.5">
                    @foreach ($preparation as $item)
                        <li class="flex gap-3"><span class="bg-pmi-red mt-2 size-1.5 shrink-0 rounded-full"></span><span>{{ $item }}</span></li>
                    @endforeach
                </ul>
            </article>

            <p class="flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-relaxed text-amber-900 lg:col-span-2">
                <x-public.icon name="info" class="mt-0.5 size-5 shrink-0" />
                Informasi di halaman ini bersifat umum. Keputusan layak atau tidaknya seseorang mendonorkan darah selalu ditetapkan oleh petugas setelah pemeriksaan dan wawancara kesehatan.
            </p>

            <div class="flex flex-wrap gap-3 lg:col-span-2">
                <a href="{{ route('public.schedules') }}" class="btn-primary"><x-public.icon name="calendar" class="size-4" /> LIHAT JADWAL DONOR</a>
                <a href="{{ route('home') }}#alur" class="btn border-divider text-heading border bg-white hover:bg-slate-50">Alur donor 4 langkah</a>
            </div>
        </div>
    </section>
</x-layouts.public>
