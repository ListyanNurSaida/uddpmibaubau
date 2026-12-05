<?php

namespace App\Http\Controllers\Settings;

use App\Data\Messaging\OutgoingMessage;
use App\Data\Messaging\SendResult;
use App\Http\Controllers\Controller;
use App\Models\MessagingChannel;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\ProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Konfigurasi gateway WhatsApp/SMS. Nilai rahasia tidak pernah dikirim ke browser.
 */
class MessagingSettingController extends Controller
{
    public function __construct(
        protected ProviderRegistry $registry,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('messaging-settings.view');
        $drivers = $this->registry->drivers();
        $stored = MessagingChannel::query()->with('editor:id,name')->get()->keyBy('channel');

        return Inertia::render('settings-admin/messaging', [
            'channels' => collect(config('messaging.channels'))->map(function (string $label, string $code) use ($stored, $drivers) {
                $channel = $stored->get($code);
                $fields = $channel ? ($drivers[$channel->driver]['fields'] ?? []) : [];

                return [
                    'channel' => $code,
                    'label' => $label,
                    'configured' => $channel !== null,
                    'driver' => $channel?->driver,
                    'sender' => $channel?->sender,
                    'is_active' => (bool) $channel?->is_active,
                    'usable' => (bool) $channel?->isUsable(),
                    // Nilai select (bukan rahasia) boleh ditampilkan; nilai secret hanya status "tersimpan".
                    'values' => collect($fields)->map(fn (array $field, string $key) => $field['type'] === 'secret'
                        ? ['stored' => filled($channel?->credentials[$key] ?? null)]
                        : ['value' => $channel?->credentials[$key] ?? null])->all(),
                    'last_test_at' => $channel?->last_test_at?->toIso8601String(),
                    'last_test_status' => $channel?->last_test_status,
                    'last_test_message' => $channel?->last_test_message,
                    'updated_by' => $channel?->editor?->name,
                    'updated_at' => $channel?->updated_at?->toIso8601String(),
                ];
            })->values(),
            'drivers' => $drivers,
            'production' => app()->isProduction(),
            'mockAllowedInProduction' => (bool) config('messaging.allow_mock_in_production'),
            'can' => ['update' => $request->user()->can('messaging-settings.update')],
        ]);
    }

    public function update(Request $request, string $channel): RedirectResponse
    {
        Gate::authorize('messaging-settings.update');
        abort_unless(array_key_exists($channel, config('messaging.channels')), 404);
        $drivers = $this->registry->drivers();

        $validated = $request->validate([
            'driver' => ['required', Rule::in(array_keys($drivers))],
            'sender' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
            'credentials' => ['array'],
        ], attributes: ['driver' => 'provider', 'sender' => 'pengirim']);

        $driver = $drivers[$validated['driver']];
        abort_unless(in_array($channel, $driver['channels'], true), 422, 'Provider ini tidak mendukung kanal tersebut.');

        if ($driver['simulation'] && ($validated['is_active'] ?? false) && app()->isProduction() && ! config('messaging.allow_mock_in_production')) {
            throw ValidationException::withMessages(['driver' => 'Provider uji (mock) tidak boleh diaktifkan di production.']);
        }

        $model = MessagingChannel::query()->firstOrNew(['channel' => $channel]);
        $existing = $model->driver === $validated['driver'] ? ($model->credentials ?? []) : [];
        $credentials = [];

        foreach ($driver['fields'] as $key => $field) {
            $input = $validated['credentials'][$key] ?? null;
            // Field rahasia yang dikosongkan berarti "tetap gunakan nilai tersimpan".
            $value = ($field['type'] === 'secret' && blank($input)) ? ($existing[$key] ?? null) : $input;

            if ($field['type'] === 'select' && filled($value) && ! array_key_exists($value, $field['options'] ?? [])) {
                throw ValidationException::withMessages(["credentials.{$key}" => "Pilihan {$field['label']} tidak valid."]);
            }

            if (($field['required'] ?? false) && blank($value)) {
                throw ValidationException::withMessages(["credentials.{$key}" => "{$field['label']} wajib diisi."]);
            }

            $credentials[$key] = $value;
        }

        $before = ['driver' => $model->driver, 'sender' => $model->sender, 'is_active' => $model->is_active];
        $model->fill([
            'driver' => $validated['driver'],
            'sender' => $validated['sender'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'credentials' => $credentials,
            'updated_by' => $request->user()->id,
        ])->save();

        // Kredensial tidak dicatat; cukup daftar field yang berubah.
        $this->auditLogger->log('messaging_channels.updated', $model, $before, [
            'driver' => $model->driver, 'sender' => $model->sender, 'is_active' => $model->is_active,
        ], metadata: ['credential_fields' => array_keys($credentials)]);

        return back()->with('success', 'Gateway '.config("messaging.channels.{$channel}").' disimpan.');
    }

    /**
     * Kirim pesan uji langsung (tanpa antrean) ke nomor yang diketik petugas.
     */
    public function test(Request $request, string $channel): RedirectResponse
    {
        Gate::authorize('messaging-settings.update');
        $model = MessagingChannel::query()->where('channel', $channel)->firstOrFail();
        $validated = $request->validate(['phone' => ['required', 'string', 'max:30']], attributes: ['phone' => 'nomor uji']);
        $phone = PhoneNumber::international($validated['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Nomor uji tidak valid.']);
        }

        $class = $model->driverClass();

        if ($class === null || ($class::isSimulation() && app()->isProduction() && ! config('messaging.allow_mock_in_production'))) {
            throw ValidationException::withMessages(['phone' => 'Provider tidak tersedia di lingkungan ini.']);
        }

        $key = 'messaging-test:'.$request->user()->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['phone' => 'Terlalu banyak uji kirim. Coba lagi beberapa menit lagi.']);
        }

        RateLimiter::hit($key, 600);

        try {
            $result = $this->registry->make($model)->send(new OutgoingMessage($channel, $phone, 'Pesan uji dari '.config('udd.name').'. Abaikan pesan ini.', reference: 'TEST'));
        } catch (Throwable $exception) {
            report($exception);
            $result = SendResult::failed('Kesalahan saat menghubungi gateway.', retryable: false);
        }

        $model->forceFill([
            'last_test_at' => now(),
            'last_test_status' => $result->success ? 'success' : 'failed',
            'last_test_message' => $result->success ? "ID provider: {$result->providerMessageId}" : $result->error,
        ])->save();

        $this->auditLogger->log('messaging_channels.tested', $model, metadata: ['to' => PhoneNumber::mask($phone), 'success' => $result->success, 'error' => $result->error]);

        return back()->with($result->success ? 'success' : 'error', $result->success ? 'Uji kirim berhasil.' : "Uji kirim gagal: {$result->error}");
    }
}
