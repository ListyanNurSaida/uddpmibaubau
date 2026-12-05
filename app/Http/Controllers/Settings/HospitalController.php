<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\HospitalRequest;
use App\Models\Hospital;
use App\Services\Audit\AuditLogger;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HospitalController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * Kolom pencarian yang sama untuk tabel dan ekspor.
     *
     * @var list<string>
     */
    public const SEARCHABLE = ['code', 'name', 'city', 'contact_person'];

    public function index(Request $request): Response
    {
        Gate::authorize('hospitals.view');

        $records = TableQuery::fromRequest($request, sortable: ['code', 'name', 'city'], searchable: self::SEARCHABLE, defaultSort: 'name', defaultDirection: 'asc')
            ->apply($this->filtered($request));

        return Inertia::render('settings-admin/hospitals', [
            'records' => $records,
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page', 'facility_type', 'status']),
            'facilityTypes' => $this->options(Hospital::FACILITY_TYPES),
            'ownerships' => $this->options(Hospital::OWNERSHIPS),
            'can' => [
                'create' => $request->user()->can('hospitals.create'),
                'update' => $request->user()->can('hospitals.update'),
                'delete' => $request->user()->can('hospitals.delete'),
                'export' => $request->user()->can('hospitals.export'),
                'manage' => $request->user()->can('hospitals.manage'),
            ],
        ]);
    }

    public function store(HospitalRequest $request): RedirectResponse
    {
        $hospital = Hospital::query()->create([...$request->validated(), 'code' => strtoupper($request->validated('code'))]);
        $this->auditLogger->log('hospitals.created', $hospital, newValues: $hospital->only(['code', 'name', 'facility_type']));

        return back()->with('success', 'Fasilitas kesehatan ditambahkan.');
    }

    public function update(HospitalRequest $request, Hospital $hospital): RedirectResponse
    {
        $hospital->update([...$request->validated(), 'code' => strtoupper($request->validated('code'))]);

        if ($hospital->wasChanged()) {
            $this->auditLogger->logModelChange('hospitals.updated', $hospital);
        }

        return back()->with('success', 'Fasilitas kesehatan diperbarui.');
    }

    public function destroy(Hospital $hospital): RedirectResponse
    {
        Gate::authorize('hospitals.delete');

        $hospital->delete();
        $this->auditLogger->log('hospitals.deleted', $hospital, oldValues: $hospital->only(['code', 'name']));

        return back()->with('success', 'Fasilitas kesehatan diarsipkan.');
    }

    /**
     * Ekspor CSV mengikuti filter yang sama dengan tabel.
     */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('hospitals.export');

        $hospitals = $this->filtered($request)
            ->when($request->filled('search'), fn ($query) => $query->where(function ($inner) use ($request): void {
                foreach (self::SEARCHABLE as $column) {
                    $inner->orWhere($column, 'like', '%'.$request->string('search').'%');
                }
            }))
            ->orderBy('name')
            ->get();

        $this->auditLogger->log('hospitals.exported', metadata: ['rows' => $hospitals->count(), 'filters' => $request->only(['search', 'facility_type', 'status'])]);

        return response()->streamDownload(function () use ($hospitals): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Kode', 'Nama', 'Jenis', 'Kelas', 'Kepemilikan', 'Alamat', 'Kota', 'Telepon', 'Email', 'Narahubung', 'Telepon Narahubung', 'Status'], ';');

            foreach ($hospitals as $hospital) {
                fputcsv($handle, [
                    $hospital->code, $hospital->name, Hospital::FACILITY_TYPES[$hospital->facility_type] ?? $hospital->facility_type, $hospital->class,
                    Hospital::OWNERSHIPS[$hospital->ownership] ?? '', $hospital->address, $hospital->city, $hospital->phone, $hospital->email,
                    $hospital->contact_person, $hospital->contact_phone, $hospital->is_active ? 'Aktif' : 'Nonaktif',
                ], ';');
            }

            fclose($handle);
        }, 'fasilitas-kesehatan.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<Hospital>
     */
    protected function filtered(Request $request)
    {
        return Hospital::query()
            ->when($request->filled('facility_type'), fn ($query) => $query->where('facility_type', $request->string('facility_type')))
            ->when($request->input('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn ($query) => $query->where('is_active', false));
    }

    /**
     * @param  array<string, string>  $options
     * @return list<array{value: string, label: string}>
     */
    protected function options(array $options): array
    {
        return collect($options)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();
    }
}
