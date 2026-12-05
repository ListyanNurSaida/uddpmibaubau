@php
    $phone = config('udd.emergency_phone') ?: config('udd.phone');
@endphp

<x-layouts.public title="Permintaan Terkirim" robots="noindex, nofollow">
    <section class="relative isolate overflow-hidden pt-28 pb-16 md:pt-32">
        <div class="hero-fallback absolute inset-0 -z-20" aria-hidden="true"></div>
        <div class="hero-overlay absolute inset-0 -z-10" aria-hidden="true"></div>
        <div class="container-public">
            <h1 class="text-3xl font-bold text-white md:text-4xl">Permintaan Terkirim</h1>
        </div>
    </section>

    <section class="bg-surface py-12">
        <div class="container-public">
            <div class="card mx-auto grid max-w-xl justify-items-center gap-4 p-8 text-center">
                <span class="bg-stock-safe-bg text-stock-safe grid size-14 place-items-center rounded-full">
                    <x-public.icon name="heart-pulse" class="size-7" />
                </span>
                <p>Nomor permintaan Anda:</p>
                <p class="text-heading font-mono text-3xl font-bold tracking-wider">{{ $requestNumber }}</p>
                <p class="text-sm">
                    Permintaan berstatus <strong>menunggu verifikasi</strong>. Petugas {{ config('udd.short_name') }} akan menghubungi Anda melalui nomor yang dicantumkan.
                    Pengajuan bukan jaminan ketersediaan darah.
                </p>
                @if ($phone)
                    <p class="text-sm">Untuk kondisi gawat darurat, hubungi <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="text-pmi-red font-semibold">{{ $phone }}</a>.</p>
                @endif
                <p class="text-sm">Pantau perkembangannya di halaman <a href="{{ route('public.blood-request.status') }}" class="text-pmi-red font-semibold">Cek Status Permintaan</a> menggunakan nomor di atas dan 4 digit terakhir telepon Anda.</p>
                <a href="{{ route('home') }}" class="btn-primary mt-2">KEMBALI KE BERANDA</a>
            </div>
        </div>
    </section>
</x-layouts.public>
