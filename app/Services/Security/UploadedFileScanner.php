<?php

namespace App\Services\Security;

use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

/**
 * Validasi tipe/ukuran unggahan, deteksi signature skrip/eksekusi berbahaya,
 * serta integrasi opsional pemindaian antivirus (ClamAV) bila diaktifkan.
 */
class UploadedFileScanner
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * @param  list<string>  $allowedExtensions
     */
    public function assertSafe(UploadedFile $file, array $allowedExtensions = [], int $maxKb = 4096): void
    {
        if ($file->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'file' => "Ukuran berkas melebihi batas {$maxKb} KB.",
            ]);
        }

        if ($allowedExtensions !== []) {
            $ext = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
            if (! in_array($ext, array_map('strtolower', $allowedExtensions), true)) {
                throw ValidationException::withMessages([
                    'file' => 'Jenis berkas tidak diizinkan.',
                ]);
            }
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw ValidationException::withMessages(['file' => 'Berkas unggahan tidak dapat dibaca.']);
        }

        if (config('security.block_executable_signatures', true)) {
            $handle = @fopen($realPath, 'rb');
            $head = $handle !== false ? (string) fread($handle, 512) : substr($file->getContent(), 0, 512);
            if ($handle !== false) {
                fclose($handle);
            }
            $lower = Str::lower($head);

            $isExecutable = str_contains($lower, '<?php')
                || str_contains($lower, '<?=')
                || str_starts_with(ltrim($head), '#!/')
                || str_starts_with($head, "\x7fELF")
                || str_starts_with($head, 'MZ');

            if ($isExecutable) {
                $this->auditLogger->log('security.malicious_upload_blocked', metadata: [
                    'original_name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'reason' => 'executable_or_script_signature',
                ]);

                throw ValidationException::withMessages([
                    'file' => 'Berkas ditolak karena terindikasi memuat skrip atau biner yang dapat dieksekusi.',
                ]);
            }
        }

        if (config('security.av_scan_enabled', false)) {
            $this->scanWithClamAv($realPath, $file);
        }
    }

    private function scanWithClamAv(string $realPath, UploadedFile $file): void
    {
        $binary = (string) config('security.av_binary', 'clamscan');
        $process = new Process([$binary, '--no-summary', $realPath]);
        $process->setTimeout((int) config('security.av_timeout_seconds', 30));
        $process->run();

        // Exit code 1 pada clamscan menandakan virus/malware ditemukan.
        if ($process->getExitCode() === 1) {
            $this->auditLogger->log('security.antivirus_blocked', metadata: [
                'original_name' => $file->getClientOriginalName(),
                'output' => Str::limit($process->getOutput(), 300),
            ]);

            throw ValidationException::withMessages([
                'file' => 'Berkas ditolak oleh pemindai antivirus.',
            ]);
        }
    }
}
