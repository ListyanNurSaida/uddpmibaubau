<?php

namespace App\Services\Letters;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Validasi dan penyimpanan gambar tanda tangan digital PNG (base64 data URL)
 * ke penyimpanan privat lokal.
 */
class SignatureImageService
{
    public const MAX_BYTES = 1048576;

    public function storePngDataUrl(string $dataUrl, string $path, string $disk = 'local', string $errorKey = 'signature_data'): string
    {
        $bytes = $this->decodePng($dataUrl, $errorKey);
        Storage::disk($disk)->put($path, $bytes);

        return $path;
    }

    public function decodePng(string $dataUrl, string $errorKey = 'signature_data'): string
    {
        if (! preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', trim($dataUrl), $matches)) {
            throw ValidationException::withMessages([$errorKey => 'Format tanda tangan digital harus berupa gambar PNG yang valid.']);
        }

        $bytes = base64_decode($matches[1], true);
        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages([$errorKey => 'Data tanda tangan digital tidak dapat dibaca.']);
        }

        if (strlen($bytes) > self::MAX_BYTES) {
            throw ValidationException::withMessages([$errorKey => 'Ukuran gambar tanda tangan maksimal 1 MB.']);
        }

        if (! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw ValidationException::withMessages([$errorKey => 'Berkas tanda tangan bukan gambar PNG asli.']);
        }

        $info = @getimagesizefromstring($bytes);
        if (! is_array($info) || ($info[2] ?? null) !== IMAGETYPE_PNG || ($info[0] ?? 0) < 10 || ($info[1] ?? 0) < 10) {
            throw ValidationException::withMessages([$errorKey => 'Dimensi tanda tangan digital tidak valid.']);
        }

        return $bytes;
    }
}
