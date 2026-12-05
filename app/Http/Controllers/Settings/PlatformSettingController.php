<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Settings\ApiCredentialManager;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan platform terpusat: preset & dimensi publikasi, kebijakan ekspor,
 * kebijakan backup & retensi, retensi audit data, dan kredensial API terenkripsi.
 */
class PlatformSettingController extends Controller
{
    public function __construct(
        protected SettingsRepository $settings,
        protected ApiCredentialManager $credentials,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $user->can('system-settings.view') || $user->can('api-integrations.view') || $user->can('backup-settings.view'),
            403,
        );

        return Inertia::render('settings-admin/platform', [
            'publications' => [
                'default_preset' => (string) config('publications.default_preset', 'instagram_square'),
                'min_px' => (int) config('publications.dimensions.min_px', 320),
                'max_px' => (int) config('publications.dimensions.max_px', 4096),
                'jpg_quality' => (int) config('publications.export.jpg_quality', 92),
                'png_compression' => (int) config('publications.export.png_compression', 6),
                'presets' => collect((array) config('publications.presets', []))->map(fn (array $preset, string $key) => [
                    'value' => $key,
                    'label' => $preset['label'].' ('.$preset['width_px'].'×'.$preset['height_px'].')',
                ])->values()->all(),
            ],
            'exports' => [
                'queue_threshold' => (int) config('reporting.queue_threshold', 500),
                'export_retention_days' => (int) config('reporting.export_retention_days', 7),
                'max_range_days' => (int) config('reporting.max_range_days', 366),
                'default_format' => (string) config('reporting.default_format', 'xlsx'),
                'csv_delimiter' => (string) config('reporting.csv_delimiter', ';'),
                'pdf_orientation' => (string) config('reporting.pdf_orientation', 'portrait'),
            ],
            'backup' => [
                'auto_enabled' => (bool) config('udd.backup.auto_enabled', true),
                'schedule_frequency' => (string) config('udd.backup.schedule_frequency', 'daily'),
                'schedule_time' => (string) config('udd.backup.schedule_time', '02:00'),
                'daily_retention_days' => (int) config('udd.backup.daily_retention_days', 7),
                'weekly_retention_weeks' => (int) config('udd.backup.weekly_retention_weeks', 4),
                'monthly_retention_months' => (int) config('udd.backup.monthly_retention_months', 6),
                'compress' => (bool) config('udd.backup.compress', true),
                'include_media' => (bool) config('udd.backup.include_media', true),
                'offsite_enabled' => (bool) config('udd.backup.offsite_enabled', false),
                'offsite_label' => (string) (config('udd.backup.offsite_label') ?? ''),
            ],
            'audit' => [
                'retention_days' => (int) config('udd.audit.retention_days', 365),
                'log_exports' => (bool) config('udd.audit.log_exports', true),
                'log_sensitive_views' => (bool) config('udd.audit.log_sensitive_views', true),
            ],
            'integrations' => $user->can('api-integrations.view') ? $this->credentials->listSafe() : [],
            'can' => [
                'updateSystem' => $user->can('system-settings.update'),
                'viewBackup' => $user->can('backup-settings.view') || $user->can('system-settings.view'),
                'updateBackup' => $user->can('backup-settings.update') || $user->can('system-settings.update'),
                'viewIntegrations' => $user->can('api-integrations.view'),
                'updateIntegrations' => $user->can('api-integrations.update'),
            ],
        ]);
    }

    public function updatePublications(Request $request): RedirectResponse
    {
        Gate::authorize('system-settings.update');

        $validated = $request->validate([
            'default_preset' => ['required', Rule::in(array_keys((array) config('publications.presets', [])))],
            'min_px' => ['required', 'integer', 'min:100', 'max:2000'],
            'max_px' => ['required', 'integer', 'gte:min_px', 'max:8192'],
            'jpg_quality' => ['required', 'integer', 'min:50', 'max:100'],
            'png_compression' => ['required', 'integer', 'min:0', 'max:9'],
        ]);

        $this->settings->setMany([
            'publications.default_preset' => $validated['default_preset'],
            'publications.dimensions.min_px' => (int) $validated['min_px'],
            'publications.dimensions.max_px' => (int) $validated['max_px'],
            'publications.export.jpg_quality' => (int) $validated['jpg_quality'],
            'publications.export.png_compression' => (int) $validated['png_compression'],
        ], $request->user(), 'settings.publication_settings_updated');

        return back()->with('success', 'Pengaturan publikasi disimpan.');
    }

    public function updateExports(Request $request): RedirectResponse
    {
        Gate::authorize('system-settings.update');

        $validated = $request->validate([
            'queue_threshold' => ['required', 'integer', 'min:50', 'max:50000'],
            'export_retention_days' => ['required', 'integer', 'min:1', 'max:90'],
            'max_range_days' => ['required', 'integer', 'min:7', 'max:1095'],
            'default_format' => ['required', Rule::in(['xlsx', 'pdf', 'csv'])],
            'csv_delimiter' => ['required', Rule::in([';', ','])],
            'pdf_orientation' => ['required', Rule::in(['portrait', 'landscape'])],
        ]);

        $this->settings->setMany([
            'reporting.queue_threshold' => (int) $validated['queue_threshold'],
            'reporting.export_retention_days' => (int) $validated['export_retention_days'],
            'reporting.max_range_days' => (int) $validated['max_range_days'],
            'reporting.default_format' => $validated['default_format'],
            'reporting.csv_delimiter' => $validated['csv_delimiter'],
            'reporting.pdf_orientation' => $validated['pdf_orientation'],
        ], $request->user(), 'settings.export_settings_updated');

        return back()->with('success', 'Pengaturan ekspor disimpan.');
    }

    public function updateBackup(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('backup-settings.update') || $request->user()->can('system-settings.update'), 403);

        $validated = $request->validate([
            'auto_enabled' => ['boolean'],
            'schedule_frequency' => ['required', Rule::in(['daily', 'weekly'])],
            'schedule_time' => ['required', 'date_format:H:i'],
            'daily_retention_days' => ['required', 'integer', 'min:1', 'max:90'],
            'weekly_retention_weeks' => ['required', 'integer', 'min:1', 'max:52'],
            'monthly_retention_months' => ['required', 'integer', 'min:1', 'max:60'],
            'compress' => ['boolean'],
            'include_media' => ['boolean'],
            'offsite_enabled' => ['boolean'],
            'offsite_label' => ['nullable', 'string', 'max:150'],
        ]);

        $this->settings->setMany([
            'udd.backup.auto_enabled' => (bool) ($validated['auto_enabled'] ?? false),
            'udd.backup.schedule_frequency' => $validated['schedule_frequency'],
            'udd.backup.schedule_time' => $validated['schedule_time'],
            'udd.backup.daily_retention_days' => (int) $validated['daily_retention_days'],
            'udd.backup.weekly_retention_weeks' => (int) $validated['weekly_retention_weeks'],
            'udd.backup.monthly_retention_months' => (int) $validated['monthly_retention_months'],
            'udd.backup.compress' => (bool) ($validated['compress'] ?? true),
            'udd.backup.include_media' => (bool) ($validated['include_media'] ?? true),
            'udd.backup.offsite_enabled' => (bool) ($validated['offsite_enabled'] ?? false),
            'udd.backup.offsite_label' => filled($validated['offsite_label'] ?? null) ? trim($validated['offsite_label']) : null,
        ], $request->user(), 'settings.backup_policy_updated');

        return back()->with('success', 'Kebijakan backup dan retensi disimpan.');
    }

    public function updateAudit(Request $request): RedirectResponse
    {
        Gate::authorize('system-settings.update');

        $validated = $request->validate([
            'retention_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'log_exports' => ['boolean'],
            'log_sensitive_views' => ['boolean'],
        ]);

        $this->settings->setMany([
            'udd.audit.retention_days' => (int) $validated['retention_days'],
            'udd.audit.log_exports' => (bool) ($validated['log_exports'] ?? true),
            'udd.audit.log_sensitive_views' => (bool) ($validated['log_sensitive_views'] ?? true),
        ], $request->user(), 'settings.audit_policy_updated');

        return back()->with('success', 'Kebijakan audit dan retensi data disimpan.');
    }

    public function updateIntegration(Request $request, string $provider): RedirectResponse
    {
        Gate::authorize('api-integrations.update');

        $validated = $request->validate([
            'enabled' => ['boolean'],
            'endpoint_url' => ['nullable', 'url', 'max:255'],
            'auth_type' => ['required', Rule::in(['bearer', 'api_key', 'basic'])],
            'api_key' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
        ], attributes: [
            'endpoint_url' => 'URL endpoint',
            'auth_type' => 'metode autentikasi',
            'api_key' => 'kunci API',
            'webhook_secret' => 'rahasia webhook',
        ]);

        $this->credentials->save($provider, $validated, $request->user());

        return back()->with('success', 'Kredensial integrasi API disimpan terenkripsi.');
    }
}
