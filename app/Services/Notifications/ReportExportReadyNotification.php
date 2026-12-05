<?php

namespace App\Services\Notifications;

use App\Models\ReportExport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi in-app saat ekspor laporan ukuran besar selesai diproses oleh queue.
 */
class ReportExportReadyNotification extends Notification
{
    use Queueable;

    public const EVENT = 'reports.export_ready';

    public function __construct(public ReportExport $export) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => self::EVENT,
            'title' => 'Ekspor laporan siap diunduh',
            'body' => "{$this->export->title} ({$this->export->row_count} baris · ".strtoupper($this->export->format).')',
            'url' => route('reports.exports.download', $this->export, false),
            'urgency' => null,
        ];
    }
}
