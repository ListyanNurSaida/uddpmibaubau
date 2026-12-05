@props([
    'title' => null,
    'description' => null,
    'canonical' => null,
    'ogImage' => null,
    'robots' => 'index, follow',
])

@php
    $siteName = config('udd.name');
    $seoTitle = config('udd.seo.meta_title');
    $seoDescription = config('udd.seo.meta_description');
    $seoKeywords = config('udd.seo.meta_keywords');
    $pageTitle = $title ? $title.' | '.$siteName : ($seoTitle ?: $siteName.' — Donor Darah, Stok Darah & Jadwal Donor');
    $pageDescription = $description ?? ($seoDescription ?: 'Informasi resmi '.$siteName.': stok darah terkini, jadwal donor dan mobil unit, alur donor darah, serta kontak layanan di '.config('udd.city').'.');
    $canonicalUrl = $canonical ?? url()->current();
    $ogImageUrl = $ogImage ?? (config('udd.hero_image_path') ? asset(config('udd.hero_image_path')) : null);

    $organization = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'MedicalOrganization',
        'name' => $siteName,
        'url' => url('/'),
        'logo' => config('udd.logo_path') ? asset(config('udd.logo_path')) : null,
        'telephone' => config('udd.phone'),
        'email' => config('udd.email'),
        'address' => array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => config('udd.address'),
            'addressLocality' => config('udd.city'),
            'addressRegion' => config('udd.province'),
            'addressCountry' => 'ID',
        ]),
        'sameAs' => array_values(array_filter(config('udd.social', []))) ?: null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#D32F2F">

        <title>{{ $pageTitle }}</title>
        <meta name="description" content="{{ $pageDescription }}">
        @if ($seoKeywords)
            <meta name="keywords" content="{{ $seoKeywords }}">
        @endif
        <link rel="canonical" href="{{ $canonicalUrl }}">
        <meta name="robots" content="{{ $robots }}">

        <meta property="og:type" content="website">
        <meta property="og:locale" content="id_ID">
        <meta property="og:site_name" content="{{ $siteName }}">
        <meta property="og:title" content="{{ $pageTitle }}">
        <meta property="og:description" content="{{ $pageDescription }}">
        <meta property="og:url" content="{{ $canonicalUrl }}">
        @if ($ogImageUrl)
            <meta property="og:image" content="{{ $ogImageUrl }}">
        @endif
        <meta name="twitter:card" content="{{ $ogImageUrl ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title" content="{{ $pageTitle }}">
        <meta name="twitter:description" content="{{ $pageDescription }}">

        <link rel="icon" href="{{ asset(config('udd.favicon_path') ?: 'favicon.ico') }}" sizes="any">

        <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
        <link rel="stylesheet" href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700&display=swap">

        @if (config('udd.hero_image_path'))
            <link rel="preload" as="image" href="{{ asset(config('udd.hero_image_path')) }}" fetchpriority="high">
        @endif

        @vite(['resources/css/landing.css', 'resources/js/landing.ts'])

        <script type="application/ld+json">{!! json_encode($organization, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        {{ $head ?? '' }}
    </head>
    <body>
        <a href="#konten" class="bg-pmi-red sr-only z-[60] rounded-md px-4 py-2 text-white focus:not-sr-only focus:fixed focus:top-3 focus:left-3">Lewati ke konten</a>

        @include('public.partials.header')

        <main id="konten">
            {{ $slot }}
        </main>

        @include('public.partials.footer')
    </body>
</html>
