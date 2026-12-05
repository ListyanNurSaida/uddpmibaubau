<?php

namespace App\Actions\Letters;

use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterReview;
use App\Models\OutgoingLetterVersion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Letters\LetterNumberService;
use App\Services\Letters\LetterTimeline;
use App\Services\Letters\SignatureImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Alur surat keluar: draf → ajukan → disetujui & terbit (nomor final atomik)
 * → dikirim → arsip. Ralat/revisi dibuat sebagai surat baru.
 */
class OutgoingLetterWorkflow
{
    public function __construct(
        protected LetterNumberService $numbers,
        protected LetterTimeline $timeline,
        protected AuditLogger $auditLogger,
        protected SignatureImageService $signatures,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveDraft(?OutgoingLetter $letter, array $data, User $actor): OutgoingLetter
    {
        return DB::transaction(function () use ($letter, $data, $actor): OutgoingLetter {
            if ($letter === null) {
                $letter = new OutgoingLetter([...$data, 'created_by' => $actor->id]);
                $letter->status = 'draft';
                $letter->version = 1;
                $letter->save();
                $this->timeline->record($letter, 'created', null, $actor);
                $this->auditLogger->log('outgoing_letters.created', $letter, newValues: $letter->only(['subject', 'recipient', 'category_id', 'confidentiality']));
            } else {
                $locked = OutgoingLetter::query()->lockForUpdate()->findOrFail($letter->id);

                if (! $locked->isEditable()) {
                    throw ValidationException::withMessages(['letter' => 'Hanya draf yang dapat diubah.']);
                }

                $locked->fill($data);

                if (! $locked->isDirty()) {
                    return $locked;
                }

                $locked->version = $locked->version + 1;
                $locked->save();
                $letter = $locked;
                $this->auditLogger->logModelChange('outgoing_letters.updated', $letter);
            }

            $this->snapshot($letter, $letter->version === 1 ? 'Draf awal' : 'Perubahan draf', $actor);

            return $letter;
        });
    }

    public function submit(OutgoingLetter $letter, User $actor): void
    {
        $this->transition($letter, ['draft'], 'in_review', 'submitted', null, $actor, ['submitted_at' => now()]);
    }

    /**
     * Persetujuan oleh pejabat berwenang (bukan pembuat) sekaligus penerbitan nomor final
     * beserta tanda tangan digital opsional per surat.
     *
     * @param  array{signatory_id?: int|null, signature_data?: string|null, use_saved_signature?: bool, signature_size?: string|null}  $options
     */
    public function approve(OutgoingLetter $letter, User $actor, ?string $note, array $options = []): OutgoingLetter
    {
        return DB::transaction(function () use ($letter, $actor, $note, $options): OutgoingLetter {
            $locked = OutgoingLetter::query()->with(['category', 'signatory'])->lockForUpdate()->findOrFail($letter->id);

            if ($locked->status !== 'in_review') {
                throw ValidationException::withMessages(['letter' => 'Surat tidak dalam tahap persetujuan.']);
            }

            if (! $actor->isSuperAdmin() && $locked->created_by === $actor->id) {
                throw ValidationException::withMessages(['letter' => 'Surat harus disetujui oleh pejabat lain, bukan pembuatnya.']);
            }

            if (! empty($options['signatory_id'])) {
                $locked->signatory_id = (int) $options['signatory_id'];
                $locked->load('signatory');
            }

            if ($locked->signatory_id === null) {
                throw ValidationException::withMessages(['letter' => 'Tetapkan penandatangan sebelum menerbitkan.']);
            }

            $now = now();
            $signaturePath = null;
            if (! empty($options['signature_data'])) {
                $signaturePath = $this->signatures->storePngDataUrl(
                    (string) $options['signature_data'],
                    "letters/outgoing/{$locked->id}/signature-".$now->format('YmdHis').'.png',
                );
            } elseif (! empty($options['use_saved_signature']) && $locked->signatory?->signature_path && Storage::disk('local')->exists($locked->signatory->signature_path)) {
                $signaturePath = "letters/outgoing/{$locked->id}/signature-".$now->format('YmdHis').'.png';
                Storage::disk('local')->put($signaturePath, Storage::disk('local')->get($locked->signatory->signature_path));
            }

            if ($signaturePath !== null) {
                DB::afterRollBack(fn () => Storage::disk('local')->delete($signaturePath));
            }

            $signatureSize = in_array($options['signature_size'] ?? null, ['small', 'medium', 'large'], true)
                ? (string) $options['signature_size']
                : 'medium';

            $number = $this->numbers->nextOutgoing($locked->category, $now, fn (string $candidate) => OutgoingLetter::query()->where('number', $candidate)->exists());
            $snapshot = [...$locked->contentSnapshot(), 'number' => $number, 'letter_date' => $now->toDateString()];

            $locked->forceFill([
                'version' => $locked->version + 1,
                'number' => $number,
                'letter_date' => $now->toDateString(),
                'status' => 'issued',
                'issued_at' => $now,
                'issued_by' => $actor->id,
                'signature_path' => $signaturePath,
                'signature_size' => $signatureSize,
                'final_snapshot' => $snapshot,
                'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
            ])->save();

            OutgoingLetterReview::query()->create(['outgoing_letter_id' => $locked->id, 'reviewer_id' => $actor->id, 'decision' => 'approved', 'note' => $note, 'version' => $locked->version - 1]);
            $this->snapshot($locked, "Terbit sebagai {$number}", $actor, $snapshot);
            $this->timeline->record($locked, 'issued', "Nomor {$number}".($note ? " — {$note}" : ''), $actor);
            $this->auditLogger->log('outgoing_letters.issued', $locked, ['status' => 'in_review'], [
                'status' => 'issued',
                'number' => $number,
                'has_digital_signature' => $signaturePath !== null,
            ]);

            return $locked;
        }, 3);
    }

    public function returnForRevision(OutgoingLetter $letter, User $actor, string $note): void
    {
        DB::transaction(function () use ($letter, $actor, $note): void {
            $this->transition($letter, ['in_review'], 'draft', 'returned', $note, $actor);
            OutgoingLetterReview::query()->create(['outgoing_letter_id' => $letter->id, 'reviewer_id' => $actor->id, 'decision' => 'returned', 'note' => $note, 'version' => $letter->fresh()->version]);
        });
    }

    public function recordSending(OutgoingLetter $letter, string $method, ?string $note, ?UploadedFile $evidence, User $actor): void
    {
        DB::transaction(function () use ($letter, $method, $note, $evidence, $actor): void {
            $this->transition($letter, ['issued'], 'sent', 'sent', trim(config("letters.send_methods.{$method}").' '.($note ?? '')), $actor, [
                'sent_at' => now(), 'sent_method' => $method, 'sent_note' => $note,
            ]);

            if ($evidence) {
                $this->timeline->storeFile($letter, $evidence, 'sent_evidence', $actor);
            }
        });
    }

    public function archive(OutgoingLetter $letter, User $actor): void
    {
        $this->transition($letter, ['issued', 'sent'], 'archived', 'archived', null, $actor, ['archived_at' => now()]);
    }

    /**
     * Pembatalan: nomor (bila ada) tetap tercatat dan tidak dipakai ulang.
     */
    public function cancel(OutgoingLetter $letter, string $reason, User $actor): void
    {
        $this->transition($letter, ['draft', 'in_review', 'issued', 'sent'], 'cancelled', 'cancelled', $reason, $actor, [
            'cancelled_at' => now(), 'cancel_reason' => $reason,
        ]);
    }

    /**
     * Ralat/revisi surat terbit sebagai draf baru yang merujuk surat asli.
     */
    public function revise(OutgoingLetter $letter, User $actor): OutgoingLetter
    {
        if (! in_array($letter->status, ['issued', 'sent', 'archived'], true)) {
            throw ValidationException::withMessages(['letter' => 'Ralat hanya untuk surat yang sudah terbit.']);
        }

        $revision = $this->saveDraft(null, [...$letter->only(OutgoingLetter::CONTENT_FIELDS), 'parent_id' => $letter->id], $actor);
        $this->timeline->record($letter, 'revision_created', "Draf ralat #{$revision->id}", $actor);

        return $revision;
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    protected function snapshot(OutgoingLetter $letter, string $note, User $actor, ?array $snapshot = null): void
    {
        OutgoingLetterVersion::query()->create([
            'outgoing_letter_id' => $letter->id, 'version' => $letter->version,
            'snapshot' => $snapshot ?? $letter->contentSnapshot(), 'note' => $note, 'user_id' => $actor->id,
        ]);
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $attributes
     */
    protected function transition(OutgoingLetter $letter, array $from, string $to, string $event, ?string $note, User $actor, array $attributes = []): void
    {
        DB::transaction(function () use ($letter, $from, $to, $event, $note, $actor, $attributes): void {
            $locked = OutgoingLetter::query()->lockForUpdate()->findOrFail($letter->id);

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['letter' => 'Status surat sudah berubah. Muat ulang halaman.']);
            }

            $previous = $locked->status;
            $locked->forceFill(['status' => $to, ...$attributes])->save();
            $this->timeline->record($locked, $event, $note, $actor);
            $this->auditLogger->log("outgoing_letters.{$event}", $locked, ['status' => $previous], ['status' => $to], reason: $note);
        });
    }
}
