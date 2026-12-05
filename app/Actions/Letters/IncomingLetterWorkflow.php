<?php

namespace App\Actions\Letters;

use App\Models\IncomingLetter;
use App\Models\LetterDisposition;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Letters\LetterNumberService;
use App\Services\Letters\LetterTimeline;
use App\Services\Notifications\DispositionNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Alur surat masuk: registrasi → disposisi → tindak lanjut → selesai → arsip.
 */
class IncomingLetterWorkflow
{
    public function __construct(
        protected LetterNumberService $numbers,
        protected LetterTimeline $timeline,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function register(array $data, array $files, User $actor): IncomingLetter
    {
        return DB::transaction(function () use ($data, $files, $actor): IncomingLetter {
            $letter = new IncomingLetter($data);
            $letter->agenda_number = $this->numbers->nextIncoming(Carbon::parse($data['received_at']), fn (string $number) => IncomingLetter::query()->where('agenda_number', $number)->exists());
            $letter->received_by = $actor->id;
            $letter->status = 'registered';
            $letter->save();

            foreach ($files as $file) {
                $this->timeline->storeFile($letter, $file, 'scan', $actor);
            }

            $this->timeline->record($letter, 'registered', "Nomor agenda {$letter->agenda_number}", $actor);
            $this->auditLogger->log('incoming_letters.registered', $letter, newValues: $letter->only(['agenda_number', 'original_number', 'sender', 'confidentiality']));

            return $letter;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(IncomingLetter $letter, array $data, User $actor): IncomingLetter
    {
        if (in_array($letter->status, ['completed', 'archived'], true)) {
            throw ValidationException::withMessages(['letter' => 'Surat yang sudah selesai/diarsipkan tidak dapat diubah.']);
        }

        $letter->fill($data)->save();
        $this->auditLogger->logModelChange('incoming_letters.updated', $letter);
        $this->timeline->record($letter, 'updated', null, $actor);

        return $letter;
    }

    public function submitForDisposition(IncomingLetter $letter, User $actor, ?string $note): void
    {
        $this->transition($letter, ['registered'], 'awaiting_disposition', 'submitted', $note, $actor);
    }

    /**
     * @param  list<int>  $recipientIds
     */
    public function dispose(IncomingLetter $letter, array $recipientIds, string $instruction, string $priority, ?string $dueDate, User $actor, ?LetterDisposition $parent = null): void
    {
        if (in_array($letter->status, ['completed', 'archived'], true)) {
            throw ValidationException::withMessages(['letter' => 'Surat sudah ditutup.']);
        }

        if (! $actor->isSuperAdmin() && $parent !== null && $parent->to_user_id !== $actor->id) {
            throw ValidationException::withMessages(['letter' => 'Hanya penerima disposisi yang dapat meneruskannya.']);
        }

        $recipients = User::query()
            ->whereIn('id', $recipientIds)
            ->where('is_active', true)
            ->whereNull('hospital_id')
            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->where('id', '!=', $actor->id))
            ->get();

        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages(['recipient_ids' => 'Pilih minimal satu penerima disposisi (selain diri sendiri).']);
        }

        $created = DB::transaction(function () use ($letter, $recipients, $instruction, $priority, $dueDate, $actor, $parent) {
            $created = $recipients->map(fn (User $recipient) => LetterDisposition::query()->create([
                'incoming_letter_id' => $letter->id, 'parent_id' => $parent?->id, 'from_user_id' => $actor->id, 'to_user_id' => $recipient->id,
                'instruction' => $instruction, 'priority' => $priority, 'due_date' => $dueDate,
            ]));

            if (in_array($letter->status, ['registered', 'awaiting_disposition'], true)) {
                $letter->forceFill(['status' => 'disposed'])->save();
            }

            $this->timeline->record($letter, $parent ? 'forwarded' : 'disposed', 'Kepada: '.$recipients->pluck('name')->implode(', ').($dueDate ? " · tenggat {$dueDate}" : ''), $actor);
            $this->auditLogger->log('incoming_letters.disposed', $letter, newValues: ['to' => $recipients->pluck('id')->all(), 'due_date' => $dueDate, 'priority' => $priority]);

            return $created;
        });

        foreach ($created as $disposition) {
            Notification::send($disposition->to, new DispositionNotification($disposition->id, $letter->agenda_number, $disposition->due_date?->toDateString(), 'assigned'));
        }
    }

    public function respond(LetterDisposition $disposition, string $status, ?string $response, User $actor): void
    {
        if (! $actor->isSuperAdmin() && $disposition->to_user_id !== $actor->id) {
            abort(403);
        }

        if ($status === 'done' && blank($response)) {
            throw ValidationException::withMessages(['response' => 'Isi catatan/hasil tindak lanjut sebelum menyelesaikan.']);
        }

        DB::transaction(function () use ($disposition, $status, $response, $actor): void {
            $disposition->forceFill([
                'status' => $status, 'response' => $response ?? $disposition->response,
                'read_at' => $disposition->read_at ?? now(), 'responded_at' => now(),
            ])->save();

            $letter = $disposition->letter;

            if ($letter->status === 'disposed' && $status !== 'pending') {
                $letter->forceFill(['status' => 'in_progress'])->save();
            }

            $this->timeline->record($letter, $status === 'done' ? 'disposition_done' : 'disposition_progress', $response, $actor);
        });
    }

    public function close(IncomingLetter $letter, string $note, User $actor): void
    {
        $this->transition($letter, ['registered', 'awaiting_disposition', 'disposed', 'in_progress'], 'completed', 'completed', $note, $actor, [
            'closed_at' => now(), 'closed_by' => $actor->id, 'closing_note' => $note,
        ]);
    }

    public function archive(IncomingLetter $letter, User $actor): void
    {
        $this->transition($letter, ['completed'], 'archived', 'archived', null, $actor);
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $attributes
     */
    protected function transition(IncomingLetter $letter, array $from, string $to, string $event, ?string $note, User $actor, array $attributes = []): void
    {
        DB::transaction(function () use ($letter, $from, $to, $event, $note, $actor, $attributes): void {
            $locked = IncomingLetter::query()->lockForUpdate()->findOrFail($letter->id);

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['letter' => 'Status surat sudah berubah. Muat ulang halaman.']);
            }

            $previous = $locked->status;
            $locked->forceFill(['status' => $to, ...$attributes])->save();
            $this->timeline->record($locked, $event, $note, $actor);
            $this->auditLogger->log("incoming_letters.{$event}", $locked, ['status' => $previous], ['status' => $to], reason: $note);
        });
    }
}
