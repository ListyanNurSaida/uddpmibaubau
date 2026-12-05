@php use App\Support\Format; @endphp
<article class="card group hover:shadow-float relative flex flex-col overflow-hidden ring-1 ring-slate-100 transition-all duration-200 ease-in-out hover:-translate-y-1">
    <div class="aspect-[16/10] overflow-hidden bg-slate-100">
        @if ($item->imageUrl)
            <img src="{{ $item->imageUrl }}" alt="" class="size-full object-cover transition-transform duration-300 group-hover:scale-105" loading="lazy" decoding="async" width="640" height="400">
        @else
            <div class="flex size-full items-center justify-center bg-gradient-to-br from-red-50 to-slate-100 text-red-200">
                <x-public.icon name="newspaper" class="size-12" />
            </div>
        @endif
    </div>
    <div class="flex flex-1 flex-col p-6">
        <div class="flex items-center gap-2 text-xs font-medium">
            @if ($item->category)
                <span class="bg-pmi-tint text-pmi-red rounded-md px-2 py-0.5 font-semibold">{{ $item->category }}</span>
            @endif
            <time datetime="{{ $item->publishedAt->toDateString() }}">{{ Format::date($item->publishedAt) }}</time>
        </div>
        <h3 class="mt-3 text-lg leading-snug font-semibold">
            @if ($item->url)
                <a href="{{ $item->url }}" class="group-hover:text-pmi-red after:absolute after:inset-0">{{ $item->title }}</a>
            @else
                {{ $item->title }}
            @endif
        </h3>
        <p class="mt-2 line-clamp-3 text-sm">{{ $item->excerpt }}</p>
    </div>
</article>
