<?php

namespace App\Services\Messaging;

use App\Contracts\Messaging\MessagingProvider;
use App\Data\Messaging\OutgoingMessage;
use App\Data\Messaging\SendResult;
use Illuminate\Support\Str;

/**
 * Provider uji. Tidak menghubungi jaringan apa pun dan tidak mengirim pesan;
 * hanya menyimulasikan hasil (berhasil, gagal sementara, gagal permanen) agar
 * alur antrean, retry, dan log dapat diuji sebelum kredensial produksi tersedia.
 */
class MockMessagingProvider implements MessagingProvider
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function __construct(protected array $credentials = []) {}

    public static function label(): string
    {
        return 'Uji (mock) — tidak mengirim pesan sungguhan';
    }

    public static function channels(): array
    {
        return ['whatsapp', 'sms'];
    }

    public static function credentialFields(): array
    {
        return [
            'mode' => [
                'label' => 'Hasil simulasi',
                'type' => 'select',
                'options' => [
                    'success' => 'Selalu berhasil',
                    'temporary_failure' => 'Gagal sementara (diulang otomatis)',
                    'permanent_failure' => 'Gagal permanen',
                ],
                'required' => true,
            ],
        ];
    }

    public static function isSimulation(): bool
    {
        return true;
    }

    public function send(OutgoingMessage $message): SendResult
    {
        return match ($this->credentials['mode'] ?? 'success') {
            'temporary_failure' => SendResult::failed('Simulasi: gateway tidak merespons.', retryable: true),
            'permanent_failure' => SendResult::failed('Simulasi: nomor tujuan ditolak gateway.', retryable: false),
            default => SendResult::sent('MOCK-'.Str::upper(Str::random(12))),
        };
    }
}
