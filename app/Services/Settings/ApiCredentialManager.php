<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Pengelolaan kredensial integrasi API dengan enkripsi Laravel Crypt.
 * Rahasia tidak pernah dikembalikan dalam bentuk plaintext maupun ditulis ke audit log.
 */
class ApiCredentialManager
{
    public const PROVIDERS = [
        'simrs_bridge' => [
            'name' => 'Integrasi SIMRS Rumah Sakit',
            'description' => 'Endpoint jembatan permintaan darah dan konfirmasi pemakaian antar sistem RS.',
        ],
        'satusehat' => [
            'name' => 'SatuSehat / Kemenkes Bridge',
            'description' => 'Kredensial klien untuk sinkronisasi faskes atau rujukan nasional bila diaktifkan.',
        ],
        'whatsapp_webhook' => [
            'name' => 'Webhook Status Pesan WhatsApp/SMS',
            'description' => 'Rahasia verifikasi tanda tangan webhook callback dari gateway pesan.',
        ],
        'custom_api' => [
            'name' => 'Klien API Eksternal Lainnya',
            'description' => 'Kredensial integrasi API resmi lain yang disetujui pimpinan UDD.',
        ],
    ];

    public function __construct(
        protected SettingsRepository $settings,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listSafe(): array
    {
        $all = $this->settings->all();

        return collect(self::PROVIDERS)->map(function (array $meta, string $key) use ($all): array {
            $prefix = "api_integrations.{$key}";
            $config = (array) ($all[$prefix] ?? []);

            return [
                'provider' => $key,
                'name' => $meta['name'],
                'description' => $meta['description'],
                'enabled' => (bool) ($config['enabled'] ?? false),
                'endpoint_url' => (string) ($config['endpoint_url'] ?? ''),
                'auth_type' => (string) ($config['auth_type'] ?? 'bearer'),
                'has_api_key' => filled($config['api_key_encrypted'] ?? null),
                'api_key_masked' => $config['api_key_masked'] ?? null,
                'has_webhook_secret' => filled($config['webhook_secret_encrypted'] ?? null),
                'webhook_secret_masked' => $config['webhook_secret_masked'] ?? null,
                'updated_at' => $config['updated_at'] ?? null,
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(string $provider, array $data, User $actor): void
    {
        abort_unless(array_key_exists($provider, self::PROVIDERS), 404);

        $settingKey = "api_integrations.{$provider}";
        $existing = (array) $this->settings->get($settingKey, []);

        $apiKeyEncrypted = $existing['api_key_encrypted'] ?? null;
        $apiKeyMasked = $existing['api_key_masked'] ?? null;
        $rotatedApiKey = false;

        if (filled($data['api_key'] ?? null)) {
            $plain = trim((string) $data['api_key']);
            $apiKeyEncrypted = Crypt::encryptString($plain);
            $apiKeyMasked = $this->mask($plain);
            $rotatedApiKey = true;
        }

        $webhookEncrypted = $existing['webhook_secret_encrypted'] ?? null;
        $webhookMasked = $existing['webhook_secret_masked'] ?? null;
        $rotatedWebhook = false;

        if (filled($data['webhook_secret'] ?? null)) {
            $plainWebhook = trim((string) $data['webhook_secret']);
            $webhookEncrypted = Crypt::encryptString($plainWebhook);
            $webhookMasked = $this->mask($plainWebhook);
            $rotatedWebhook = true;
        }

        $payload = [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'endpoint_url' => filled($data['endpoint_url'] ?? null) ? trim((string) $data['endpoint_url']) : null,
            'auth_type' => (string) ($data['auth_type'] ?? 'bearer'),
            'api_key_encrypted' => $apiKeyEncrypted,
            'api_key_masked' => $apiKeyMasked,
            'webhook_secret_encrypted' => $webhookEncrypted,
            'webhook_secret_masked' => $webhookMasked,
            'updated_at' => now()->toIso8601String(),
            'updated_by' => $actor->id,
        ];

        DB::transaction(function () use ($settingKey, $payload, $existing, $provider, $rotatedApiKey, $rotatedWebhook, $actor): void {
            Setting::query()->updateOrCreate(['key' => $settingKey], ['value' => $payload, 'updated_by' => $actor->id]);

            $this->auditLogger->log(
                'settings.api_credential_updated',
                oldValues: [
                    'provider' => $provider,
                    'enabled' => (bool) ($existing['enabled'] ?? false),
                    'endpoint_url' => $existing['endpoint_url'] ?? null,
                    'api_key_masked' => $existing['api_key_masked'] ?? null,
                ],
                newValues: [
                    'provider' => $provider,
                    'enabled' => $payload['enabled'],
                    'endpoint_url' => $payload['endpoint_url'],
                    'api_key_masked' => $payload['api_key_masked'],
                    'rotated_api_key' => $rotatedApiKey,
                    'rotated_webhook_secret' => $rotatedWebhook,
                ],
            );
        });

        $this->settings->flush();
    }

    public function decryptSecret(string $provider, string $field = 'api_key_encrypted'): ?string
    {
        $config = (array) $this->settings->get("api_integrations.{$provider}", []);
        $cipher = $config[$field] ?? null;

        return filled($cipher) ? Crypt::decryptString((string) $cipher) : null;
    }

    private function mask(string $secret): string
    {
        $length = strlen($secret);
        if ($length <= 4) {
            return str_repeat('•', max(4, $length));
        }

        return str_repeat('•', min(8, $length - 4)).substr($secret, -4);
    }
}
