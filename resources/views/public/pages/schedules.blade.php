@php
    $grouped = collect($schedules)->groupBy(fn ($schedule) => $schedule->startsAt->locale('id')->translatedFormat('F Y'));
@endphp

<x-layouts.public title="Jadwal Donor Darah" description="Jadwal donor darah dan mobil unit {{ config('udd.name') }} di {{ config('udd.city') }}.">
    <x-public.page-hero title="Jadwal Donor Darah" eyebrow="Jadwal & Mobil Unit" description="Kegiatan donor darah yang telah dipublikasikan petugas." />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public grid gap-8 lg:grid-cols-[1fr_340px]">
            <div class="grid content-start gap-8">
                @if (collect($schedules)->contains('isSample', true))
                    <span class="badge-sample justify-self-start">Data contoh</span>
                @endif
                @forelse ($grouped as $month => $items)
                    <section>
                        <h2 class="text-heading mb-3 text-lg font-semibold">{{ $month }}</h2>
                        <div class="grid gap-3">
                            @foreach ($items as $schedule)
                                @include('public.partials.schedule-item', ['schedule' => $schedule, 'detailed' => true])
                            @endforeach
                        </div>
                    </section>
                @empty
                    <div class="flex flex-col items-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                        <x-public.icon name="calendar" class="size-12 text-slate-300" />
                        <p class="text-heading mt-4 font-semibold">Belum ada jadwal yang dipublikasikan</p>
                        <p class="mt-1 max-w-md text-sm">Donor juga dapat dilakukan langsung di kantor UDD pada jam pelayanan.</p>
                    </div>
                @endforelse
            </div>
            <aside class="grid content-start gap-4">
                <div class="card p-6">
                    <h2 class="text-heading font-semibold">Donor di kantor UDD</h2>
                    <p class="mt-2 text-sm">{{ collect([config('udd.address'), config('udd.city')])->filter()->implode(', ') }}</p>
                    @if (config('udd.operating_hours'))
                        <p class="mt-2 flex items-center gap-2 text-sm"><x-public.icon name="clock" class="size-4 text-slate-400" /> {{ config('udd.operating_hours') }}</p>
                    @endif
                    <a href="{{ route('public.requirements') }}" class="text-pmi-red mt-4 inline-flex items-center gap-1 text-sm font-semibold hover:underline">Syarat &amp; persiapan <x-public.icon name="arrow-right" class="size-4" /></a>
                </div>
                <div class="card p-6">
                    <h2 class="text-heading font-semibold">Undang mobil unit</h2>
                    <p class="mt-2 text-sm">Instansi dan komunitas dapat bekerja sama menyelenggarakan donor darah sukarela.</p>
                    <a href="{{ route('public.contact') }}" class="text-pmi-red mt-4 inline-flex items-center gap-1 text-sm font-semibold hover:underline">Hubungi kami <x-public.icon name="arrow-right" class="size-4" /></a>
                </div>
            </aside>
        </div>
    </section>
</x-layouts.public>
