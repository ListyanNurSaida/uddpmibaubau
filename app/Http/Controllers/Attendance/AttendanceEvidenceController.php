<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceEvidence;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menyajikan foto absensi dari penyimpanan privat dengan pemeriksaan izin.
 */
class AttendanceEvidenceController extends Controller
{
    public function show(Request $request, AttendanceEvidence $evidence, AuditLogger $auditLogger): StreamedResponse
    {
        $evidence->loadMissing('attendance.employee');
        $isOwner = $evidence->attendance->employee->user_id === $request->user()->id;

        abort_unless($isOwner || $request->user()->can('attendance.view'), 403);

        $disk = Storage::disk($evidence->disk);
        abort_unless($disk->exists($evidence->path), 404);

        if (! $isOwner) {
            $auditLogger->log('attendance.evidence_viewed', $evidence->attendance, metadata: ['evidence_id' => $evidence->id]);
        }

        return $disk->response($evidence->path, null, [
            'Content-Type' => $evidence->mime_type,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
