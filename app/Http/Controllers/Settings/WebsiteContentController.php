<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Konten halaman publik: profil, visi-misi, layanan, syarat & persiapan donor.
 */
class WebsiteContentController extends Controller
{
    public function __construct(protected SettingsRepository $settings) {}

    public function index(Request $request): Response
    {
        Gate::authorize('website-content.view');

        return Inertia::render('settings-admin/website', [
            'content' => [
                'about' => (string) config('udd.website.about'),
                'vision' => (string) config('udd.website.vision'),
                'mission' => implode("\n", (array) config('udd.website.mission')),
                'services' => collect((array) config('udd.website.services'))
                    ->map(fn ($service) => trim(($service['title'] ?? '').(filled($service['description'] ?? null) ? ' | '.$service['description'] : '')))
                    ->implode("\n"),
                'requirements' => implode("\n", (array) config('udd.website.requirements')),
                'preparation' => implode("\n", (array) config('udd.website.preparation')),
                'seo_meta_title' => (string) (config('udd.seo.meta_title') ?? ''),
                'seo_meta_description' => (string) (config('udd.seo.meta_description') ?? ''),
                'seo_meta_keywords' => (string) (config('udd.seo.meta_keywords') ?? ''),
                'banner_enabled' => (bool) config('udd.seo.banner_enabled', false),
                'banner_text' => (string) (config('udd.seo.banner_text') ?? ''),
                'banner_url' => (string) (config('udd.seo.banner_url') ?? ''),
            ],
            'can' => ['update' => $request->user()->can('website-content.update')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('website-content.update');
        $validated = $request->validate([
            'about' => ['nullable', 'string', 'max:5000'],
            'vision' => ['nullable', 'string', 'max:1000'],
            'mission' => ['nullable', 'string', 'max:3000'],
            'services' => ['nullable', 'string', 'max:5000'],
            'requirements' => ['nullable', 'string', 'max:3000'],
            'preparation' => ['nullable', 'string', 'max:3000'],
            'seo_meta_title' => ['nullable', 'string', 'max:150'],
            'seo_meta_description' => ['nullable', 'string', 'max:320'],
            'seo_meta_keywords' => ['nullable', 'string', 'max:255'],
            'banner_enabled' => ['boolean'],
            'banner_text' => ['nullable', 'string', 'max:250'],
            'banner_url' => ['nullable', 'string', 'max:255'],
        ], attributes: [
            'about' => 'profil', 'vision' => 'visi', 'mission' => 'misi', 'services' => 'layanan',
            'requirements' => 'persyaratan donor', 'preparation' => 'persiapan donor',
            'seo_meta_title' => 'judul SEO', 'seo_meta_description' => 'deskripsi SEO',
            'seo_meta_keywords' => 'kata kunci SEO', 'banner_text' => 'teks banner landing page', 'banner_url' => 'tautan banner',
        ]);

        $services = collect($this->lines($validated['services'] ?? null))->map(function (string $line) {
            [$title, $description] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);

            return ['title' => Str::limit($title, 100, ''), 'description' => $description ? Str::limit($description, 300, '') : null];
        })->values()->all();

        $this->settings->setMany([
            'udd.website.about' => filled($validated['about'] ?? null) ? trim($validated['about']) : null,
            'udd.website.vision' => filled($validated['vision'] ?? null) ? trim($validated['vision']) : null,
            'udd.website.mission' => $this->lines($validated['mission'] ?? null),
            'udd.website.services' => $services,
            'udd.website.requirements' => $this->lines($validated['requirements'] ?? null),
            'udd.website.preparation' => $this->lines($validated['preparation'] ?? null),
            'udd.seo.meta_title' => filled($validated['seo_meta_title'] ?? null) ? trim($validated['seo_meta_title']) : null,
            'udd.seo.meta_description' => filled($validated['seo_meta_description'] ?? null) ? trim($validated['seo_meta_description']) : null,
            'udd.seo.meta_keywords' => filled($validated['seo_meta_keywords'] ?? null) ? trim($validated['seo_meta_keywords']) : null,
            'udd.seo.banner_enabled' => (bool) ($validated['banner_enabled'] ?? false),
            'udd.seo.banner_text' => filled($validated['banner_text'] ?? null) ? trim($validated['banner_text']) : null,
            'udd.seo.banner_url' => filled($validated['banner_url'] ?? null) ? trim($validated['banner_url']) : null,
        ], $request->user(), 'settings.website_content_updated');

        return back()->with('success', 'Konten website disimpan.');
    }

    /**
     * Satu baris = satu butir.
     *
     * @return list<string>
     */
    protected function lines(?string $value): array
    {
        return collect(preg_split('/\R/', (string) $value))->map(fn (string $line) => trim(ltrim(trim($line), '-•*')))->filter()->take(20)->values()->all();
    }
}
