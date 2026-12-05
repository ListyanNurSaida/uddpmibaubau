<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Log pengiriman notifikasi ke luar aplikasi (push/email/WhatsApp/SMS).
 */
class NotificationDelivery extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['notification_id', 'user_id', 'event', 'channel', 'status', 'detail'];

    public static function record(?string $notificationId, ?int $userId, string $event, string $channel, string $status, ?string $detail = null): void
    {
        self::query()->create([
            'notification_id' => $notificationId, 'user_id' => $userId, 'event' => $event,
            'channel' => $channel, 'status' => $status, 'detail' => $detail ? mb_substr($detail, 0, 255) : null,
        ]);
    }
}
