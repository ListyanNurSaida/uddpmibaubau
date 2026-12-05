<?php

namespace App\Services\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Ringkasan harian logistik: hanya angka, tanpa nama barang atau pemohon.
 */
class LogisticsAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'logistics.alert';

    /**
     * @param  array<string, int>  $counts
     * @param  list<string>  $channels
     */
    public function __construct(public array $counts, public array $channels = ['database', 'push'])
    {
        $this->afterCommit();
    }

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return collect($this->channels)->map(fn (string $channel) => match ($channel) {
            'database' => 'database',
            'push' => WebPushChannel::class,
            default => null,
        })->filter()->unique()->values()->all();
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function title(): string
    {
        return 'Peringatan logistik hari ini';
    }

    public function body(): string
    {
        $labels = [
            'low_stock' => 'di bawah stok minimum', 'out_of_stock' => 'stok habis', 'expiring' => 'batch mendekati kedaluwarsa', 'expired' => 'batch kedaluwarsa',
            'emergency_overdue' => 'pengeluaran darurat belum disahkan', 'maintenance_due' => 'aset jatuh tempo pemeliharaan', 'loans_overdue' => 'pinjaman aset terlambat',
            'pending_approvals' => 'menunggu persetujuan',
        ];

        return collect($this->counts)->filter()->map(fn (int $count, string $key) => "{$count} ".($labels[$key] ?? $key))->implode(' · ');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['event' => self::EVENT, 'title' => $this->title(), 'body' => $this->body(), 'url' => route('logistics.dashboard', absolute: false), 'urgency' => null];
    }

    /**
     * @return array<string, mixed>
     */
    public function toWebPush(object $notifiable): array
    {
        return ['title' => $this->title(), 'body' => $this->body(), 'url' => route('logistics.dashboard', absolute: false), 'tag' => 'logistics-alert'];
    }

    public function pushUrgency(): string
    {
        return 'normal';
    }
}
