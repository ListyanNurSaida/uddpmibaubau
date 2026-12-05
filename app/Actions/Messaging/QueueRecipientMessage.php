<?php

namespace App\Actions\Messaging;

use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\MessageTemplate;
use App\Models\RecipientContact;
use App\Models\RecipientMessage;
use App\Models\RecipientMessageAttempt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\MessageRenderer;
use App\Services\Messaging\ProviderRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Memasukkan pemberitahuan penggunaan darah ke antrean setelah semua syarat
 * PRD 7.6 terpenuhi: konfirmasi RS, kontak terverifikasi, template disetujui,
 * dan kanal provider aktif.
 */
class QueueRecipientMessage
{
    public function __construct(
        protected ProviderRegistry $providers,
        protected MessageRenderer $renderer,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  list<int>  $allocationIds
     */
    public function handle(BloodRequest $request, RecipientContact $contact, MessageTemplate $template, string $channel, array $allocationIds, User $actor): RecipientMessage
    {
        $allocations = $this->confirmedAllocations($request, $allocationIds);

        if ($contact->blood_request_id !== $request->id || ! $contact->isActive()) {
            throw ValidationException::withMessages(['recipient_contact_id' => 'Kontak tidak terverifikasi untuk permintaan ini atau sudah dinonaktifkan.']);
        }

        if ($template->status !== 'approved' || ! $template->supportsChannel($channel)) {
            throw ValidationException::withMessages(['message_template_id' => 'Pilih template yang sudah disetujui untuk kanal ini.']);
        }

        $gateway = $this->providers->channel($channel);

        if ($gateway === null) {
            throw ValidationException::withMessages(['channel' => 'Gateway '.config("messaging.channels.{$channel}").' belum dikonfigurasi atau tidak aktif.']);
        }

        $request->loadMissing('hospital');
        $body = $this->renderer->render($template->body, $this->renderer->variables($request, $contact, $allocations));
        $usageStatus = $this->renderer->usageStatus($allocations);

        if ($channel === 'sms' && MessageRenderer::smsSegments($body) > (int) config('messaging.sms_max_segments')) {
            throw ValidationException::withMessages(['message_template_id' => 'Pesan terlalu panjang untuk SMS.']);
        }

        $message = DB::transaction(function () use ($request, $contact, $template, $channel, $gateway, $body, $allocations, $usageStatus, $actor): RecipientMessage {
            // Cegah pesan ganda untuk kontak & status yang sama.
            $duplicate = RecipientMessage::query()->lockForUpdate()
                ->where('recipient_contact_id', $contact->id)->where('usage_status', $usageStatus)
                ->whereIn('status', ['queued', 'sending', 'sent'])->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['recipient_contact_id' => 'Pemberitahuan dengan status yang sama sudah diantrekan/terkirim ke kontak ini.']);
            }

            $message = RecipientMessage::query()->create([
                'blood_request_id' => $request->id,
                'recipient_contact_id' => $contact->id,
                'message_template_id' => $template->id,
                'template_version' => $template->version,
                'channel' => $channel,
                'driver' => $gateway->driver,
                'body' => $body,
                'to_masked' => $contact->phone_masked,
                'allocation_ids' => $allocations->pluck('id')->values()->all(),
                'usage_status' => $usageStatus,
                'queued_at' => now(),
                'created_by' => $actor->id,
            ]);

            RecipientMessageAttempt::query()->create(['recipient_message_id' => $message->id, 'event' => 'queued', 'driver' => $gateway->driver, 'user_id' => $actor->id]);
            $this->auditLogger->log('recipient_messages.queued', $message, newValues: [
                'request' => $request->request_number, 'channel' => $channel, 'to' => $contact->phone_masked,
                'template' => "{$template->code} v{$template->version}", 'usage_status' => $usageStatus, 'driver' => $gateway->driver,
            ]);

            return $message;
        });

        SendRecipientMessage::dispatch($message->id)->afterCommit();

        return $message;
    }

    /**
     * Hanya alokasi yang sudah dikonfirmasi RS (diterima/digunakan) — bukan asumsi petugas UDD.
     *
     * @param  list<int>  $allocationIds
     * @return Collection<int, BloodRequestAllocation>
     */
    public function confirmedAllocations(BloodRequest $request, array $allocationIds): Collection
    {
        $allocations = BloodRequestAllocation::query()
            ->where('blood_request_id', $request->id)
            ->whereIn('id', $allocationIds)
            ->where('status', 'dispatched')
            ->whereIn('hospital_status', array_keys(config('messaging.notifiable_hospital_statuses')))
            ->get();

        if ($allocationIds === [] || $allocations->count() !== count(array_unique($allocationIds))) {
            throw ValidationException::withMessages(['allocation_ids' => 'Pilih kantong yang sudah dikonfirmasi diterima/digunakan oleh rumah sakit.']);
        }

        return $allocations;
    }
}
