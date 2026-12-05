@php
    $icons = ['droplet', 'truck', 'stethoscope', 'clipboard', 'heart-pulse'];
@endphp

<x-layouts.public title="Layanan" description="Layanan {{ config('udd.name') }}: donor darah sukarela, mobil unit, pengolahan darah, dan pelayanan permintaan darah rumah sakit.">
    <x-public.page-hero title="Layanan" eyebrow="Pelayanan Darah" description="Pelayanan yang tersedia di {{ config('udd.name') }}." />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public">
            <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($services as $index => $service)
                    <li class="card flex flex-col p-6">
                        <span class="bg-pmi-tint text-pmi-red flex size-12 items-center justify-center rounded-xl">
                            <x-public.icon :name="$icons[$index % count($icons)]" class="size-6" />
                        </span>
                        <h2 class="mt-5 text-lg leading-snug font-semibold">{{ $service['title'] ?? '' }}</h2>
                        @if (! empty($service['description']))
                            <p class="mt-2 text-sm leading-relaxed">{{ $service['description'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="mt-10 grid gap-4 md:grid-cols-2">
                <a href="{{ route('public.blood-request.create') }}" class="card hover:shadow-float flex items-center justify-between gap-4 p-6 transition-all duration-200 hover:-translate-y-0.5">
                    <span>
                        <span class="text-heading block text-lg font-semibold">Ajukan permintaan darah</span>
                        <span class="text-sm">Untuk keluarga pasien atau rumah sakit tanpa akun portal.</span>
                    </span>
                    <x-public.icon name="arrow-right" class="text-pmi-red size-5 shrink-0" />
                </a>
                <a href="{{ route('public.schedules') }}" class="card hover:shadow-float flex items-center justify-between gap-4 p-6 transition-all duration-200 hover:-translate-y-0.5">
                    <span>
                        <span class="text-heading block text-lg font-semibold">Jadwal donor &amp; mobil unit</span>
                        <span class="text-sm">Temukan lokasi donor terdekat.</span>
                    </span>
                    <x-public.icon name="arrow-right" class="text-pmi-red size-5 shrink-0" />
                </a>
            </div>
        </div>
    </section>
</x-layouts.public>
