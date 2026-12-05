<?php

namespace App\Actions\Messaging;

use App\Data\Messaging\OutgoingMessage;
use App\Data\Messaging\SendResult;
use App\Models\RecipientMessage;
use App\Models\RecipientMessageAttempt;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\ProviderRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Job antrean pengiriman satu pesan. Retry terkendali: hanya kegagalan sementara
 * yang diulang, maksimal `messaging.max_attempts` kali dengan jeda `messaging.backoff`.
 */
class SendRecipientMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    public function __construct(public int $messageId)
    {
        $this->tries = max(1, (int) config('messaging.max_attempts', 3));
    }

    public function handle(ProviderRegistry $providers, AuditLogger $auditLogger): void
    {
        $message = DB::transaction(function (): ?RecipientMessage {
            $message = RecipientMessage::query()->lockForUpdate()->find($this->messageId);

            if ($message === null || $message->status !== 'queued') {
                return null; // sudah diproses atau dibatalkan
            }

            $message->forceFill(['status' => 'sending', 'attempts' => $message->attempts + 1])->save();

            return $message;
        });

        if ($message === null) {
            return;
        }

        $message->load('contact', 'template');
        $gateway = $providers->channel($message->channel);
        $phone = $message->contact->isActive() ? $message->contact->phone : null;

        if ($gateway === null || $phone === null) {
            $this->fail($message, $gateway === null ? 'Gateway kanal ini tidak aktif saat pengiriman.' : 'Kontak telah dinonaktifkan sebelum pesan terkirim.', $auditLogger);

            return;
        }

        try {
            $result = $providers->make($gateway)->send(new OutgoingMessage(
                channel: $message->channel,
                to: $phone,
                body: $message->body,
                providerTemplateName: $message->template->provider_template_name,
                reference: 'RM-'.$message->id,
            ));
        } catch (Throwable $exception) {
            report($exception);
            $result = SendResult::failed('Kesalahan saat menghubungi gateway.', retryable: true);
        }

        if ($result->success) {
            $message->forceFill(['status' => 'sent', 'provider_message_id' => $result->providerMessageId, 'sent_at' => now(), 'last_error' => null, 'driver' => $gateway->driver])->save();
            $this->log($message, 'sent', $result->providerMessageId, null);
            $auditLogger->log('recipient_messages.sent', $message, newValues: ['provider_message_id' => $result->providerMessageId, 'driver' => $gateway->driver]);

            return;
        }

        if ($result->retryable && $this->attempts() < $this->tries) {
            $message->forceFill(['status' => 'queued', 'last_error' => $result->error])->save();
            $this->log($message, 'retry', null, $result->error);
            $backoff = (array) config('messaging.backoff', [60]);
            $this->release((int) ($backoff[$this->attempts() - 1] ?? end($backoff)));

            return;
        }

        $this->fail($message, (string) $result->error, $auditLogger);
    }

    public function failed(?Throwable $exception): void
    {
        $message = RecipientMessage::query()->find($this->messageId);

        if ($message !== null && in_array($message->status, ['queued', 'sending'], true)) {
            $this->fail($message, 'Antrean gagal diproses.', app(AuditLogger::class));
        }
    }

    protected function fail(RecipientMessage $message, string $error, AuditLogger $auditLogger): void
    {
        $message->forceFill(['status' => 'failed', 'failed_at' => now(), 'last_error' => $error])->save();
        $this->log($message, 'failed', null, $error);
        $auditLogger->log('recipient_messages.failed', $message, metadata: ['error' => $error]);
    }

    protected function log(RecipientMessage $message, string $event, ?string $providerId, ?string $error): void
    {
        RecipientMessageAttempt::query()->create([
            'recipient_message_id' => $message->id, 'event' => $event, 'driver' => $message->driver,
            'provider_message_id' => $providerId, 'error' => $error ? mb_substr($error, 0, 500) : null,
        ]);
    }
}
