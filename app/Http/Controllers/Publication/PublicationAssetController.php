<?php

namespace App\Http\Controllers\Publication;

use App\Http\Controllers\Controller;
use App\Models\Publication;
use App\Models\PublicationAsset;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicationAssetController extends Controller
{
    public function store(Request $request, Publication $publication, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('publications.update');
        abort_unless($publication->canEditDirectly(), 422, 'Aset hanya dapat ditambahkan pada desain berstatus draf atau ditolak.');

        $maxKb = (int) config('publications.media.max_kb', 4096);
        $mimes = (string) config('publications.media.mimes', 'jpg,jpeg,png,webp');

        $request->validate([
            'file' => ['required', 'file', "mimes:{$mimes}", "max:{$maxKb}"],
        ], attributes: ['file' => 'file gambar']);

        $file = $request->file('file');
        $disk = (string) config('publications.media.disk', 'local');
        $ext = $file->extension() ?: 'jpg';
        $path = $file->storeAs("publications/{$publication->id}", Str::uuid().'.'.$ext, $disk);

        $asset = PublicationAsset::query()->create([
            'publication_id' => $publication->id,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize() ?: 0,
            'uploaded_by' => $request->user()->id,
        ]);

        $auditLogger->log('publications.asset_uploaded', $publication, newValues: ['asset_id' => $asset->id, 'name' => $asset->original_name]);

        return back()->with('success', 'Gambar diunggah ke pustaka aset desain.');
    }

    public function show(PublicationAsset $asset): StreamedResponse
    {
        Gate::authorize('publications.view');
        $disk = (string) config('publications.media.disk', 'local');

        abort_unless(Storage::disk($disk)->exists($asset->path), 404);

        return Storage::disk($disk)->response($asset->path, $asset->original_name, ['Cache-Control' => 'private, no-store']);
    }

    public function destroy(PublicationAsset $asset, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('publications.update');
        $publication = $asset->publication;
        abort_unless($publication->canEditDirectly(), 422, 'Aset hanya dapat dihapus pada desain berstatus draf atau ditolak.');

        $disk = (string) config('publications.media.disk', 'local');
        $meta = ['id' => $asset->id, 'name' => $asset->original_name];
        $path = $asset->path;

        $asset->delete();
        Storage::disk($disk)->delete($path);
        $auditLogger->log('publications.asset_deleted', $publication, oldValues: $meta);

        return back()->with('success', 'Aset gambar dihapus.');
    }
}
