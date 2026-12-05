@php
    $navigation = [
        ['label' => 'Beranda', 'route' => 'home'],
        ['label' => 'Stok Darah', 'route' => 'public.stock'],
        ['label' => 'Jadwal', 'route' => 'public.schedules'],
        ['label' => 'Syarat Donor', 'route' => 'public.requirements'],
        ['label' => 'Berita', 'route' => 'public.news'],
        ['label' => 'Kontak', 'route' => 'public.contact'],
    ];
    // Menu mobile memuat semua halaman.
    $drawerNavigation = [
        ...$navigation,
        ['label' => 'Profil', 'route' => 'public.profile'],
        ['label' => 'Layanan', 'route' => 'public.services'],
        ['label' => 'Permintaan Darah', 'route' => 'public.blood-request.create'],
    ];
    $emergencyPhone = config('udd.emergency_phone');
    $ctaHref = $emergencyPhone ? 'tel:'.preg_replace('/[^0-9+]/', '', $emergencyPhone) : route('public.contact');
@endphp

<header class="site-header fixed inset-x-0 top-0 z-50" data-site-header data-scrolled="false">
    <div class="container-public flex h-16 items-center justify-between gap-4 md:h-20">
        <a href="{{ route('home') }}" class="flex items-center gap-3" aria-label="{{ config('udd.name') }} — Beranda">
            <x-public.logo />
            <span class="text-sm leading-tight font-bold tracking-wide uppercase md:text-base">{{ config('udd.name') }}</span>
        </a>

        <nav class="hidden items-center gap-1 lg:flex" aria-label="Navigasi utama">
            @foreach ($navigation as $item)
                <a href="{{ route($item['route']) }}" class="nav-link" @if (request()->routeIs($item['route'])) aria-current="page" @endif>{{ $item['label'] }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-2">
            <a href="{{ $ctaHref }}" class="header-cta btn hidden px-5 py-2.5 shadow-sm sm:inline-flex">
                <x-public.icon name="phone" class="size-4" />
                Darurat Darah
            </a>
            <button type="button" class="inline-flex size-10 items-center justify-center rounded-full lg:hidden" data-drawer-open aria-controls="mobile-drawer" aria-expanded="false" aria-label="Buka menu">
                <x-public.icon name="menu" class="size-6" />
            </button>
        </div>
    </div>
</header>

<div id="mobile-drawer" class="fixed inset-0 z-[55] lg:hidden" data-drawer hidden>
    <div class="bg-navy/60 absolute inset-0" data-drawer-close></div>
    <div class="absolute inset-y-0 right-0 flex w-[85%] max-w-sm flex-col bg-white p-6 shadow-2xl" role="dialog" aria-modal="true" aria-label="Menu navigasi">
        <div class="mb-8 flex items-center justify-between">
            <span class="text-heading text-sm font-bold uppercase">{{ config('udd.short_name') }}</span>
            <button type="button" class="text-heading inline-flex size-10 items-center justify-center rounded-full hover:bg-slate-100" data-drawer-close aria-label="Tutup menu">
                <x-public.icon name="x" class="size-6" />
            </button>
        </div>
        <nav class="flex flex-col gap-1" aria-label="Navigasi mobile">
            @foreach ($drawerNavigation as $item)
                <a href="{{ route($item['route']) }}" @if (request()->routeIs($item['route'])) aria-current="page" @endif class="text-heading aria-[current=page]:text-pmi-red hover:bg-pmi-tint hover:text-pmi-red rounded-lg px-3 py-3 font-medium transition-all duration-200" data-drawer-link>{{ $item['label'] }}</a>
            @endforeach
        </nav>
        <a href="{{ $ctaHref }}" class="btn-primary mt-auto">
            <x-public.icon name="phone" class="size-4" />
            Darurat Darah
        </a>
    </div>
</div>
