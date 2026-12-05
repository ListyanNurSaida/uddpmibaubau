<?php

namespace App\Http\Controllers\Letters;

use App\Http\Controllers\Controller;
use App\Models\IncomingLetter;
use App\Models\LetterFile;
use App\Models\OutgoingLetter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LetterFileController extends Controller
{
    /**
     * Unduh berkas surat sesuai hak lihat surat induknya.
     */
    public function show(Request $request, LetterFile $file): StreamedResponse
    {
        $query = match ($file->letter_type) {
            (new IncomingLetter)->getMorphClass() => IncomingLetter::query(),
            (new OutgoingLetter)->getMorphClass() => OutgoingLetter::query(),
            default => abort(404),
        };

        abort_unless($query->visibleTo($request->user())->whereKey($file->letter_id)->exists(), 404);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name, ['Cache-Control' => 'private, no-store']);
    }
}
