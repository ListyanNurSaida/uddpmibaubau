<?php

namespace App\Services\Notifications;

use App\Models\BloodRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi permintaan darah baru. Payload minimal: nomor permintaan,
 * urgensi, dan sumber — tanpa data pasien atau klinis (PRD 8.4).
 */
class NewBloodRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'blood_request.created';

    /**
     * @param  list<string>  $channels  database|push|email|whatsapp|sms
     */
    public function __construct(
        public int $requestId,
        public string $requestNumber,
        public string $urgency,
        public string $source,
        public array $channels,
    ) {
        $this->afterCommit();
    }

    public static function for(BloodRequest $request, array $channels): self
    {
        return new self($request->id, $request->request_number, $request->urgency, $request->source, $channels);
    }

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return collect($this->channels)->map(fn (string $channel) => match ($channel) {
            'database' => 'database',
            'push' => WebPushChannel::class,
            'email' => 'mail',
            'whatsapp', 'sms' => FallbackMessageChannel::class,
            default => null,
        })->filter()->unique()->values()->all();
    }

    /**
     * In-app langsung (sinkron); push/email/WhatsApp/SMS melalui antrean.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function title(): string
    {
        return $this->urgency === 'emergency' ? 'Permintaan darah DARURAT' : 'Permintaan darah baru';
    }

    public function body(): string
    {
        return $this->requestNumber.' · '.config("stock.urgencies.{$this->urgency}").' · '.config("stock.request_sources.{$this->source}");
    }

    public function url(): string
    {
        return route('requests.show', $this->requestId, absolute: false);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => self::EVENT,
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
            'request_id' => $this->requestId,
            'urgency' => $this->urgency,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
            'tag' => 'blood-request-'.$this->requestId,
            'requireInteraction' => $this->urgency === 'emergency',
        ];
    }

    public function pushUrgency(): string
    {
        return in_array($this->urgency, ['urgent', 'emergency'], true) ? 'high' : 'normal';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — '.$this->requestNumber)
            ->line($this->body())
            ->action('Buka permintaan', url($this->url()))
            ->line('Pesan ini tidak memuat data pasien. Rincian hanya tersedia di aplikasi.');
    }

    public function toShortText(): string
    {
        return $this->title().': '.$this->body().'. Buka SIMUDD untuk memproses.';
    }
}
