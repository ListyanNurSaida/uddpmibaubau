<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduhan berkas privat yang dilindungi tanda tangan kriptografis sementara (`signed`)
 * sekaligus verifikasi izin pengguna aktif dan pencatatan audit.
 */
class SignedFileController extends Controller
{
    public static function temporaryUrl(string $path, string $permission, ?string $filename = null, ?int $ttlMinutes = null): string
    {
        $minutes = $ttlMinutes ?? (int) config('security.signed_url_ttl_minutes', 15);

        return URL::temporarySignedRoute('security.signed-download', now()->addMinutes(max(1, $minutes)), array_filter([
            'path' => base64_encode($path),
            'permission' => $permission,
            'name' => $filename,
        ]));
    }

    public function __invoke(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        $permission = (string) $request->query('permission', '');
        abort_unless($permission !== '' && $request->user()->can($permission), 403);

        $decoded = base64_decode((string) $request->query('path', ''), true);
        abort_unless(is_string($decoded) && $decoded !== '' && ! str_contains($decoded, '..') && ! str_starts_with($decoded, '/'), 403);

        $path = str_replace('\\', '/', $decoded);
        abort_unless(Storage::disk('local')->exists($path), 404);

        $downloadName = basename((string) ($request->query('name') ?: $path));

        $auditLogger->log('files.signed_downloaded', newValues: [
            'path' => $path,
            'permission' => $permission,
            'filename' => $downloadName,
        ]);

        return Storage::disk('local')->download($path, $downloadName, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
