@php
    $socialLinks = collect([
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
        'youtube' => 'YouTube',
    ])->filter(fn ($label, $key) => filled(config("udd.social.$key")));
    $socialIcons = ['instagram' => 'instagram', 'facebook' => 'facebook', 'tiktok' => 'music', 'youtube' => 'youtube'];
    $fullAddress = collect([config('udd.address'), config('udd.city'), config('udd.province')])->filter()->implode(', ');
@endphp

<footer id="tentang" class="bg-navy text-slate-300">
    <div class="container-public grid gap-10 py-14 md:grid-cols-12 md:py-16">
        <div class="md:col-span-5">
            <div class="flex items-center gap-3 text-white">
                <x-public.logo />
                <span class="font-bold tracking-wide uppercase">{{ config('udd.name') }}</span>
            </div>
            <p class="mt-4 max-w-md text-sm leading-relaxed text-slate-400">
                {{ config('udd.footer_description') ?: 'Unit Donor Darah Palang Merah Indonesia '.config('udd.city').' melayani pengambilan, pengolahan, penyimpanan, dan penyaluran darah bagi rumah sakit serta masyarakat.' }}
            </p>
            @if ($socialLinks->isNotEmpty())
                <ul class="mt-6 flex gap-3" aria-label="Media sosial">
                    @foreach ($socialLinks as $key => $label)
                        <li>
                            <a href="{{ config("udd.social.$key") }}" target="_blank" rel="noopener" class="hover:bg-pmi-red inline-flex size-10 items-center justify-center rounded-full bg-white/10 text-white transition-all duration-200" aria-label="{{ $label }}">
                                <x-public.icon :name="$socialIcons[$key]" class="size-5" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div id="kontak" class="md:col-span-4">
            <h2 class="text-sm font-semibold tracking-wider text-white uppercase">Kontak</h2>
            <ul class="mt-4 space-y-3 text-sm">
                <li class="flex gap-3">
                    <x-public.icon name="map-pin" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                    <span>{{ $fullAddress }}</span>
                </li>
                @if (config('udd.emergency_phone'))
                    <li class="flex gap-3">
                        <x-public.icon name="phone" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <span>Darurat 24 jam:
                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('udd.emergency_phone')) }}" class="font-semibold text-white hover:underline">{{ config('udd.emergency_phone') }}</a>
                        </span>
                    </li>
                @endif
                @if (config('udd.phone'))
                    <li class="flex gap-3">
                        <x-public.icon name="phone" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('udd.phone')) }}" class="hover:text-white">{{ config('udd.phone') }}</a>
                    </li>
                @endif
                @if (config('udd.email'))
                    <li class="flex gap-3">
                        <x-public.icon name="mail" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <a href="mailto:{{ config('udd.email') }}" class="hover:text-white">{{ config('udd.email') }}</a>
                    </li>
                @endif
                @if (config('udd.operating_hours'))
                    <li class="flex gap-3">
                        <x-public.icon name="clock" class="text-pmi-red mt-0.5 size-5 shrink-0" />
                        <span>{{ config('udd.operating_hours') }}</span>
                    </li>
                @endif
                @if (! config('udd.emergency_phone') && ! config('udd.phone') && ! config('udd.email'))
                    <li class="text-slate-500">Kontak resmi akan segera diperbarui.</li>
                @endif
            </ul>
        </div>

        <div class="md:col-span-3">
            <h2 class="text-sm font-semibold tracking-wider text-white uppercase">Tautan Cepat</h2>
            <ul class="mt-4 space-y-2 text-sm">
                <li><a href="{{ route('public.stock') }}" class="hover:text-white">Stok Darah</a></li>
                <li><a href="{{ route('public.schedules') }}" class="hover:text-white">Jadwal Donor</a></li>
                <li><a href="{{ route('public.requirements') }}" class="hover:text-white">Syarat Donor</a></li>
                <li><a href="{{ route('public.blood-request.create') }}" class="hover:text-white">Permintaan Darah</a></li>
                <li><a href="{{ route('public.blood-request.status') }}" class="hover:text-white">Cek Status Permintaan</a></li>
                <li><a href="{{ route('public.profile') }}" class="hover:text-white">Profil</a></li>
                <li><a href="{{ route('public.services') }}" class="hover:text-white">Layanan</a></li>
                <li><a href="{{ route('public.news') }}" class="hover:text-white">Berita &amp; Kegiatan</a></li>
                <li><a href="{{ route('public.privacy') }}" class="hover:text-white">Kebijakan Privasi &amp; Persetujuan</a></li>
                <li><a href="{{ route('login') }}" class="hover:text-white" rel="nofollow">Masuk Petugas</a></li>
            </ul>
        </div>
    </div>
    <div class="border-t border-white/10">
        <div class="container-public flex flex-col gap-2 py-6 text-xs text-slate-500 md:flex-row md:items-center md:justify-between">
            <p>&copy; {{ now()->year }} {{ config('udd.name') }}. Hak cipta dilindungi.</p>
            <p>Informasi stok bersifat dinamis; konfirmasi akhir dilakukan oleh petugas.</p>
        </div>
    </div>
</footer>
