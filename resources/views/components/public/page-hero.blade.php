@props(['title', 'eyebrow' => null, 'description' => null])

{{-- Pita judul halaman dalam; latar gelap agar header transparan tetap terbaca. --}}
<section class="relative isolate overflow-hidden pt-28 pb-14 md:pt-32 md:pb-16">
    <div class="hero-fallback absolute inset-0 -z-20" aria-hidden="true"></div>
    <div class="hero-overlay absolute inset-0 -z-10" aria-hidden="true"></div>
    <div class="container-public">
        <nav aria-label="Breadcrumb" class="mb-3 text-xs text-slate-300">
            <a href="{{ route('home') }}" class="hover:text-white">Beranda</a>
            <span aria-hidden="true" class="mx-1.5">/</span>
            <span aria-current="page" class="text-white">{{ $title }}</span>
        </nav>
        @if ($eyebrow)
            <p class="text-sm font-semibold tracking-wider text-red-200 uppercase">{{ $eyebrow }}</p>
        @endif
        <h1 class="mt-1 text-3xl font-bold text-white md:text-4xl">{{ $title }}</h1>
        @if ($description)
            <p class="mt-3 max-w-2xl text-slate-200">{{ $description }}</p>
        @endif
        {{ $slot }}
    </div>
</section>
