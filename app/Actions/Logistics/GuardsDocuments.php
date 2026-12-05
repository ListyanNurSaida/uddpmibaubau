<?php

namespace App\Actions\Logistics;

use App\Models\LogisticDocument;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Penguncian dokumen + pemeriksaan status dan pemisahan tugas.
 */
trait GuardsDocuments
{
    /**
     * @param  list<string>  $statuses
     */
    protected function locked(LogisticDocument $document, string $type, array $statuses): LogisticDocument
    {
        /** @var LogisticDocument $fresh */
        $fresh = LogisticDocument::query()->lockForUpdate()->findOrFail($document->id);

        if ($fresh->type !== $type || ! in_array($fresh->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => "Dokumen berstatus \"{$fresh->statusLabel()}\" sehingga aksi ini tidak dapat dilakukan."]);
        }

        return $fresh;
    }

    protected function assertNotSelf(LogisticDocument $document, User $actor, string $action): void
    {
        if (! $actor->isSuperAdmin() && ($document->created_by === $actor->id || $document->requester_id === $actor->id)) {
            throw ValidationException::withMessages(['status' => "Pemisahan tugas: Anda tidak dapat {$action}."]);
        }
    }
}
