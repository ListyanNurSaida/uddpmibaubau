<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Signatory;
use App\Services\Audit\AuditLogger;
use App\Services\Letters\SignatureImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pejabat penandatangan. Tanda tangan dan stempel hanya dipakai oleh modul
 * dokumen (Persuratan, Laporan) dan tidak pernah disajikan ke publik.
 */
class SignatoryController extends Controller
{
    public const DISK = 'local';

    public function __construct(
        protected AuditLogger $auditLogger,
        protected SignatureImageService $signatures,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('signatories.view');

        return Inertia::render('settings-admin/signatories', [
            'signatories' => Signatory::query()->with('employee:id,name,employee_number')->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (Signatory $signatory) => [
                    ...$signatory->only(['id', 'employee_id', 'name', 'position_title', 'identity_number', 'document_types', 'is_active']),
                    'valid_from' => $signatory->valid_from?->toDateString(),
                    'valid_until' => $signatory->valid_until?->toDateString(),
                    'employee' => $signatory->employee?->only(['id', 'name', 'employee_number']),
                    'signature_url' => $signatory->signature_path ? route('settings.signatories.file', [$signatory, 'signature']) : null,
                    'stamp_url' => $signatory->stamp_path ? route('settings.signatories.file', [$signatory, 'stamp']) : null,
                ]),
            'employees' => Employee::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'employee_number']),
            'documentTypes' => collect(Signatory::DOCUMENT_TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'can' => [
                'create' => $request->user()->can('signatories.create'),
                'update' => $request->user()->can('signatories.update'),
                'delete' => $request->user()->can('signatories.delete'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('signatories.create');

        DB::transaction(function () use ($request): void {
            $signatory = Signatory::query()->create($this->validated($request));
            $this->storeFiles($request, $signatory);
            $this->auditLogger->log('signatories.created', $signatory, newValues: $signatory->only(['name', 'position_title', 'document_types']));
        });

        return back()->with('success', 'Penandatangan ditambahkan.');
    }

    public function update(Request $request, Signatory $signatory): RedirectResponse
    {
        Gate::authorize('signatories.update');

        DB::transaction(function () use ($request, $signatory): void {
            $signatory->update($this->validated($request));
            $this->storeFiles($request, $signatory);

            if ($signatory->wasChanged()) {
                $this->auditLogger->logModelChange('signatories.updated', $signatory);
            }
        });

        return back()->with('success', 'Penandatangan diperbarui.');
    }

    public function destroy(Signatory $signatory): RedirectResponse
    {
        Gate::authorize('signatories.delete');

        $signatory->delete();
        $this->auditLogger->log('signatories.deleted', $signatory, oldValues: $signatory->only(['name', 'position_title']));

        return back()->with('success', 'Penandatangan diarsipkan.');
    }

    public function file(Request $request, Signatory $signatory, string $kind): StreamedResponse
    {
        Gate::authorize('signatories.view');
        $path = match ($kind) {
            'signature' => $signatory->signature_path,
            'stamp' => $signatory->stamp_path,
            default => abort(404),
        };

        abort_if($path === null || ! Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->response($path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:150'],
            'position_title' => ['required', 'string', 'max:150'],
            'identity_number' => ['nullable', 'string', 'max:50'],
            'document_types' => ['required', 'array', 'min:1'],
            'document_types.*' => [Rule::in(array_keys(Signatory::DOCUMENT_TYPES))],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_active' => ['boolean'],
            'signature' => ['nullable', 'file', 'mimes:png', 'max:1024'],
            'signature_data' => ['nullable', 'string', 'max:1500000'],
            'stamp' => ['nullable', 'file', 'mimes:png', 'max:1024'],
        ], attributes: [
            'employee_id' => 'pegawai', 'name' => 'nama', 'position_title' => 'jabatan', 'identity_number' => 'NIP/NIK', 'document_types' => 'jenis dokumen',
            'valid_from' => 'berlaku mulai', 'valid_until' => 'berlaku sampai', 'signature' => 'tanda tangan', 'signature_data' => 'tanda tangan digital', 'stamp' => 'stempel',
        ]);

        return collect($validated)->except(['signature', 'signature_data', 'stamp'])->all();
    }

    protected function storeFiles(Request $request, Signatory $signatory): void
    {
        if (! $request->hasFile('signature') && $request->filled('signature_data')) {
            $old = $signatory->signature_path;
            $path = $this->signatures->storePngDataUrl(
                (string) $request->input('signature_data'),
                "signatories/drawn-{$signatory->id}-".now()->format('YmdHis').'.png',
                self::DISK,
                'signature',
            );
            DB::afterRollBack(fn () => Storage::disk(self::DISK)->delete($path));
            $signatory->forceFill(['signature_path' => $path])->save();

            if ($old !== null) {
                DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($old));
            }

            $this->auditLogger->log('signatories.signature_uploaded', $signatory, metadata: ['source' => 'canvas']);
        }

        foreach (['signature' => 'signature_path', 'stamp' => 'stamp_path'] as $input => $column) {
            if (! $request->hasFile($input)) {
                continue;
            }

            $old = $signatory->{$column};
            $path = $request->file($input)->store('signatories', self::DISK);
            DB::afterRollBack(fn () => Storage::disk(self::DISK)->delete($path));

            $signatory->forceFill([$column => $path])->save();

            if ($old !== null) {
                DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($old));
            }

            $this->auditLogger->log("signatories.{$input}_uploaded", $signatory);
        }
    }
}
