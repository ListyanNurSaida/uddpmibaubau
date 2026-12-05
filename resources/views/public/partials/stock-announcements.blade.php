@php
    use App\Support\Format;
@endphp

@if (isset($stockAnnouncements) && $stockAnnouncements->isNotEmpty())
    <section id="pengumuman-stok" class="py-10 md:py-12" aria-label="Informasi Ketersediaan dan Kebutuhan Stok Darah">
        <div class="container-public grid gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-pmi-red text-xs font-semibold tracking-wider uppercase">Informasi Ketersediaan &amp; Kebutuhan Stok</p>
                    <h2 class="mt-1 text-xl font-bold text-slate-900 md:text-2xl">Pembaruan Kebutuhan Stok Darah</h2>
                </div>
                <a href="{{ route('public.schedules') }}" class="text-pmi-red hover:text-pmi-red-hover inline-flex items-center gap-1 text-sm font-semibold">
                    Jadwal &amp; Lokasi Donor <x-public.icon name="arrow-right" class="size-4" />
                </a>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($stockAnnouncements as $item)
                    @php
                        $waDigits = preg_replace('/[^0-9]/', '', (string) ($item['official_contact_whatsapp'] ?? ''));
                        $waUrl = $waDigits !== '' ? 'https://wa.me/'.$waDigits.'?text='.rawurlencode('Halo, saya ingin menanyakan informasi jadwal donor untuk '.$item['title']) : null;
                    @endphp
                    <article class="card flex flex-col justify-between gap-4 border-l-4 border-l-red-600 bg-white p-6">
                        <div class="grid gap-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ $item['code'] }} · Berlaku s.d. {{ Format::date($item['ends_at']) }}</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($item['blood_groups'] as $group)
                                        <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-bold text-red-700 ring-1 ring-red-200">{{ $group }}</span>
                                    @endforeach
                                    @foreach ($item['component_codes'] as $comp)
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">{{ $comp }}</span>
                                    @endforeach
                                </div>
                            </div>

                            <h3 class="text-lg font-bold text-slate-900">{{ $item['title'] }}</h3>
                            <p class="text-sm leading-relaxed text-slate-700">{{ $item['message'] }}</p>
                            <p class="rounded-lg bg-slate-50 p-3 text-xs leading-relaxed text-slate-600">{{ $item['voluntary_call'] }}</p>

                            <dl class="grid gap-1 text-xs text-slate-600">
                                <div><strong class="text-slate-800">Lokasi:</strong> {{ $item['location'] }}</div>
                                <div>
                                    <strong class="text-slate-800">Kontak resmi:</strong> {{ $item['official_contact_label'] }}
                                    @if (! empty($item['official_contact_phone']))
                                        · {{ $item['official_contact_phone'] }}
                                    @endif
                                </div>
                            </dl>

                            @if (! empty($item['schedules']))
                                <div class="border-t border-slate-100 pt-2">
                                    <p class="mb-1 text-xs font-semibold text-slate-700">Jadwal donor terdekat:</p>
                                    <ul class="grid gap-1 text-xs text-slate-600">
                                        @foreach ($item['schedules'] as $schedule)
                                            <li>• {{ $schedule['title'] }} ({{ Format::dateTime($schedule['starts_at']) }}) — {{ $schedule['location'] }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-wrap gap-2 pt-1">
                            <a href="{{ route('public.schedules') }}" class="btn-primary text-xs">Lihat Jadwal Donor</a>
                            <a href="{{ route('public.requirements') }}" class="btn border border-slate-200 bg-white text-xs text-slate-700 hover:bg-slate-50">Syarat Donor</a>
                            @if ($waUrl)
                                <a href="{{ $waUrl }}" target="_blank" rel="noopener" class="btn border border-emerald-200 bg-emerald-50 text-xs text-emerald-800 hover:bg-emerald-100">Hubungi Resmi UDD</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif
