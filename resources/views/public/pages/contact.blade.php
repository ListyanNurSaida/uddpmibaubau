@php
    $mapQuery = trim(collect([config('udd.map_query'), config('udd.city')])->filter()->unique()->implode(', '));
    $mapsUrl = 'https://www.google.com/maps/search/?api=1&query='.urlencode($mapQuery);
    $whatsapp = preg_replace('/[^0-9]/', '', (string) config('udd.whatsapp'));
    $fullAddress = collect([config('udd.address'), config('udd.city'), config('udd.province')])->filter()->implode(', ');
    $tel = fn (string $value) => 'tel:'.preg_replace('/[^0-9+]/', '', $value);
@endphp

<x-layouts.public title="Kontak" description="Alamat, telepon darurat, WhatsApp, dan jam pelayanan {{ config('udd.name') }}.">
    <x-public.page-hero title="Kontak" eyebrow="Hubungi Kami" description="Lokasi dan kontak resmi {{ config('udd.name') }}." />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public grid gap-6 lg:grid-cols-[380px_1fr]">
            <div class="card grid content-start gap-5 p-6">
                <div class="flex gap-3">
                    <x-public.icon name="map-pin" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                    <div><p class="text-heading font-semibold">Alamat</p><p class="text-sm">{{ $fullAddress }}</p></div>
                </div>
                @if (config('udd.emergency_phone'))
                    <div class="flex gap-3">
                        <x-public.icon name="phone" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <div><p class="text-heading font-semibold">Darurat 24 jam</p><a href="{{ $tel(config('udd.emergency_phone')) }}" class="text-pmi-red text-lg font-bold">{{ config('udd.emergency_phone') }}</a></div>
                    </div>
                @endif
                @if (config('udd.phone'))
                    <div class="flex gap-3">
                        <x-public.icon name="phone" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <div><p class="text-heading font-semibold">Telepon</p><a href="{{ $tel(config('udd.phone')) }}" class="text-sm hover:underline">{{ config('udd.phone') }}</a></div>
                    </div>
                @endif
                @if ($whatsapp !== '')
                    <div class="flex gap-3">
                        <x-public.icon name="phone" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <div><p class="text-heading font-semibold">WhatsApp</p><a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="text-sm hover:underline">{{ config('udd.whatsapp') }}</a></div>
                    </div>
                @endif
                @if (config('udd.email'))
                    <div class="flex gap-3">
                        <x-public.icon name="mail" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <div><p class="text-heading font-semibold">Email</p><a href="mailto:{{ config('udd.email') }}" class="text-sm hover:underline">{{ config('udd.email') }}</a></div>
                    </div>
                @endif
                @if (config('udd.operating_hours'))
                    <div class="flex gap-3">
                        <x-public.icon name="clock" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <div><p class="text-heading font-semibold">Jam pelayanan</p><p class="text-sm">{{ config('udd.operating_hours') }}</p></div>
                    </div>
                @endif
                @if (! config('udd.emergency_phone') && ! config('udd.phone') && ! config('udd.email') && $whatsapp === '')
                    <p class="text-sm text-slate-500">Kontak resmi akan segera diperbarui.</p>
                @endif
                <div class="border-divider grid gap-2 border-t pt-5">
                    <a href="{{ route('public.blood-request.create') }}" class="btn-primary">AJUKAN PERMINTAAN DARAH</a>
                    <a href="{{ route('public.blood-request.status') }}" class="text-pmi-red text-center text-sm font-semibold hover:underline">Cek status permintaan</a>
                </div>
            </div>

            <div class="card relative min-h-80 overflow-hidden">
                <iframe
                    title="Peta lokasi {{ config('udd.name') }}"
                    class="absolute inset-0 size-full border-0"
                    data-map-frame
                    data-query="{{ $mapQuery }}"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    allowfullscreen
                ></iframe>
                <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="text-pmi-red absolute right-3 bottom-3 inline-flex items-center gap-1 rounded-full bg-white px-3 py-2 text-xs font-semibold shadow-md">
                    Buka di Google Maps <x-public.icon name="external" class="size-3.5" />
                </a>
            </div>
        </div>
    </section>
</x-layouts.public>
