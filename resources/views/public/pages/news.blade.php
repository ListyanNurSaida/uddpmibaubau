<x-layouts.public title="Berita & Kegiatan" description="Berita dan dokumentasi kegiatan donor darah {{ config('udd.name') }}.">
    <x-public.page-hero title="Berita & Kegiatan" eyebrow="Berita & Dokumentasi" description="Kabar terbaru kegiatan {{ config('udd.name') }}." />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public">
            @if (collect($news)->contains('isSample', true))
                <span class="badge-sample mb-6 inline-block">Data contoh</span>
            @endif
            @if (count($news) > 0)
                <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($news as $item)
                        @include('public.partials.news-card', ['item' => $item])
                    @endforeach
                </div>
            @else
                <div class="flex flex-col items-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                    <x-public.icon name="newspaper" class="size-12 text-slate-300" />
                    <p class="text-heading mt-4 font-semibold">Belum ada berita yang dipublikasikan</p>
                    <p class="mt-1 max-w-md text-sm">Dokumentasi kegiatan donor darah akan tampil di sini setelah disetujui untuk publikasi.</p>
                </div>
            @endif
        </div>
    </section>
</x-layouts.public>
