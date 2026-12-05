<?php

namespace App\Services\Letters;

use App\Models\IncomingLetter;
use App\Models\LetterEvent;
use App\Models\LetterFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

class LetterTimeline
{
    public function record(Model $letter, string $event, ?string $note = null, ?User $user = null): void
    {
        LetterEvent::query()->create([
            'letter_type' => $letter->getMorphClass(), 'letter_id' => $letter->getKey(),
            'event' => $event, 'note' => $note ? mb_substr($note, 0, 500) : null, 'user_id' => $user?->id,
        ]);
    }

    /**
     * Simpan berkas privat. Berkas lama tidak pernah ditimpa.
     */
    public function storeFile(Model $letter, UploadedFile $file, string $kind, ?User $user): LetterFile
    {
        $folder = ($letter instanceof IncomingLetter ? 'letters/incoming/' : 'letters/outgoing/').$letter->getKey();

        return LetterFile::query()->create([
            'letter_type' => $letter->getMorphClass(), 'letter_id' => $letter->getKey(), 'kind' => $kind,
            'path' => $file->store($folder, 'local'),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $file->getMimeType(), 'size' => (int) $file->getSize(), 'uploaded_by' => $user?->id,
        ]);
    }
}
