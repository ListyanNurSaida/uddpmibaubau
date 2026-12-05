<?php

namespace App\Services\Notifications;

use App\Models\NotificationDelivery;
use App\Models\PushSubscription;
use App\Services\Push\WebPushSender;
use Illuminate\Notifications\Notification;

/**
 * Kanal notifikasi Web Push ke semua perangkat terdaftar milik penerima.
 */
class WebPushChannel
{
    public function __construct(protected WebPushSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toWebPush')) {
            return;
        }

        $event = $notification::EVENT ?? class_basename($notification);

        if (! WebPushSender::configured()) {
            NotificationDelivery::record($notification->id, $notifiable->id, $event, 'push', 'skipped', 'Kunci VAPID belum dikonfigurasi.');

            return;
        }

        $subscriptions = PushSubscription::query()->where('user_id', $notifiable->id)->get();

        if ($subscriptions->isEmpty()) {
            NotificationDelivery::record($notification->id, $notifiable->id, $event, 'push', 'skipped', 'Tidak ada perangkat terdaftar.');

            return;
        }

        $payload = $notification->toWebPush($notifiable);
        $urgency = method_exists($notification, 'pushUrgency') ? $notification->pushUrgency() : 'normal';

        foreach ($subscriptions as $subscription) {
            $result = $this->sender->send($subscription, $payload, $urgency);
            NotificationDelivery::record($notification->id, $notifiable->id, $event, 'push', $result['ok'] ? 'sent' : 'failed', $result['error']);
        }
    }
}
