<?php

namespace App\Http\Controllers\Activity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Activity\UploadActivityMediaRequest;
use App\Models\Activity;
use App\Models\ActivityMedia;
use App\Services\Activity\ActivityMediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityMediaController extends Controller
{
    public function store(UploadActivityMediaRequest $request, Activity $activity, ActivityMediaService $mediaService): RedirectResponse
    {
        $mediaService->upload(
            activity: $activity,
            files: $request->file('files', []),
            actor: $request->user(),
            caption: $request->input('caption'),
            description: $request->input('description'),
            publicationApproved: $request->boolean('publication_approved'),
            consentNote: $request->input('consent_note'),
        );

        return back()->with('success', 'Foto dokumentasi kegiatan berhasil diunggah.');
    }

    public function update(Request $request, ActivityMedia $media, ActivityMediaService $mediaService): RedirectResponse
    {
        Gate::authorize('activities.update');

        $validated = $request->validate([
            'caption' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_cover' => ['sometimes', 'boolean'],
            'publication_approved' => ['sometimes', 'boolean'],
            'consent_note' => ['nullable', 'string', 'max:500'],
        ]);

        $mediaService->update($media, $validated, $request->user());

        return back()->with('success', 'Metadata & persetujuan foto diperbarui.');
    }

    public function reorder(Request $request, Activity $activity, ActivityMediaService $mediaService): RedirectResponse
    {
        Gate::authorize('activities.update');

        $validated = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['integer'],
        ]);

        $mediaService->reorder($activity, array_map('intval', $validated['ordered_ids']), $request->user());

        return back()->with('success', 'Urutan galeri diperbarui.');
    }

    public function destroy(Request $request, ActivityMedia $media, ActivityMediaService $mediaService): RedirectResponse
    {
        Gate::authorize('activities.update');
        $mediaService->delete($media, $request->user());

        return back()->with('success', 'Foto dihapus dari galeri kegiatan.');
    }

    public function show(ActivityMedia $media): StreamedResponse
    {
        Gate::authorize('activities.view');
        $disk = (string) config('targets.media.disk', 'local');

        abort_unless(Storage::disk($disk)->exists($media->path), 404);

        return Storage::disk($disk)->response($media->path, $media->original_name, ['Cache-Control' => 'private, no-store']);
    }
}
