@php
    use App\Support\Format;

    $catalog = collect($componentCatalog ?? []);
    $presentCodes = collect($stock->groups)->flatMap(fn ($group) => array_keys($group->components))->unique()->values();
    $orderedCodes = $catalog->keys()->intersect($presentCodes)
        ->merge($presentCodes->diff($catalog->keys())->sort()->values())
        ->values();

    $updatedLabel = $stock->updatedAt ? Format::dateTime($stock->updatedAt) : null;
    $stampText = now('Asia/Makassar')->format('Y-m-d H:i:s');

    $aboBuckets = ['A' => 0, 'B' => 0, 'O' => 0, 'AB' => 0];
    $componentMatrix = [];

    foreach ($orderedCodes as $code) {
        $counts = ['A' => 0, 'B' => 0, 'O' => 0, 'AB' => 0];
        foreach ($stock->groups as $group) {
            $upper = strtoupper($group->bloodGroup);
            $aboKey = str_starts_with($upper, 'AB') ? 'AB' : substr($upper, 0, 1);
            if (! array_key_exists($aboKey, $counts)) {
                continue;
            }
            $counts[$aboKey] += (int) ($group->components[$code] ?? 0);
        }
        $rowTotal = array_sum($counts);
        $item = $catalog->get($code);
        $componentMatrix[] = [
            'code' => $code,
            'name' => $item?->name ?? $code,
            'counts' => $counts,
            'total' => $rowTotal,
        ];
        foreach ($counts as $k => $v) {
            $aboBuckets[$k] += $v;
        }
    }

    $grandTotal = array_sum($aboBuckets);
@endphp

<x-layouts.public title="Stok Darah" description="Informasi stok darah tervalidasi {{ config('udd.name') }} per golongan darah dan komponen.">
    <x-public.page-hero title="Stok Darah" eyebrow="Informasi Stok" description="Jumlah kantong yang telah lolos pemeriksaan dan siap disalurkan, per golongan darah dan jenis komponen.">
        @if ($updatedLabel)
            <p class="mt-4 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-white backdrop-blur-sm">
                <span class="bg-stock-safe size-2 animate-pulse rounded-full"></span> Diperbarui {{ $updatedLabel }}
            </p>
        @endif
    </x-public.page-hero>

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public grid gap-8">
            @if ($stock->isSample)
                <span class="badge-sample justify-self-start">Data contoh</span>
            @endif

            @if ($stock->isEmpty())
                <div class="flex flex-col items-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                    <x-public.icon name="droplet" class="size-12 text-slate-300" />
                    <p class="text-heading mt-4 font-semibold">Data stok belum tersedia</p>
                    <p class="mt-1 max-w-md text-sm">Informasi stok tervalidasi sedang disiapkan. Untuk kebutuhan mendesak, hubungi petugas UDD.</p>
                </div>
            @else
                <div class="grid gap-4">
                    <div class="rounded-xl bg-[#D71920] px-6 py-4 text-center text-white shadow-md">
                        <p class="text-base font-bold tracking-wide md:text-lg">
                            STOK DARAH per: <span class="font-mono tabular-nums" data-wita-clock="datetime">{{ $stampText }} WITA</span>
                        </p>
                    </div>

                    <div class="card overflow-x-auto border border-slate-200 bg-white p-0 shadow-sm">
                        <table class="w-full min-w-[640px] border-collapse text-sm">
                            <caption class="sr-only">Rincian per komponen</caption>
                            <thead>
                                <tr class="bg-[#D71920] text-xs font-bold tracking-wider text-white uppercase md:text-sm">
                                    <th scope="col" class="px-6 py-3.5 text-left">JENIS KOMPONEN</th>
                                    <th scope="col" class="w-28 px-4 py-3.5 text-center">GOL A</th>
                                    <th scope="col" class="w-28 px-4 py-3.5 text-center">GOL B</th>
                                    <th scope="col" class="w-28 px-4 py-3.5 text-center">GOL O</th>
                                    <th scope="col" class="w-28 px-4 py-3.5 text-center">GOL AB</th>
                                    <th scope="col" class="w-28 px-6 py-3.5 text-center">JUMLAH</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                @forelse ($componentMatrix as $row)
                                    <tr class="hover:bg-slate-50/70">
                                        <th scope="row" class="text-heading px-6 py-3.5 text-left font-medium">
                                            <span>{{ $row['name'] }}</span>
                                            @if ($row['name'] !== $row['code'])
                                                <span class="ml-1.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-600">{{ $row['code'] }}</span>
                                            @endif
                                        </th>
                                        @foreach (['A', 'B', 'O', 'AB'] as $abo)
                                            @php $val = $row['counts'][$abo]; @endphp
                                            <td class="px-4 py-3.5 text-center tabular-nums {{ $val >= 20 ? 'bg-emerald-600 font-semibold text-white' : ($val > 0 ? 'font-medium text-slate-800' : 'text-slate-400') }}">
                                                {{ $val > 0 ? Format::number($val) : '-' }}
                                            </td>
                                        @endforeach
                                        <td class="text-heading px-6 py-3.5 text-center font-semibold tabular-nums">
                                            {{ $row['total'] > 0 ? Format::number($row['total']) : '-' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-8 text-center text-slate-500">
                                            Belum ada komponen darah publik yang diaktifkan.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if ($componentMatrix !== [])
                                <tfoot>
                                    <tr class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-800">
                                        <th scope="row" class="px-6 py-3.5 text-left uppercase tracking-wide">Total Keseluruhan</th>
                                        @foreach (['A', 'B', 'O', 'AB'] as $abo)
                                            <td class="px-4 py-3.5 text-center tabular-nums">{{ Format::number($aboBuckets[$abo]) }}</td>
                                        @endforeach
                                        <td class="text-pmi-red px-6 py-3.5 text-center tabular-nums">{{ Format::number($grandTotal) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                <div>
                    <h2 class="text-heading mb-4 text-base font-semibold">Ringkasan Status per Golongan Darah</h2>
                    <ul class="grid grid-cols-2 gap-4 md:grid-cols-4">
                        @foreach ($stock->groups as $group)
                            <li class="stock-tile flex flex-col items-center rounded-2xl px-3 py-6 text-center" data-level="{{ $group->level->value }}">
                                <span class="text-5xl leading-none font-bold">{{ $group->bloodGroup }}</span>
                                <span class="text-heading mt-3 font-semibold">{{ Format::number($group->totalBags) }} Kantong</span>
                                <span class="mt-1 inline-flex items-center gap-1 text-xs font-semibold"><span class="size-1.5 rounded-full bg-current"></span>{{ $group->level->label() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <p class="flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-relaxed text-amber-900">
                <x-public.icon name="info" class="mt-0.5 size-5 shrink-0" />
                Ketersediaan dapat berubah sewaktu-waktu karena permintaan rumah sakit dan masa simpan darah. Angka di halaman ini bukan jaminan ketersediaan;
                konfirmasi akhir dilakukan oleh petugas UDD. Darah diserahkan berdasarkan permintaan resmi dokter/rumah sakit.
            </p>

            <div class="flex flex-wrap gap-3">
                <a href="{{ route('public.schedules') }}" class="btn-primary">
                    <x-public.icon name="calendar" class="size-4" />
                    Ingin membantu? Jadwal donor
                </a>
            </div>
        </div>
    </section>

    @include('public.partials.stock-announcements', ['stockAnnouncements' => $stockAnnouncements ?? collect()])
</x-layouts.public>
