@php use App\Support\Format; @endphp
<x-layouts.public :title="$activity->title" :description="\Illuminate\Support\Str::limit(strip_tags((string) ($activity->result_summary ?: $activity->description ?: $activity->location_name)), 155)">
    <x-public.page-hero
        :title="$activity->title"
        :eyebrow="$activity->category?->name ?? config('targets.activity_types.'.$activity->activity_type)"
        :description="Format::date($activity->published_at ?? $activity->starts_at).' · '.$activity->location_name"
    />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public max-w-4xl">
            <article class="card space-y-6 p-6 md:p-8">
                <div class="flex flex-wrap gap-4 border-b border-slate-100 pb-4 text-sm text-slate-600">
                    <span class="inline-flex items-center gap-1.5">
                        <x-public.icon name="calendar" class="size-4 text-slate-400" />
                        {{ Format::date($activity->starts_at) }}
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <x-public.icon name="clock" class="size-4 text-slate-400" />
                        {{ Format::time($activity->starts_at) }} – {{ Format::time($activity->ends_at) }} {{ Format::timezoneAbbreviation() }}
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <x-public.icon name="map-pin" class="size-4 text-slate-400" />
                        {{ $activity->location_name }}@if ($activity->address) — {{ $activity->address }}@endif
                    </span>
                </div>

                @if ($activity->description)
                    <div class="prose max-w-none text-slate-700">
                        <p class="whitespace-pre-line">{{ $activity->description }}</p>
                    </div>
                @endif

                @if ($activity->result_summary)
                    <div class="rounded-xl bg-slate-50 p-4 text-sm text-slate-700">
                        <h2 class="text-heading mb-1 font-semibold">Ringkasan Pelaksanaan</h2>
                        <p class="whitespace-pre-line">{{ $activity->result_summary }}</p>
                    </div>
                @endif

                @if ($activity->media->isNotEmpty())
                    <div class="space-y-3">
                        <h2 class="text-heading text-lg font-semibold">Dokumentasi Kegiatan</h2>
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach ($activity->media as $photo)
                                <figure class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                    <img
                                        src="{{ route('public.activities.media', $photo) }}"
                                        alt="{{ $photo->caption ?: $activity->title }}"
                                        class="aspect-[16/10] w-full object-cover"
                                        loading="lazy"
                                    >
                                    @if ($photo->caption || $photo->description)
                                        <figcaption class="p-3 text-sm text-slate-600">
                                            @if ($photo->caption)<p class="font-medium text-slate-800">{{ $photo->caption }}</p>@endif
                                            @if ($photo->description)<p class="mt-0.5 text-xs">{{ $photo->description }}</p>@endif
                                        </figcaption>
                                    @endif
                                </figure>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="pt-2">
                    <a href="{{ route('public.news') }}" class="text-pmi-red inline-flex items-center gap-1 text-sm font-semibold hover:underline">
                        &larr; Kembali ke daftar berita &amp; kegiatan
                    </a>
                </div>
            </article>
        </div>
    </section>
</x-layouts.public>
