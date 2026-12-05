<?php

namespace App\Console\Commands;

use App\Models\NotificationDelivery;
use App\Services\Logistics\LogisticsOverview;
use App\Services\Notifications\LogisticsAlertNotification;
use App\Services\Notifications\RecipientResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Ringkasan harian: stok minimum, kedaluwarsa, pemeliharaan aset, dan
 * pengeluaran darurat yang belum disahkan. Tidak dikirim bila semuanya nol.
 */
class SendLogisticsAlerts extends Command
{
    protected $signature = 'logistics:alerts';

    protected $description = 'Kirim ringkasan peringatan logistik harian ke petugas terkait';

    public function handle(LogisticsOverview $overview, RecipientResolver $resolver): int
    {
        $alerts = $overview->alerts();
        $queues = $overview->queues();
        $counts = [
            ...$alerts,
            'emergency_overdue' => $queues['emergency_overdue'],
            'pending_approvals' => $queues['purchase_requests'] + $queues['issue_requests'] + $queues['receipts_inspection'] + $queues['writeoffs'],
        ];

        if (array_sum($counts) === 0) {
            $this->components->info('Tidak ada peringatan logistik.');

            return self::SUCCESS;
        }

        try {
            $recipients = $resolver->resolve(LogisticsAlertNotification::EVENT, null);
            $recipients->groupBy(fn (array $item) => implode(',', array_values(array_intersect($item['channels'], ['database', 'push']))))
                ->each(fn ($group, string $channels) => Notification::send($group->pluck('user'), new LogisticsAlertNotification($counts, $channels === '' ? ['database'] : explode(',', $channels))));
            $this->components->info("Peringatan logistik dikirim ke {$recipients->count()} pengguna.");
        } catch (Throwable $exception) {
            report($exception);
            NotificationDelivery::record(null, null, LogisticsAlertNotification::EVENT, 'database', 'failed', 'Gagal mengirim peringatan logistik: '.$exception->getMessage());
        }

        return self::SUCCESS;
    }
}
