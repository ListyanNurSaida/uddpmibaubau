<?php

namespace App\Actions\Messaging;

use App\Models\RecipientMessage;
use App\Models\RecipientMessageAttempt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\ProviderRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kirim ulang manual: hanya untuk pesan gagal, dibatasi jumlahnya, isi tetap sama.
 */
class ResendRecipientMessage
{
    public function __construct(
        protected ProviderRegistry $providers,
        protected AuditLogger $auditLogger,
    ) {}

    public function handle(RecipientMessage $message, User $actor): RecipientMessage
    {
        $limit = (int) config('messaging.manual_resend_limit', 2);

        $message = DB::transaction(function () use ($message, $actor, $limit): RecipientMessage {
            $locked = RecipientMessage::query()->with('contact')->lockForUpdate()->findOrFail($message->id);

            if ($locked->status !== 'failed') {
                throw ValidationException::withMessages(['message' => 'Hanya pesan gagal yang dapat dikirim ulang.']);
            }

            if ($locked->manual_resends >= $limit) {
                throw ValidationException::withMessages(['message' => "Batas kirim ulang ({$limit} kali) sudah tercapai."]);
            }

            if (! $locked->contact->isActive()) {
                throw ValidationException::withMessages(['message' => 'Kontak sudah dinonaktifkan; pesan tidak dapat dikirim ulang.']);
            }

            if ($this->providers->channel($locked->channel) === null) {
                throw ValidationException::withMessages(['message' => 'Gateway kanal ini tidak aktif.']);
            }

            $locked->forceFill(['status' => 'queued', 'manual_resends' => $locked->manual_resends + 1, 'failed_at' => null])->save();
            RecipientMessageAttempt::query()->create(['recipient_message_id' => $locked->id, 'event' => 'resend', 'driver' => $locked->driver, 'user_id' => $actor->id]);
            $this->auditLogger->log('recipient_messages.resent', $locked, metadata: ['manual_resends' => $locked->manual_resends]);

            return $locked;
        });

        SendRecipientMessage::dispatch($message->id)->afterCommit();

        return $message;
    }
}
