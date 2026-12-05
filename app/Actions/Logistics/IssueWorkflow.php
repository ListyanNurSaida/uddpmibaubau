<?php

namespace App\Actions\Logistics;

use App\Models\LogisticDocument;
use App\Models\User;
use App\Services\Logistics\DocumentBook;
use App\Services\Logistics\InventoryLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengeluaran barang (PRD 10.3): permintaan unit → persetujuan →
 * pengeluaran oleh gudang (batch dicatat, FEFO) → konfirmasi penerima.
 * Pengeluaran darurat dicatat dulu dan wajib disahkan menyusul.
 */
class IssueWorkflow
{
    use GuardsDocuments;

    public function __construct(protected DocumentBook $book, protected InventoryLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function request(array $data, array $lines, User $actor): LogisticDocument
    {
        return DB::transaction(fn () => $this->book->create('issue_request', [
            ...$data, 'requester_id' => $actor->id, 'emergency' => false,
        ], $lines, $actor, 'submitted'), 3);
    }

    /**
     * @param  array<int, float|int|string>  $approved  jumlah disetujui per id baris
     */
    public function approve(LogisticDocument $document, array $approved, User $actor, ?string $note): void
    {
        DB::transaction(function () use ($document, $approved, $actor, $note): void {
            $document = $this->locked($document, 'issue_request', ['submitted']);
            $this->assertNotSelf($document, $actor, 'menyetujui permintaan barang Anda sendiri');
            $total = 0.0;

            foreach ($document->lines()->with('item')->get() as $line) {
                $value = round((float) ($approved[$line->id] ?? $line->quantity), 3);

                if ($value < 0 || $value > (float) $line->quantity + 0.0005) {
                    throw ValidationException::withMessages(["approved.{$line->id}" => "Jumlah disetujui {$line->item->name} harus 0 sampai jumlah diminta."]);
                }

                $line->forceFill(['approved_quantity' => $value])->save();
                $total += $value;
            }

            if ($total <= 0) {
                throw ValidationException::withMessages(['approved' => 'Minimal satu barang disetujui. Gunakan Tolak bila seluruh permintaan tidak disetujui.']);
            }

            $this->book->transition($document, 'approved', 'approved', $actor, $note, ['approved_at' => now(), 'approved_by' => $actor->id, 'approval_note' => $note]);
        });
    }

    public function reject(LogisticDocument $document, User $actor, string $reason): void
    {
        DB::transaction(function () use ($document, $actor, $reason): void {
            $document = $this->locked($document, 'issue_request', ['submitted', 'approved']);
            $this->assertNotSelf($document, $actor, 'menolak permintaan barang Anda sendiri');
            $this->book->transition($document, 'rejected', 'rejected', $actor, $reason, ['approved_by' => $actor->id, 'approval_note' => $reason]);
        });
    }

    public function cancel(LogisticDocument $document, User $actor, string $reason): void
    {
        DB::transaction(function () use ($document, $actor, $reason): void {
            $document = $this->locked($document, 'issue_request', ['submitted', 'approved']);

            if (! $actor->isSuperAdmin() && $document->requester_id !== $actor->id) {
                throw ValidationException::withMessages(['status' => 'Hanya pemohon yang dapat membatalkan permintaan ini.']);
            }

            $this->book->transition($document, 'cancelled', 'cancelled', $actor, $reason, ['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
        });
    }

    /**
     * Gudang mengeluarkan barang. Jumlah keluar ≤ disetujui; batch boleh
     * dipilih, bila kosong dialokasikan FEFO.
     *
     * @param  array<int, array{quantity: float|int|string, lot_id?: int|null}>  $picks  per id baris
     */
    public function issue(LogisticDocument $document, int $warehouseId, array $picks, User $actor, ?string $note): void
    {
        DB::transaction(function () use ($document, $warehouseId, $picks, $actor, $note): void {
            $document = $this->locked($document, 'issue_request', ['approved']);
            $entries = [];

            foreach ($document->lines()->with('item')->get() as $line) {
                $pick = $picks[$line->id] ?? ['quantity' => $line->approved_quantity];
                $quantity = round((float) $pick['quantity'], 3);

                if ($quantity < 0 || $quantity > (float) $line->approved_quantity + 0.0005) {
                    throw ValidationException::withMessages(["picks.{$line->id}.quantity" => "Jumlah keluar {$line->item->name} melebihi jumlah disetujui."]);
                }

                $line->forceFill(['accepted_quantity' => $quantity])->save();

                if ($quantity > 0) {
                    $entries[] = ['item_id' => $line->logistic_item_id, 'warehouse_id' => $warehouseId, 'quantity' => -$quantity, 'type' => 'issue_request', 'line_id' => $line->id, 'lot_id' => $pick['lot_id'] ?? null];
                }
            }

            if ($entries === []) {
                throw ValidationException::withMessages(['picks' => 'Tidak ada barang yang dikeluarkan.']);
            }

            $document->forceFill(['warehouse_id' => $warehouseId])->save();
            $this->ledger->post($document, $entries, $actor);
            $this->book->transition($document, 'issued', 'issued', $actor, $note, ['posted_at' => now(), 'posted_by' => $actor->id]);
        });
    }

    /**
     * Pengeluaran darurat: langsung dikeluarkan, persetujuan menyusul.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function emergency(array $data, array $lines, User $actor): LogisticDocument
    {
        return DB::transaction(function () use ($data, $lines, $actor): LogisticDocument {
            $document = $this->book->create('issue_request', [...$data, 'emergency' => true], $lines, $actor, 'approved');
            $entries = [];

            foreach ($document->lines()->get() as $index => $line) {
                $line->forceFill(['approved_quantity' => $line->quantity, 'accepted_quantity' => $line->quantity])->save();
                $entries[] = [
                    'item_id' => $line->logistic_item_id, 'warehouse_id' => $document->warehouse_id, 'quantity' => -(float) $line->quantity,
                    'type' => 'issue_request', 'line_id' => $line->id, 'lot_id' => $lines[$index]['lot_id'] ?? null,
                ];
            }

            $this->ledger->post($document, $entries, $actor);
            $this->book->transition($document, 'issued', 'issued', $actor, 'Pengeluaran darurat — menunggu pengesahan', ['posted_at' => now(), 'posted_by' => $actor->id]);

            return $document;
        }, 3);
    }

    public function approveEmergency(LogisticDocument $document, User $actor, ?string $note): void
    {
        DB::transaction(function () use ($document, $actor, $note): void {
            $document = $this->locked($document, 'issue_request', ['issued', 'received']);

            if (! $document->emergency || $document->approved_at !== null) {
                throw ValidationException::withMessages(['status' => 'Dokumen ini bukan pengeluaran darurat yang menunggu pengesahan.']);
            }

            $this->assertNotSelf($document, $actor, 'mengesahkan pengeluaran darurat yang Anda catat sendiri');
            $document->forceFill(['approved_at' => now(), 'approved_by' => $actor->id, 'approval_note' => $note])->save();
            $this->book->event($document, 'emergency_approved', $note, $actor);
        });
    }

    /**
     * Konfirmasi penerima: oleh pemohon sendiri, atau dicatat petugas gudang
     * berdasarkan serah terima fisik (nama penerima wajib).
     */
    public function confirm(LogisticDocument $document, User $actor, ?string $recipientName): void
    {
        DB::transaction(function () use ($document, $actor, $recipientName): void {
            $document = $this->locked($document, 'issue_request', ['issued']);
            $self = $document->requester_id === $actor->id;

            if (! $self && blank($recipientName)) {
                throw ValidationException::withMessages(['recipient_name' => 'Nama penerima wajib diisi bila konfirmasi dicatat petugas.']);
            }

            $this->book->transition($document, 'received', 'received', $actor, $self ? null : "Diterima oleh {$recipientName}", [
                'received_at' => now(), 'received_by' => $actor->id, 'recipient_name' => $self ? $actor->name : $recipientName,
            ]);
        });
    }
}
