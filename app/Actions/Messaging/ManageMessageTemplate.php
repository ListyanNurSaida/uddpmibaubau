<?php

namespace App\Actions\Messaging;

use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\MessageRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur template: draf → diajukan → disetujui/ditolak (oleh pengguna lain).
 * Template disetujui tidak dapat diubah; perubahan dibuat sebagai versi baru.
 */
class ManageMessageTemplate
{
    public function __construct(
        protected MessageRenderer $renderer,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{code?: string, name: string, channel: string, body: string, provider_template_name?: string|null}  $data
     */
    public function saveDraft(?MessageTemplate $template, array $data, User $actor): MessageTemplate
    {
        $this->assertSafeBody($data['body'], $data['channel']);

        if ($template === null) {
            $template = MessageTemplate::query()->create([
                ...$data,
                'code' => strtoupper($data['code'] ?? ''),
                'version' => 1,
                'purpose' => 'usage_notification',
                'created_by' => $actor->id,
            ]);
            $this->auditLogger->log('message_templates.created', $template, newValues: $template->only(['code', 'name', 'channel', 'body']));

            return $template;
        }

        if (! in_array($template->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['template' => 'Hanya draf atau template yang ditolak yang dapat diubah.']);
        }

        $template->fill(collect($data)->only(['name', 'channel', 'body', 'provider_template_name'])->all());
        $template->status = 'draft';
        $template->save();
        $this->auditLogger->logModelChange('message_templates.updated', $template);

        return $template;
    }

    public function submit(MessageTemplate $template, User $actor): MessageTemplate
    {
        return $this->transition($template, ['draft', 'rejected'], 'pending', $actor, 'message_templates.submitted', ['submitted_at' => now()]);
    }

    public function approve(MessageTemplate $template, User $actor, ?string $note): MessageTemplate
    {
        if (! $actor->isSuperAdmin() && $template->created_by === $actor->id) {
            throw ValidationException::withMessages(['template' => 'Template harus disetujui oleh pengguna lain (bukan pembuatnya).']);
        }

        $this->assertSafeBody($template->body, $template->channel);

        return DB::transaction(function () use ($template, $actor, $note): MessageTemplate {
            $approved = $this->transition($template, ['pending'], 'approved', $actor, 'message_templates.approved', [
                'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note,
            ]);

            // Versi lama dengan kode yang sama diarsipkan.
            MessageTemplate::query()->where('code', $approved->code)->where('id', '!=', $approved->id)->where('status', 'approved')
                ->get()->each(fn (MessageTemplate $old) => $this->transition($old, ['approved'], 'archived', $actor, 'message_templates.archived', []));

            return $approved;
        });
    }

    public function reject(MessageTemplate $template, User $actor, string $reason): MessageTemplate
    {
        if (! $actor->isSuperAdmin() && $template->created_by === $actor->id) {
            throw ValidationException::withMessages(['template' => 'Peninjauan dilakukan oleh pengguna lain (bukan pembuatnya).']);
        }

        return $this->transition($template, ['pending'], 'rejected', $actor, 'message_templates.rejected', [
            'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $reason,
        ], $reason);
    }

    public function archive(MessageTemplate $template, User $actor, string $reason): MessageTemplate
    {
        return $this->transition($template, ['approved', 'draft', 'rejected'], 'archived', $actor, 'message_templates.archived', [], $reason);
    }

    /**
     * Revisi template disetujui sebagai draf versi berikutnya.
     */
    public function revise(MessageTemplate $template, User $actor): MessageTemplate
    {
        if ($template->status !== 'approved') {
            throw ValidationException::withMessages(['template' => 'Hanya template disetujui yang direvisi sebagai versi baru.']);
        }

        if (MessageTemplate::query()->where('code', $template->code)->whereIn('status', ['draft', 'pending', 'rejected'])->exists()) {
            throw ValidationException::withMessages(['template' => 'Sudah ada revisi yang belum selesai untuk template ini.']);
        }

        $revision = MessageTemplate::query()->create([
            ...$template->only(['code', 'name', 'purpose', 'channel', 'body', 'provider_template_name']),
            'version' => (int) MessageTemplate::query()->where('code', $template->code)->max('version') + 1,
            'created_by' => $actor->id,
            'replaces_id' => $template->id,
        ]);
        $this->auditLogger->log('message_templates.revised', $revision, metadata: ['from_version' => $template->version]);

        return $revision;
    }

    public function assertSafeBody(string $body, string $channel): void
    {
        $errors = [];

        if (($unknown = $this->renderer->unknownPlaceholders($body)) !== []) {
            $errors[] = 'Placeholder tidak dikenal: '.implode(', ', $unknown).'.';
        }

        if (($blocked = $this->renderer->blockedTermsIn($body)) !== []) {
            $errors[] = 'Isi pesan memuat istilah yang tidak boleh dikirim: '.implode(', ', $blocked).'.';
        }

        if ($channel !== 'whatsapp') {
            // Perkiraan panjang terburuk yang wajar per placeholder.
            $lengths = ['nama_penerima' => 30, 'rumah_sakit' => 40, 'status_penggunaan' => 9, 'tanggal_konfirmasi' => 12, 'nomor_permintaan' => 12, 'telepon_udd' => 16];
            $sample = $this->renderer->render($body, collect(config('messaging.placeholders'))->map(fn ($label, string $key) => match ($key) {
                'nama_udd' => (string) config('udd.name'),
                default => str_repeat('x', $lengths[$key] ?? 20),
            })->all());

            if (MessageRenderer::smsSegments($sample) > (int) config('messaging.sms_max_segments')) {
                $errors[] = 'Terlalu panjang untuk SMS (maks. '.config('messaging.sms_max_segments').' segmen).';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['body' => implode(' ', $errors)]);
        }
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $attributes
     */
    protected function transition(MessageTemplate $template, array $from, string $to, User $actor, string $event, array $attributes, ?string $reason = null): MessageTemplate
    {
        return DB::transaction(function () use ($template, $from, $to, $event, $attributes, $reason): MessageTemplate {
            $locked = MessageTemplate::query()->lockForUpdate()->findOrFail($template->id);

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['template' => 'Status template sudah berubah. Muat ulang halaman.']);
            }

            $previous = $locked->status;
            $locked->forceFill(['status' => $to, ...$attributes])->save();
            $this->auditLogger->log($event, $locked, ['status' => $previous], ['status' => $to], reason: $reason);

            return $locked;
        });
    }
}
