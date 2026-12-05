@php
    $about = config('udd.website.about') ?: (config('udd.footer_description') ?: 'Unit Donor Darah Palang Merah Indonesia '.config('udd.city').' melayani pengambilan, pengolahan, penyimpanan, dan penyaluran darah bagi rumah sakit serta masyarakat.');
    $mission = array_values(array_filter((array) config('udd.website.mission')));
@endphp

<x-layouts.public title="Profil" description="Profil {{ config('udd.name') }}: tugas, visi, dan misi pelayanan darah di {{ config('udd.city') }}.">
    <x-public.page-hero title="Profil" eyebrow="Tentang Kami" :description="config('udd.name')" />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public grid gap-8 lg:grid-cols-[1fr_360px]">
            <div class="card grid content-start gap-6 p-6 md:p-8">
                <div>
                    <h2 class="section-title">{{ config('udd.name') }}</h2>
                    <div class="mt-4 space-y-3 leading-relaxed">
                        @foreach (preg_split('/\R{2,}/', trim($about)) as $paragraph)
                            <p>{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                    </div>
                </div>

                @if (config('udd.website.vision'))
                    <div>
                        <h3 class="text-heading text-lg font-semibold">Visi</h3>
                        <p class="mt-2 leading-relaxed">{{ config('udd.website.vision') }}</p>
                    </div>
                @endif

                @if ($mission !== [])
                    <div>
                        <h3 class="text-heading text-lg font-semibold">Misi</h3>
                        <ol class="mt-2 grid list-decimal gap-1.5 pl-5 leading-relaxed">
                            @foreach ($mission as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ol>
                    </div>
                @endif
            </div>

            <aside class="grid content-start gap-4">
                <a href="{{ route('public.services') }}" class="card hover:shadow-float flex items-center gap-4 p-5 transition-all duration-200 hover:-translate-y-0.5">
                    <span class="bg-pmi-tint text-pmi-red flex size-12 shrink-0 items-center justify-center rounded-xl"><x-public.icon name="heart-pulse" class="size-6" /></span>
                    <span><span class="text-heading block font-semibold">Layanan kami</span><span class="text-sm">Donor, mobil unit, dan permintaan darah</span></span>
                </a>
                <a href="{{ route('public.contact') }}" class="card hover:shadow-float flex items-center gap-4 p-5 transition-all duration-200 hover:-translate-y-0.5">
                    <span class="bg-pmi-tint text-pmi-red flex size-12 shrink-0 items-center justify-center rounded-xl"><x-public.icon name="map-pin" class="size-6" /></span>
                    <span><span class="text-heading block font-semibold">Lokasi &amp; kontak</span><span class="text-sm">{{ config('udd.address') ?: config('udd.city') }}</span></span>
                </a>
            </aside>
        </div>
    </section>
</x-layouts.public>
