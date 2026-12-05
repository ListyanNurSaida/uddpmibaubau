<?php

namespace App\Services\Logistics;

use App\Models\LogisticDocument;
use App\Models\LogisticDocumentEvent;
use App\Models\LogisticDocumentLine;
use App\Models\LogisticFile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Pembuatan dokumen bernomor, riwayat, audit, dan bukti berkas.
 */
class DocumentBook
{
    public function __construct(protected NumberGenerator $numbers, protected AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $lines
     */
    public function create(string $type, array $attributes, array $lines, User $actor, string $status): LogisticDocument
    {
        $date = Carbon::parse($attributes['document_date'] ?? today());
        $document = LogisticDocument::query()->create([
            ...$attributes,
            'type' => $type,
            'status' => $status,
            'document_date' => $date->toDateString(),
            'number' => $this->numbers->next("logistics.numbering.{$type}", $date, fn (string $number) => LogisticDocument::query()->where('number', $number)->exists()),
            'created_by' => $actor->id,
        ]);

        $this->replaceLines($document, $lines);
        $this->event($document, 'created', $attributes['notes'] ?? null, $actor);
        $this->audit->log("logistics.{$type}_created", $document, newValues: ['number' => $document->number, 'status' => $status]);

        return $document;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public function replaceLines(LogisticDocument $document, array $lines): void
    {
        $document->lines()->get()->each->delete();

        foreach ($lines as $line) {
            LogisticDocumentLine::query()->create([
                'logistic_document_id' => $document->id,
                'logistic_item_id' => $line['item_id'],
                'source_line_id' => $line['source_line_id'] ?? null,
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'] ?? null,
                'tax_percent' => $line['tax_percent'] ?? null,
                'batch_no' => trim((string) ($line['batch_no'] ?? '')),
                'expiry_date' => $line['expiry_date'] ?? null,
                'serial_no' => trim((string) ($line['serial_no'] ?? '')),
                'condition' => $line['condition'] ?? null,
                'system_quantity' => $line['system_quantity'] ?? null,
                'note' => $line['note'] ?? null,
            ]);
        }

        $total = $document->lines()->get()->sum(fn (LogisticDocumentLine $line) => $line->unit_price === null ? 0 : $line->lineTotal());
        $document->forceFill(['total_amount' => in_array($document->type, ['purchase_request', 'purchase_order', 'goods_receipt'], true) ? $total : null])->save();
    }

    /**
     * Ubah status dengan pencatatan riwayat dan audit.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function transition(LogisticDocument $document, string $status, string $event, User $actor, ?string $note = null, array $attributes = []): void
    {
        $old = $document->status;
        $document->forceFill(['status' => $status, ...$attributes])->save();
        $this->event($document, $event, $note, $actor);
        $this->audit->log("logistics.{$document->type}_{$event}", $document, ['status' => $old], ['status' => $status], reason: $note);
    }

    public function event(LogisticDocument $document, string $event, ?string $note, ?User $actor): void
    {
        LogisticDocumentEvent::query()->create(['logistic_document_id' => $document->id, 'event' => $event, 'note' => $note, 'user_id' => $actor?->id]);
    }

    public function storeFile(Model $attachable, UploadedFile $file, string $kind, User $actor): LogisticFile
    {
        $folder = $attachable instanceof LogisticDocument ? 'documents' : 'assets';
        $path = $file->storeAs("logistics/{$folder}/{$attachable->getKey()}", Str::uuid().'.'.($file->extension() ?: 'bin'), 'local');

        return LogisticFile::query()->create([
            'attachable_type' => $attachable->getMorphClass(),
            'attachable_id' => $attachable->getKey(),
            'kind' => $kind,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize() ?: 0,
            'uploaded_by' => $actor->id,
        ]);
    }

    public static function eventLabel(string $event): string
    {
        return [
            'created' => 'Dibuat', 'updated' => 'Diubah', 'submitted' => 'Diajukan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak',
            'returned' => 'Dikembalikan untuk dihitung ulang', 'ordered' => 'Dipesan', 'issued' => 'Diterbitkan/dikeluarkan', 'inspected' => 'Diperiksa',
            'posted' => 'Diposting ke kartu stok', 'received' => 'Diterima unit', 'cancelled' => 'Dibatalkan', 'reversed' => 'Reversal',
            'counted' => 'Hasil hitung disimpan', 'emergency_approved' => 'Pengeluaran darurat disahkan', 'file_uploaded' => 'Bukti diunggah',
        ][$event] ?? $event;
    }
}
