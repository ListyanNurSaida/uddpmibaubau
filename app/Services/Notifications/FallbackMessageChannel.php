<?php

namespace App\Services\Notifications;

use App\Data\Messaging\OutgoingMessage;
use App\Models\NotificationDelivery;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\ProviderRegistry;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Cadangan WhatsApp/SMS ke nomor pegawai, hanya bila gateway aktif dan
 * urgensi termasuk `notifications.fallback_urgencies`.
 */
class FallbackMessageChannel
{
    public function __construct(protected ProviderRegistry $providers) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $event = $notification::EVENT ?? class_basename($notification);
        $channels = array_values(array_intersect(['whatsapp', 'sms'], $notification->channels ?? []));

        if (! in_array($notification->urgency ?? null, config('notifications.fallback_urgencies', []), true)) {
            return;
        }

        $phone = PhoneNumber::international($notifiable->employee?->phone);

        foreach ($channels as $channel) {
            $gateway = $this->providers->channel($channel);

            if ($gateway === null || $phone === null) {
                NotificationDelivery::record($notification->id, $notifiable->id, $event, $channel, 'skipped', $gateway === null ? 'Gateway tidak aktif.' : 'Nomor pegawai tidak tersedia.');

                continue;
            }

            try {
                $result = $this->providers->make($gateway)->send(new OutgoingMessage($channel, $phone, $notification->toShortText(), reference: 'NOTIF-'.$notification->id));
                NotificationDelivery::record($notification->id, $notifiable->id, $event, $channel, $result->success ? 'sent' : 'failed', $result->success ? $result->providerMessageId : $result->error);
            } catch (Throwable $exception) {
                report($exception);
                NotificationDelivery::record($notification->id, $notifiable->id, $event, $channel, 'failed', 'Kesalahan gateway.');
            }

            // Cukup satu kanal cadangan yang berhasil.
            if (isset($result) && $result->success) {
                break;
            }
        }
    }
}
