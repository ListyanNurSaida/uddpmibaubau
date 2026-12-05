<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Mengirim Web Push terenkripsi ke layanan push browser (FCM, Mozilla, Apple, dll.).
 */
class WebPushSender
{
    public function __construct(protected PayloadEncryptor $encryptor) {}

    public static function configured(): bool
    {
        return filled(config('push.vapid.public_key')) && filled(config('push.vapid.private_key'));
    }

    /**
     * @param  array<string, mixed>  $payload  isi minimal (judul, isi, url, tag)
     * @return array{ok: bool, status: int|null, error: string|null, removed: bool}
     */
    public function send(PushSubscription $subscription, array $payload, string $urgency = 'normal'): array
    {
        try {
            $body = $this->encryptor->encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $subscription->public_key, $subscription->auth_token);

            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => VapidSigner::fromConfig()->header($subscription->endpoint),
                    'Content-Encoding' => 'aes128gcm',
                    'Content-Type' => 'application/octet-stream',
                    'TTL' => (string) config('push.ttl', 3600),
                    'Urgency' => in_array($urgency, ['very-low', 'low', 'normal', 'high'], true) ? $urgency : 'normal',
                ])
                ->withBody($body, 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (Throwable $exception) {
            return $this->failed($subscription, null, $exception->getMessage());
        }

        if ($response->successful()) {
            $subscription->forceFill(['failures' => 0, 'last_success_at' => now()])->save();

            return ['ok' => true, 'status' => $response->status(), 'error' => null, 'removed' => false];
        }

        // 404/410: langganan kedaluwarsa atau dicabut pengguna → hapus.
        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return ['ok' => false, 'status' => $response->status(), 'error' => 'Langganan tidak berlaku lagi (dihapus).', 'removed' => true];
        }

        return $this->failed($subscription, $response->status(), 'HTTP '.$response->status());
    }

    /**
     * @return array{ok: bool, status: int|null, error: string|null, removed: bool}
     */
    protected function failed(PushSubscription $subscription, ?int $status, string $error): array
    {
        $subscription->forceFill(['failures' => $subscription->failures + 1, 'last_failure_at' => now()])->save();

        if ($subscription->failures >= (int) config('push.max_failures', 5)) {
            $subscription->delete();

            return ['ok' => false, 'status' => $status, 'error' => $error.' — langganan dihapus setelah gagal berulang.', 'removed' => true];
        }

        return ['ok' => false, 'status' => $status, 'error' => $error, 'removed' => false];
    }
}
