<?php

namespace App\Services\Notifications;

use App\Models\BloodRequest;
use App\Models\NotificationDelivery;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Mengirim notifikasi permintaan baru ke penerima sesuai aturan.
 * Kegagalan notifikasi tidak boleh menggagalkan pencatatan permintaan.
 */
class NotifyNewBloodRequest
{
    public function __construct(protected RecipientResolver $resolver) {}

    public function handle(BloodRequest $request, ?int $actorId = null): int
    {
        try {
            $recipients = $this->resolver->resolve(NewBloodRequestNotification::EVENT, $request->urgency, $actorId);

            // Kanal cadangan hanya untuk urgensi tertentu dan email hanya bila mailer nyata.
            $fallbackAllowed = in_array($request->urgency, config('notifications.fallback_urgencies', []), true);

            $recipients->groupBy(fn (array $item) => implode(',', $this->channelsFor($item['channels'], $fallbackAllowed)))
                ->each(function ($group, string $channels) use ($request): void {
                    Notification::send($group->pluck('user'), NewBloodRequestNotification::for($request, explode(',', $channels)));
                });

            return $recipients->count();
        } catch (Throwable $exception) {
            report($exception);
            NotificationDelivery::record(null, null, NewBloodRequestNotification::EVENT, 'database', 'failed', 'Gagal mengirim notifikasi: '.$exception->getMessage());

            return 0;
        }
    }

    /**
     * @param  list<string>  $channels
     * @return list<string>
     */
    protected function channelsFor(array $channels, bool $fallbackAllowed): array
    {
        return array_values(array_filter($channels, function (string $channel) use ($fallbackAllowed): bool {
            return match ($channel) {
                'database', 'push' => true,
                'email' => $fallbackAllowed && config('mail.default') !== 'log',
                'whatsapp', 'sms' => $fallbackAllowed,
                default => false,
            };
        }));
    }
}
