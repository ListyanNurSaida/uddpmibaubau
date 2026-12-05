@php
    use App\Support\Format;

    $tones = [
        'info' => 'bg-sky-50 text-sky-900 border-sky-200',
        'warning' => 'bg-amber-50 text-amber-900 border-amber-200',
        'success' => 'bg-stock-safe-bg text-green-900 border-green-200',
        'neutral' => 'bg-slate-50 text-slate-800 border-slate-200',
        'danger' => 'bg-stock-critical-bg text-red-900 border-red-200',
    ];
@endphp

<x-layouts.public title="Cek Status Permintaan Darah" robots="noindex, nofollow">
    <x-public.page-hero title="Cek Status Permintaan" eyebrow="Layanan Darah" description="Masukkan nomor permintaan dan 4 digit terakhir nomor telepon yang Anda isi di formulir." />

    <section class="bg-surface py-12 md:py-16">
        <div class="container-public grid max-w-2xl gap-6">
            @if ($result)
                <div class="card grid gap-3 border p-6 {{ $tones[$result['tone']] ?? $tones['neutral'] }}" role="status">
                    <p class="text-sm">Permintaan <span class="font-mono font-semibold">{{ $result['request_number'] }}</span>
                        @if ($result['submitted_at']) · diajukan {{ Format::dateTime(\Illuminate\Support\Carbon::parse($result['submitted_at'])) }} @endif
                    </p>
                    <p class="text-2xl font-bold">{{ $result['label'] }}</p>
                    <p class="text-sm">{{ $result['description'] }}</p>
                </div>
            @endif

            <form method="POST" action="{{ route('public.blood-request.lookup') }}" class="card grid gap-4 p-6 md:p-8" novalidate>
                @csrf
                <div class="hidden" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
                </div>
                @if ($errors->any())
                    <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
                @endif
                <div>
                    <label for="request_number" class="form-label">Nomor permintaan</label>
                    <input type="text" name="request_number" id="request_number" value="{{ old('request_number') }}" class="form-field font-mono uppercase" maxlength="30" required placeholder="PMT2611xxxx">
                </div>
                <div>
                    <label for="phone_last4" class="form-label">4 digit terakhir nomor telepon</label>
                    <input type="text" name="phone_last4" id="phone_last4" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="form-field w-32 font-mono" required autocomplete="off">
                </div>
                <button type="submit" class="btn-primary justify-self-start">CEK STATUS</button>
                <p class="text-xs text-slate-500">Demi privasi pasien, halaman ini hanya menampilkan status umum. Rincian klinis disampaikan oleh rumah sakit yang merawat.</p>
            </form>
        </div>
    </section>
</x-layouts.public>
