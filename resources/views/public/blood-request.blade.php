@php
    $phone = config('udd.emergency_phone') ?: config('udd.phone');
    $oldItems = old('items', [[], [], []]);
    $oldItems = array_pad(array_values($oldItems), 3, []);
@endphp

<x-layouts.public
    title="Permintaan Darah"
    description="Formulir pengajuan permintaan darah ke {{ config('udd.name') }}. Pengajuan diverifikasi petugas dan bukan jaminan ketersediaan."
>
    <section class="relative isolate overflow-hidden pt-28 pb-16 md:pt-32">
        <div class="hero-fallback absolute inset-0 -z-20" aria-hidden="true"></div>
        <div class="hero-overlay absolute inset-0 -z-10" aria-hidden="true"></div>
        <div class="container-public">
            <p class="text-sm font-semibold tracking-wider text-red-200 uppercase">Layanan Darah</p>
            <h1 class="mt-2 text-3xl font-bold text-white md:text-4xl">Formulir Permintaan Darah</h1>
            <p class="mt-3 max-w-2xl text-slate-200">
                Untuk keluarga pasien atau rumah sakit yang belum memiliki akun portal. Permintaan akan diverifikasi petugas {{ config('udd.short_name') }} sebelum diproses.
            </p>
        </div>
    </section>

    <section class="bg-surface py-10 md:py-14">
        <div class="container-public grid gap-8 lg:grid-cols-[1fr_340px]">
            <form method="POST" action="{{ route('public.blood-request.store') }}" enctype="multipart/form-data" class="card grid gap-8 p-6 md:p-8" novalidate>
                @csrf

                @if ($errors->any())
                    <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                        <p class="font-semibold">Periksa kembali isian berikut:</p>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Honeypot anti-bot; dibiarkan kosong oleh manusia. --}}
                <div class="hidden" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
                </div>

                <fieldset class="grid gap-4 md:grid-cols-2">
                    <legend class="text-heading mb-2 text-lg font-semibold">Rumah sakit &amp; pasien</legend>
                    <div>
                        <label for="hospital_id" class="form-label">Rumah sakit tempat pasien dirawat</label>
                        <select name="hospital_id" id="hospital_id" class="form-field">
                            <option value="">Pilih rumah sakit…</option>
                            @foreach ($hospitals as $hospital)
                                <option value="{{ $hospital->id }}" @selected(old('hospital_id') == $hospital->id)>{{ $hospital->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="hospital_name" class="form-label">Atau tulis nama rumah sakit</label>
                        <input type="text" name="hospital_name" id="hospital_name" value="{{ old('hospital_name') }}" class="form-field" maxlength="200" placeholder="Bila tidak ada di daftar">
                    </div>
                    <div>
                        <label for="patient_reference" class="form-label">No. rekam medis / registrasi RS</label>
                        <input type="text" name="patient_reference" id="patient_reference" value="{{ old('patient_reference') }}" class="form-field" maxlength="60" autocomplete="off">
                        <p class="mt-1 text-xs text-slate-500">Tidak perlu menulis nama lengkap pasien.</p>
                    </div>
                    <div>
                        <label for="patient_initials" class="form-label">Inisial pasien</label>
                        <input type="text" name="patient_initials" id="patient_initials" value="{{ old('patient_initials') }}" class="form-field" maxlength="10">
                    </div>
                    <div>
                        <label for="ward" class="form-label">Ruang perawatan</label>
                        <input type="text" name="ward" id="ward" value="{{ old('ward') }}" class="form-field" maxlength="100">
                    </div>
                    <div>
                        <label for="urgency" class="form-label">Urgensi *</label>
                        <select name="urgency" id="urgency" class="form-field" required>
                            @foreach ($urgencies as $value => $label)
                                <option value="{{ $value }}" @selected(old('urgency', 'urgent') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="needed_at" class="form-label">Dibutuhkan pada</label>
                        <input type="datetime-local" name="needed_at" id="needed_at" value="{{ old('needed_at') }}" class="form-field">
                    </div>
                </fieldset>

                <fieldset class="grid gap-3">
                    <legend class="text-heading mb-2 text-lg font-semibold">Kebutuhan darah</legend>
                    <p class="text-sm">Isi sesuai formulir permintaan dari dokter/rumah sakit. Baris yang tidak dipakai biarkan kosong.</p>
                    @foreach ($oldItems as $index => $item)
                        <div class="grid gap-3 rounded-xl border border-divider p-3 sm:grid-cols-[1fr_90px_110px_90px]">
                            <div>
                                <label for="items-{{ $index }}-type" class="form-label">Komponen{{ $index === 0 ? ' *' : '' }}</label>
                                <select name="items[{{ $index }}][component_type_id]" id="items-{{ $index }}-type" class="form-field">
                                    <option value="">—</option>
                                    @foreach ($components as $component)
                                        <option value="{{ $component->id }}" @selected(($item['component_type_id'] ?? null) == $component->id)>{{ $component->code }} — {{ $component->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="items-{{ $index }}-abo" class="form-label">Gol.</label>
                                <select name="items[{{ $index }}][abo]" id="items-{{ $index }}-abo" class="form-field">
                                    <option value="">—</option>
                                    @foreach (config('stock.abo') as $abo)
                                        <option value="{{ $abo }}" @selected(($item['abo'] ?? null) === $abo)>{{ $abo }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="items-{{ $index }}-rh" class="form-label">Rhesus</label>
                                <select name="items[{{ $index }}][rh]" id="items-{{ $index }}-rh" class="form-field">
                                    <option value="">—</option>
                                    @foreach (config('stock.rh') as $value => $label)
                                        <option value="{{ $value }}" @selected(($item['rh'] ?? null) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="items-{{ $index }}-qty" class="form-label">Kantong</label>
                                <input type="number" min="1" max="10" name="items[{{ $index }}][quantity]" id="items-{{ $index }}-qty" value="{{ $item['quantity'] ?? '' }}" class="form-field">
                            </div>
                        </div>
                    @endforeach
                </fieldset>

                <fieldset class="grid gap-4 md:grid-cols-2">
                    <legend class="text-heading mb-2 text-lg font-semibold">Pemohon</legend>
                    <div>
                        <label for="requester_name" class="form-label">Nama pemohon *</label>
                        <input type="text" name="requester_name" id="requester_name" value="{{ old('requester_name') }}" class="form-field" maxlength="150" required autocomplete="name">
                    </div>
                    <div>
                        <label for="requester_relation" class="form-label">Hubungan dengan pasien *</label>
                        <input type="text" name="requester_relation" id="requester_relation" value="{{ old('requester_relation') }}" class="form-field" maxlength="60" required placeholder="Contoh: anak, suami, petugas RS">
                    </div>
                    <div>
                        <label for="requester_phone" class="form-label">Nomor telepon/WhatsApp *</label>
                        <input type="tel" name="requester_phone" id="requester_phone" value="{{ old('requester_phone') }}" class="form-field" maxlength="30" required autocomplete="tel">
                    </div>
                    <div>
                        <label for="attachments" class="form-label">Foto/PDF formulir permintaan dokter</label>
                        <input type="file" name="attachments[]" id="attachments" multiple accept=".pdf,image/png,image/jpeg" class="form-field file:mr-3 file:rounded-full file:border-0 file:bg-pmi-tint file:px-3 file:py-1 file:text-xs file:font-semibold file:text-pmi-red">
                        <p class="mt-1 text-xs text-slate-500">Maksimal 5 berkas, masing-masing 4 MB.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="notes" class="form-label">Catatan</label>
                        <textarea name="notes" id="notes" rows="3" class="form-field" maxlength="1000">{{ old('notes') }}</textarea>
                    </div>
                </fieldset>

                <label class="flex items-start gap-3 rounded-xl bg-pmi-tint/60 p-4 text-sm">
                    <input type="checkbox" name="consent" value="1" class="accent-pmi-red mt-0.5 size-4" @checked(old('consent'))>
                    <span>
                        Saya menyetujui data di atas diproses {{ config('udd.name') }} untuk keperluan pelayanan darah, dan memahami bahwa
                        <strong>pengajuan ini bukan jaminan ketersediaan darah</strong>. Petugas akan menghubungi melalui nomor yang saya cantumkan.
                    </span>
                </label>

                <div class="flex flex-wrap items-center gap-4">
                    <button type="submit" class="btn-primary">
                        <x-public.icon name="droplet" class="size-4" />
                        KIRIM PERMINTAAN
                    </button>
                    <a href="{{ route('home') }}" class="text-sm font-medium hover:underline">Kembali ke beranda</a>
                </div>
            </form>

            <aside class="grid content-start gap-4">
                @if ($phone)
                    <div class="card p-6">
                        <p class="text-pmi-red flex items-center gap-2 text-sm font-semibold uppercase">
                            <x-public.icon name="phone" class="size-4" /> Kondisi gawat darurat
                        </p>
                        <p class="mt-2 text-sm">Jangan menunggu formulir. Hubungi petugas UDD langsung:</p>
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="text-heading mt-2 block text-2xl font-bold">{{ $phone }}</a>
                    </div>
                @endif
                <div class="card p-6 text-sm">
                    <p class="text-heading font-semibold">Yang perlu diketahui</p>
                    <ul class="mt-2 grid list-disc gap-1.5 pl-5">
                        <li>Darah hanya diserahkan berdasarkan permintaan resmi dari dokter/rumah sakit.</li>
                        <li>Petugas akan memverifikasi permintaan dan menghubungi Anda.</li>
                        <li>Uji kecocokan dan pemilihan kantong dilakukan petugas sesuai prosedur.</li>
                        <li>Simpan nomor permintaan yang muncul setelah formulir terkirim.</li>
                    </ul>
                </div>
            </aside>
        </div>
    </section>
</x-layouts.public>
