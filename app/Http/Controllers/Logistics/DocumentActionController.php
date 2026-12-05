<?php

namespace App\Http\Controllers\Logistics;

use App\Actions\Logistics\IssueWorkflow;
use App\Actions\Logistics\ProcurementWorkflow;
use App\Actions\Logistics\StockOpnameWorkflow;
use App\Actions\Logistics\StockTransactionWorkflow;
use App\Http\Controllers\Controller;
use App\Models\LogisticDocument;
use App\Services\Logistics\DocumentBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Aksi alur kerja dokumen logistik. Hak akses dan pemisahan tugas diperiksa
 * di sini (permission) dan di workflow (status, pembuat ≠ penyetuju).
 */
class DocumentActionController extends Controller
{
    public function approve(Request $request, LogisticDocument $document, ProcurementWorkflow $procurement, IssueWorkflow $issues, StockTransactionWorkflow $transactions, StockOpnameWorkflow $opnames): RedirectResponse
    {
        $this->visible($request, $document);
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'approved' => ['nullable', 'array'],
            'approved.*' => ['numeric', 'min:0'],
        ], attributes: ['note' => 'catatan', 'approved.*' => 'jumlah disetujui']);
        $user = $request->user();

        match ($document->type) {
            'purchase_request' => $this->authorizeTo('purchase-requests.approve', fn () => $procurement->decidePurchaseRequest($document, $user, true, $validated['note'] ?? null)),
            'issue_request' => $this->authorizeTo('issue-requests.approve', fn () => $issues->approve($document, $validated['approved'] ?? [], $user, $validated['note'] ?? null)),
            'writeoff' => $this->authorizeTo('stock-writeoffs.approve', fn () => $transactions->decideWriteoff($document, $user, true, $validated['note'] ?? null)),
            'opname' => $this->authorizeTo('stock-opnames.approve', fn () => $opnames->approve($document, $user, $validated['note'] ?? null)),
            default => abort(404),
        };

        return back()->with('success', 'Dokumen disetujui.');
    }

    public function reject(Request $request, LogisticDocument $document, ProcurementWorkflow $procurement, IssueWorkflow $issues, StockTransactionWorkflow $transactions, StockOpnameWorkflow $opnames): RedirectResponse
    {
        $this->visible($request, $document);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];
        $user = $request->user();

        match ($document->type) {
            'purchase_request' => $this->authorizeTo('purchase-requests.reject', fn () => $procurement->decidePurchaseRequest($document, $user, false, $reason)),
            'issue_request' => $this->authorizeTo('issue-requests.reject', fn () => $issues->reject($document, $user, $reason)),
            'writeoff' => $this->authorizeTo('stock-writeoffs.reject', fn () => $transactions->decideWriteoff($document, $user, false, $reason)),
            'opname' => $this->authorizeTo('stock-opnames.reject', fn () => $opnames->returnForRecount($document, $user, $reason)),
            default => abort(404),
        };

        return back()->with('success', $document->type === 'opname' ? 'Opname dikembalikan untuk dihitung ulang.' : 'Dokumen ditolak.');
    }

    public function cancel(Request $request, LogisticDocument $document, ProcurementWorkflow $procurement, IssueWorkflow $issues, StockOpnameWorkflow $opnames): RedirectResponse
    {
        $this->visible($request, $document);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];
        $user = $request->user();

        match ($document->type) {
            'purchase_order' => $this->authorizeTo('purchase-orders.void', fn () => $procurement->cancelPurchaseOrder($document, $user, $reason)),
            'issue_request' => $issues->cancel($document, $user, $reason),
            'opname' => $this->authorizeTo('stock-opnames.create', fn () => $opnames->cancel($document, $user, $reason)),
            default => abort(404),
        };

        return back()->with('success', 'Dokumen dibatalkan.');
    }

    public function issueOrder(Request $request, LogisticDocument $document, ProcurementWorkflow $procurement): RedirectResponse
    {
        $this->visible($request, $document);
        abort_unless($document->type === 'purchase_order', 404);
        $this->authorizeTo('purchase-orders.create', fn () => $procurement->issuePurchaseOrder($document, $request->user()));

        return back()->with('success', 'PO diterbitkan.');
    }

    public function inspect(Request $request, LogisticDocument $document, ProcurementWorkflow $procurement): RedirectResponse
    {
        $this->visible($request, $document);
        abort_unless($document->type === 'goods_receipt', 404);
        $validated = $request->validate([
            'results' => ['required', 'array'],
            'results.*.accepted' => ['required', 'numeric', 'min:0'],
            'results.*.rejected' => ['required', 'numeric', 'min:0'],
            'results.*.reason' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ], attributes: ['results.*.accepted' => 'jumlah diterima', 'results.*.rejected' => 'jumlah ditolak', 'results.*.reason' => 'alasan penolakan']);

        $this->authorizeTo('goods-receipts.approve', fn () => $procurement->inspect($document, $validated['results'], $request->user(), $validated['note'] ?? null));

        return back()->with('success', 'Hasil pemeriksaan disimpan.');
    }

    public function prepare(Request $request, LogisticDocument $document, IssueWorkflow $issues): RedirectResponse
    {
        $this->visible($request, $document);
        abort_unless($document->type === 'issue_request', 404);
        $validated = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'picks' => ['required', 'array'],
            'picks.*.quantity' => ['required', 'numeric', 'min:0'],
            'picks.*.lot_id' => ['nullable', 'integer', 'exists:logistic_stock_lots,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ], attributes: ['warehouse_id' => 'gudang', 'picks.*.quantity' => 'jumlah keluar']);

        $this->authorizeTo('logistic-transactions.create', fn () => $issues->issue($document, (int) $validated['warehouse_id'], $validated['picks'], $request->user(), $validated['note'] ?? null));

        return back()->with('success', 'Barang dikeluarkan. Cetak bukti pengeluaran untuk serah terima.');
    }

    public function confirm(Request $request, LogisticDocument $document, IssueWorkflow $issues): RedirectResponse
    {
        $this->visible($request, $document);
        abort_unless($document->type === 'issue_request', 404);
        $validated = $request->validate(['recipient_name' => ['nullable', 'string', 'max:150']], attributes: ['recipient_name' => 'nama penerima']);
        abort_unless($document->requester_id === $request->user()->id || $request->user()->can('logistic-transactions.create'), 403);
        $issues->confirm($document, $request->user(), $validated['recipient_name'] ?? null);

        return back()->with('success', 'Penerimaan barang dikonfirmasi.');
    }

    public function approveEmergency(Request $request, LogisticDocument $document, IssueWorkflow $issues): RedirectResponse
    {
        $this->visible($request, $document);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $this->authorizeTo('issue-requests.approve', fn () => $issues->approveEmergency($document, $request->user(), $note));

        return back()->with('success', 'Pengeluaran darurat disahkan.');
    }

    public function count(Request $request, LogisticDocument $document, StockOpnameWorkflow $opnames): RedirectResponse
    {
        $this->visible($request, $document);
        abort_unless($document->type === 'opname', 404);
        $validated = $request->validate([
            'counts' => ['nullable', 'array'],
            'counts.*.counted' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'counts.*.note' => ['nullable', 'string', 'max:500'],
            'found' => ['nullable', 'array', 'max:50'],
            'found.*.item_id' => ['required', Rule::exists('logistic_items', 'id')],
            'found.*.counted' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'found.*.batch_no' => ['nullable', 'string', 'max:60'],
            'found.*.expiry_date' => ['nullable', 'date'],
            'found.*.serial_no' => ['nullable', 'string', 'max:80'],
            'found.*.note' => ['nullable', 'string', 'max:500'],
            'submit' => ['boolean'],
        ], attributes: ['counts.*.counted' => 'hasil hitung', 'found.*.item_id' => 'barang', 'found.*.counted' => 'hasil hitung']);

        $this->authorizeTo('stock-opnames.create', function () use ($opnames, $document, $validated, $request): void {
            $opnames->saveCount($document, $validated['counts'] ?? [], $validated['found'] ?? [], $request->user());

            if ($request->boolean('submit')) {
                $opnames->submit($document, $request->user());
            }
        });

        return back()->with('success', $request->boolean('submit') ? 'Hasil opname diajukan untuk disahkan.' : 'Hasil hitung disimpan.');
    }

    public function reverse(Request $request, LogisticDocument $document, StockTransactionWorkflow $transactions): RedirectResponse
    {
        $this->visible($request, $document);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];
        $this->authorizeTo('logistic-transactions.void', fn () => $transactions->reverse($document, $request->user(), $reason));

        return back()->with('success', 'Reversal dicatat di kartu stok.');
    }

    public function upload(Request $request, LogisticDocument $document, DocumentBook $book): RedirectResponse
    {
        $this->visible($request, $document);
        abort_unless(DocumentController::abilities($document, $request->user())['upload'], 403);
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'kind' => ['required', Rule::in(array_keys(config('logistics.file_kinds')))],
        ], attributes: ['file' => 'berkas', 'kind' => 'jenis berkas']);

        $book->storeFile($document, $validated['file'], $validated['kind'], $request->user());
        $book->event($document, 'file_uploaded', config("logistics.file_kinds.{$validated['kind']}"), $request->user());

        return back()->with('success', 'Bukti diunggah.');
    }

    protected function visible(Request $request, LogisticDocument $document): void
    {
        abort_unless(! $request->user()->isHospitalUser() && $document->isVisibleTo($request->user()), 404);
    }

    protected function authorizeTo(string $permission, callable $callback): mixed
    {
        abort_unless(request()->user()->can($permission), 403);

        return $callback();
    }
}
