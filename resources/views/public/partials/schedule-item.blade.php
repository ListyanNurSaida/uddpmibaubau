@php use App\Support\Format; @endphp
<div class="border-divider hover:shadow-card flex items-center gap-4 rounded-xl border bg-white p-3 transition-all duration-200 ease-in-out hover:-translate-y-0.5 hover:border-red-200">
    <div class="bg-pmi-tint text-pmi-red flex size-14 shrink-0 flex-col items-center justify-center rounded-xl leading-none">
        <span class="text-xl font-bold">{{ $schedule->startsAt->format('d') }}</span>
        <span class="mt-1 text-[11px] font-semibold uppercase">{{ $schedule->startsAt->locale('id')->translatedFormat('M') }}</span>
    </div>
    <div class="min-w-0">
        <p class="text-heading truncate font-semibold">{{ $schedule->locationName }}</p>
        <p class="mt-0.5 flex items-center gap-1.5 text-sm">
            <x-public.icon name="clock" class="size-4 text-slate-400" />
            @if ($detailed ?? false)
                {{ $schedule->startsAt->locale('id')->translatedFormat('l') }}, {{ Format::date($schedule->startsAt) }} ·
            @endif
            {{ Format::time($schedule->startsAt) }} – {{ Format::time($schedule->endsAt) }} {{ Format::timezoneAbbreviation() }}
        </p>
        @if (($detailed ?? false) && $schedule->address)
            <p class="mt-0.5 flex items-center gap-1.5 text-sm">
                <x-public.icon name="map-pin" class="size-4 text-slate-400" /> {{ $schedule->address }}
            </p>
        @endif
    </div>
</div>
