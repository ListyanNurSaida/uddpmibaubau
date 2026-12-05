<?php

namespace App\Services\Logistics;

use App\Models\LogisticDocument;
use App\Models\LogisticDocumentEvent;
use App\Models\LogisticDocumentLine;
use App\Models\LogisticFile;
use App\Models\LogisticItem;
use App\Models\LogisticMovement;
use App\Models\LogisticStockLot;
use App\Models\ReferenceItem;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WorkUnit;

/**
 * Bentuk data dokumen logistik untuk halaman Inertia dan ekspor.
 */
class DocumentPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function row(LogisticDocument $document): array
    {
        return [
            'id' => $document->id,
            'type' => $document->type,
            'type_label' => $document->definition()['short'],
            'number' => $document->number,
            'document_date' => $document->document_date->toDateString(),
            'status' => $document->status,
            'status_label' => $document->statusLabel(),
            'status_tone' => config("logistics.status_tones.{$document->status}", 'neutral'),
            'emergency' => $document->emergency,
            'emergency_pending' => $document->emergency && $document->approved_at === null && in_array($document->status, ['issued', 'received'], true),
            'warehouse' => $document->warehouse?->name,
            'target_warehouse' => $document->targetWarehouse?->name,
            'vendor' => $document->vendor?->name,
            'work_unit' => $document->workUnit?->name,
            'requester' => $document->requester?->name ?? $document->recipient_name,
            'creator' => $document->creator?->name,
            'purpose' => $document->purpose,
            'total_amount' => $document->total_amount,
            'lines_count' => $document->lines_count ?? null,
            'receipt_result' => $document->receipt_result,
            'receipt_result_label' => $document->receipt_result ? config("logistics.receipt_results.{$document->receipt_result}") : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(LogisticDocument $document): array
    {
        return [
            ...self::row($document),
            'type_label_long' => $document->definition()['label'],
            'warehouse_id' => $document->warehouse_id,
            'target_warehouse_id' => $document->target_warehouse_id,
            'vendor_id' => $document->vendor_id,
            'work_unit_id' => $document->work_unit_id,
            'parent_id' => $document->parent_id,
            'reference_number' => $document->reference_number,
            'invoice_number' => $document->invoice_number,
            'reason_type' => $document->reason_type,
            'reason_label' => $document->reason_type ? config("logistics.writeoff_reasons.{$document->reason_type}") : null,
            'needed_by' => $document->needed_by?->toDateString(),
            'expected_at' => $document->expected_at?->toDateString(),
            'notes' => $document->notes,
            'approver' => $document->approver?->name,
            'approved_at' => $document->approved_at?->toIso8601String(),
            'approval_note' => $document->approval_note,
            'poster' => $document->poster?->name,
            'posted_at' => $document->posted_at?->toIso8601String(),
            'receiver' => $document->receiver?->name,
            'recipient_name' => $document->recipient_name,
            'received_at' => $document->received_at?->toIso8601String(),
            'canceller' => $document->canceller?->name,
            'cancelled_at' => $document->cancelled_at?->toIso8601String(),
            'cancel_reason' => $document->cancel_reason,
            'parent' => $document->parent ? ['id' => $document->parent->id, 'number' => $document->parent->number, 'type_label' => $document->parent->definition()['short'], 'status_label' => $document->parent->statusLabel()] : null,
            'children' => $document->children->map(fn (LogisticDocument $child) => [
                'id' => $child->id, 'number' => $child->number, 'type_label' => $child->definition()['short'], 'status_label' => $child->statusLabel(), 'document_date' => $child->document_date->toDateString(),
            ])->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function line(LogisticDocumentLine $line, ?float $remaining = null): array
    {
        $item = $line->item;

        return [
            'id' => $line->id,
            'item_id' => $line->logistic_item_id,
            'item_code' => $item->code,
            'item_name' => $item->name,
            'unit' => $item->unit?->name,
            'track_batch' => $item->track_batch,
            'track_expiry' => $item->track_expiry,
            'track_serial' => $item->track_serial,
            'source_line_id' => $line->source_line_id,
            'quantity' => (float) $line->quantity,
            'approved_quantity' => $line->approved_quantity === null ? null : (float) $line->approved_quantity,
            'accepted_quantity' => $line->accepted_quantity === null ? null : (float) $line->accepted_quantity,
            'rejected_quantity' => $line->rejected_quantity === null ? null : (float) $line->rejected_quantity,
            'system_quantity' => $line->system_quantity === null ? null : (float) $line->system_quantity,
            'reject_reason' => $line->reject_reason,
            'unit_price' => $line->unit_price === null ? null : (float) $line->unit_price,
            'tax_percent' => $line->tax_percent === null ? null : (float) $line->tax_percent,
            'line_total' => $line->unit_price === null ? null : $line->lineTotal(),
            'batch_no' => $line->batch_no,
            'expiry_date' => $line->expiry_date?->toDateString(),
            'serial_no' => $line->serial_no,
            'condition' => $line->condition,
            'condition_label' => $line->condition ? config("logistics.conditions.{$line->condition}") : null,
            'note' => $line->note,
            'remaining' => $remaining,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function movement(LogisticMovement $movement): array
    {
        return [
            'id' => $movement->id,
            'type' => $movement->type,
            'type_label' => config("logistics.movement_types.{$movement->type}", $movement->type),
            'item_name' => $movement->item->name,
            'item_code' => $movement->item->code,
            'unit' => $movement->item->unit?->name,
            'warehouse' => $movement->warehouse->name,
            'lot' => $movement->lot->label(),
            'batch_no' => $movement->lot->batch_no,
            'expiry_date' => $movement->lot->expiry_date?->toDateString(),
            'serial_no' => $movement->lot->serial_no,
            'quantity' => (float) $movement->quantity,
            'unit_cost' => $movement->unit_cost === null ? null : (float) $movement->unit_cost,
            'is_reversal' => $movement->reversal_of_id !== null,
            'note' => $movement->note,
            'user' => $movement->user?->name,
            'occurred_at' => $movement->occurred_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(LogisticDocumentEvent $event): array
    {
        return ['id' => $event->id, 'event' => $event->event, 'label' => DocumentBook::eventLabel($event->event), 'note' => $event->note, 'user' => $event->user?->name, 'created_at' => $event->created_at?->toIso8601String()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function file(LogisticFile $file): array
    {
        return [
            'id' => $file->id, 'kind' => $file->kind, 'kind_label' => config("logistics.file_kinds.{$file->kind}", $file->kind), 'name' => $file->original_name,
            'size' => $file->size, 'user' => $file->user?->name, 'created_at' => $file->created_at?->toIso8601String(), 'url' => route('logistics.files.show', $file),
        ];
    }

    /**
     * Pilihan untuk formulir dokumen.
     *
     * @return array<string, mixed>
     */
    public static function options(User $user): array
    {
        return [
            'items' => LogisticItem::query()->active()->with('unit:id,name')->orderBy('name')->get()->map(fn (LogisticItem $item) => [
                'id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'unit' => $item->unit?->name, 'track_batch' => $item->track_batch,
                'track_expiry' => $item->track_expiry, 'track_serial' => $item->track_serial, 'default_warehouse_id' => $item->default_warehouse_id,
            ])->values(),
            'warehouses' => Warehouse::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
            'vendors' => Vendor::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
            'work_units' => WorkUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => ReferenceItem::query()->ofType('logistic-categories')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'types' => collect(config('logistics.types'))->map(fn (array $type, string $key) => ['key' => $key, 'label' => $type['label'], 'short' => $type['short']])->values(),
            'statuses' => config('logistics.statuses'),
            'writeoff_reasons' => config('logistics.writeoff_reasons'),
            'conditions' => config('logistics.conditions'),
            'file_kinds' => config('logistics.file_kinds'),
            'default_work_unit_id' => $user->employee?->work_unit_id,
        ];
    }

    /**
     * Lot tersedia di gudang (untuk memilih batch barang keluar).
     *
     * @return list<array<string, mixed>>
     */
    public static function lots(?int $warehouseId): array
    {
        if (! $warehouseId) {
            return [];
        }

        return LogisticStockLot::query()->where('warehouse_id', $warehouseId)->where('quantity', '>', 0)
            ->orderBy('logistic_item_id')->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->orderBy('id')->get()
            ->map(fn (LogisticStockLot $lot) => [
                'id' => $lot->id, 'item_id' => $lot->logistic_item_id, 'label' => $lot->label(), 'quantity' => (float) $lot->quantity,
                'expiry_date' => $lot->expiry_date?->toDateString(), 'expired' => $lot->expiry_date !== null && $lot->expiry_date->lt(today()),
            ])->all();
    }
}
