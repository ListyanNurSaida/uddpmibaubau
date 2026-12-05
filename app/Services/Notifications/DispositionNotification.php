<?php

namespace App\Services\Notifications;

use App\Support\Format;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Disposisi baru / pengingat tenggat. Isi hanya nomor agenda dan tenggat
 * (perihal surat bisa bersifat rahasia).
 */
class DispositionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'letter.disposition';

    public function __construct(
        public int $dispositionId,
        public string $agendaNumber,
        public ?string $dueDate,
        public string $kind, // assigned | reminder | overdue
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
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
        return match ($this->kind) {
            'overdue' => 'Disposisi melewati tenggat',
            'reminder' => 'Pengingat tenggat disposisi',
            default => 'Disposisi surat baru',
        };
    }

    public function body(): string
    {
        return 'Surat '.$this->agendaNumber.($this->dueDate ? ' · tenggat '.Format::date(Carbon::parse($this->dueDate)) : '');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => self::EVENT, 'title' => $this->title(), 'body' => $this->body(),
            'url' => route('letters.dispositions.index', absolute: false), 'urgency' => $this->kind === 'overdue' ? 'urgent' : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toWebPush(object $notifiable): array
    {
        return ['title' => $this->title(), 'body' => $this->body(), 'url' => route('letters.dispositions.index', absolute: false), 'tag' => 'disposition-'.$this->dispositionId];
    }

    public function pushUrgency(): string
    {
        return $this->kind === 'overdue' ? 'high' : 'normal';
    }
}
