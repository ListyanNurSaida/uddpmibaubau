<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Settings\ApplyRuntimeSettings;
use App\Services\Settings\SettingsRepository;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan umum: profil UDD, aset identitas, sistem (zona waktu, format,
 * bahasa), identitas laporan, dan tampilan tabel global.
 */
class GeneralSettingController extends Controller
{
    public const ASSET_DISK = 'public';

    /**
     * Aset identitas yang dapat diunggah => [kunci pengaturan, label, mime yang diizinkan, ukuran maks KB].
     *
     * @var array<string, array{key: string, label: string, mimes: string, max: int}>
     */
    public const ASSETS = [
        'logo' => ['key' => 'udd.logo_path', 'label' => 'Logo utama', 'mimes' => 'png,jpg,jpeg,webp', 'max' => 1024],
        'logo_alt' => ['key' => 'udd.logo_alt_path', 'label' => 'Logo alternatif', 'mimes' => 'png,jpg,jpeg,webp', 'max' => 1024],
        'favicon' => ['key' => 'udd.favicon_path', 'label' => 'Favicon', 'mimes' => 'png,ico', 'max' => 256],
        'letterhead' => ['key' => 'udd.letterhead_path', 'label' => 'Kop surat', 'mimes' => 'png,jpg,jpeg', 'max' => 2048],
        'hero' => ['key' => 'udd.hero_image_path', 'label' => 'Foto utama landing page', 'mimes' => 'jpg,jpeg,webp', 'max' => 2048],
    ];

    /**
     * Pola format tanggal yang dapat dipilih.
     *
     * @var list<string>
     */
    public const DATE_FORMATS = ['j M Y', 'j F Y', 'd/m/Y', 'Y-m-d'];

    public function __construct(protected SettingsRepository $settings) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('udd-profile.view') || $request->user()->can('system-settings.view'), 403);

        $sample = Carbon::now();

        return Inertia::render('settings-admin/general', [
            'profile' => collect([
                'name', 'short_name', 'code', 'region', 'address', 'city', 'province', 'phone', 'emergency_phone',
                'whatsapp', 'email', 'website', 'operating_hours', 'map_query', 'footer_description',
            ])->mapWithKeys(fn (string $key) => [$key => config('udd.'.self::profileKey($key)) ?? ''])->all()
                + ['social' => collect(['instagram', 'facebook', 'tiktok', 'youtube'])->mapWithKeys(fn (string $key) => [$key => config("udd.social.{$key}") ?? ''])->all()],
            'assets' => collect(self::ASSETS)->map(fn (array $asset, string $name) => [
                'name' => $name,
                'label' => $asset['label'],
                'accept' => collect(explode(',', $asset['mimes']))->map(fn ($ext) => ".{$ext}")->implode(','),
                'max_kb' => $asset['max'],
                'url' => config($asset['key']) ? asset(config($asset['key'])) : null,
            ])->values(),
            'system' => [
                'timezone' => config('app.timezone'),
                'date_format' => config('udd.date_format'),
                'locale' => config('app.locale'),
                'report_header_title' => config('udd.report.header_title') ?? '',
                'report_footer_text' => config('udd.report.footer_text') ?? '',
                'report_show_logo' => (bool) config('udd.report.show_logo', true),
            ],
            'table' => [
                'per_page_options' => config('udd.table.per_page_options'),
                'default_per_page' => config('udd.table.default_per_page'),
                'allow_all' => (bool) config('udd.table.allow_all'),
                'max_rows' => config('udd.table.max_rows'),
            ],
            'options' => [
                'timezones' => collect(ApplyRuntimeSettings::TIMEZONES)->map(fn ($zone) => ['value' => $zone, 'label' => Format::timezoneAbbreviation($zone)." ({$zone})"]),
                'date_formats' => collect(self::DATE_FORMATS)->map(fn ($pattern) => ['value' => $pattern, 'label' => $sample->copy()->locale('id')->translatedFormat($pattern)]),
                'locales' => [['value' => 'id', 'label' => 'Bahasa Indonesia'], ['value' => 'en', 'label' => 'English (pesan sistem)']],
                'per_page' => [10, 25, 50, 100, 200],
            ],
            'can' => [
                'updateProfile' => $request->user()->can('udd-profile.update'),
                'updateSystem' => $request->user()->can('system-settings.update'),
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        Gate::authorize('udd-profile.update');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['required', 'string', 'max:60'],
            'code' => ['nullable', 'string', 'max:30'],
            'region' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'emergency_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'operating_hours' => ['nullable', 'string', 'max:150'],
            'map_query' => ['nullable', 'string', 'max:255'],
            'footer_description' => ['nullable', 'string', 'max:500'],
            'social' => ['array'],
            'social.*' => ['nullable', 'url:https', 'max:255'],
        ], attributes: [
            'name' => 'nama resmi', 'short_name' => 'nama singkat', 'code' => 'kode UDD', 'region' => 'wilayah', 'address' => 'alamat',
            'city' => 'kota', 'province' => 'provinsi', 'phone' => 'telepon', 'emergency_phone' => 'telepon darurat', 'whatsapp' => 'WhatsApp',
            'website' => 'situs web', 'operating_hours' => 'jam layanan', 'map_query' => 'kata kunci peta', 'footer_description' => 'deskripsi footer',
            'social.*' => 'tautan media sosial',
        ]);

        $values = collect($validated)->except('social')->mapWithKeys(fn ($value, $key) => ['udd.'.self::profileKey($key) => $value === '' ? null : $value])->all();

        foreach (['instagram', 'facebook', 'tiktok', 'youtube'] as $network) {
            $values["udd.social.{$network}"] = $validated['social'][$network] ?? null;
        }

        $this->settings->setMany($values, $request->user(), 'settings.udd_profile_updated');

        return back()->with('success', 'Profil UDD disimpan.');
    }

    /**
     * Alamat situs disimpan di udd.website_url karena udd.website dipakai
     * untuk konten website publik (Task 9).
     */
    protected static function profileKey(string $field): string
    {
        return $field === 'website' ? 'website_url' : $field;
    }

    public function uploadAsset(Request $request, string $asset): RedirectResponse
    {
        Gate::authorize('udd-profile.update');
        $definition = self::ASSETS[$asset] ?? abort(404);

        $request->validate([
            'file' => ['required', 'file', "mimes:{$definition['mimes']}", "max:{$definition['max']}"],
        ], attributes: ['file' => strtolower($definition['label'])]);

        $file = $request->file('file');
        $path = $file->storeAs('identity', $asset.'-'.Str::random(8).'.'.($file->extension() ?: 'png'), self::ASSET_DISK);

        $this->deleteStoredAsset(config($definition['key']));
        $this->settings->setMany([$definition['key'] => 'storage/'.$path], $request->user(), 'settings.asset_uploaded');

        return back()->with('success', "{$definition['label']} diperbarui.");
    }

    public function deleteAsset(Request $request, string $asset): RedirectResponse
    {
        Gate::authorize('udd-profile.update');
        $definition = self::ASSETS[$asset] ?? abort(404);

        $this->deleteStoredAsset(config($definition['key']));
        $this->settings->setMany([$definition['key'] => null], $request->user(), 'settings.asset_removed');

        return back()->with('success', "{$definition['label']} dihapus.");
    }

    public function updateSystem(Request $request): RedirectResponse
    {
        Gate::authorize('system-settings.update');

        $validated = $request->validate([
            'timezone' => ['required', Rule::in(ApplyRuntimeSettings::TIMEZONES)],
            'date_format' => ['required', Rule::in(self::DATE_FORMATS)],
            'locale' => ['required', Rule::in(['id', 'en'])],
            'report_header_title' => ['nullable', 'string', 'max:150'],
            'report_footer_text' => ['nullable', 'string', 'max:255'],
            'report_show_logo' => ['boolean'],
            'per_page_options' => ['required', 'array', 'min:1', 'max:6'],
            'per_page_options.*' => ['integer', 'distinct', Rule::in([10, 25, 50, 100, 200])],
            'default_per_page' => ['required', 'integer', 'in_array:per_page_options.*'],
            'allow_all' => ['boolean'],
            'max_rows' => ['required', 'integer', 'min:100', 'max:2000'],
        ], attributes: [
            'timezone' => 'zona waktu', 'date_format' => 'format tanggal', 'locale' => 'bahasa', 'per_page_options' => 'pilihan jumlah baris',
            'default_per_page' => 'jumlah baris bawaan', 'max_rows' => 'batas opsi Semua',
        ]);

        $this->settings->setMany([
            'system.timezone' => $validated['timezone'],
            'system.date_format' => $validated['date_format'],
            'system.locale' => $validated['locale'],
            'udd.report.header_title' => ($validated['report_header_title'] ?? null) ?: null,
            'udd.report.footer_text' => ($validated['report_footer_text'] ?? null) ?: null,
            'udd.report.show_logo' => (bool) ($validated['report_show_logo'] ?? true),
            'table.per_page_options' => collect($validated['per_page_options'])->map(fn ($value) => (int) $value)->sort()->values()->all(),
            'table.default_per_page' => (int) $validated['default_per_page'],
            'table.allow_all' => (bool) ($validated['allow_all'] ?? false),
            'table.max_rows' => (int) $validated['max_rows'],
        ], $request->user(), 'settings.system_updated');

        return back()->with('success', 'Pengaturan sistem disimpan.');
    }

    protected function deleteStoredAsset(?string $publicPath): void
    {
        if ($publicPath !== null && str_starts_with($publicPath, 'storage/identity/')) {
            Storage::disk(self::ASSET_DISK)->delete(Str::after($publicPath, 'storage/'));
        }
    }
}
