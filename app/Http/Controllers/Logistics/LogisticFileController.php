<?php

namespace App\Http\Controllers\Logistics;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\LogisticDocument;
use App\Models\LogisticFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduh bukti dokumen logistik/aset (disk privat) sesuai hak lihat.
 */
class LogisticFileController extends Controller
{
    public function show(Request $request, LogisticFile $file): StreamedResponse
    {
        $user = $request->user();
        $allowed = match ($file->attachable_type) {
            (new LogisticDocument)->getMorphClass() => ($document = LogisticDocument::query()->find($file->attachable_id)) !== null && ! $user->isHospitalUser() && $document->isVisibleTo($user),
            (new Asset)->getMorphClass() => $user->can('assets.view'),
            default => false,
        };

        abort_unless($allowed && Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name, ['Cache-Control' => 'private, no-store']);
    }
}
