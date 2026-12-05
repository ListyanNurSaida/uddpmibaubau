<?php

namespace App\Http\Controllers\Laboratory;

use App\Actions\Laboratory\RecordLabTest;
use App\Actions\Laboratory\RejectLabTest;
use App\Actions\Laboratory\ValidateLabTest;
use App\Http\Controllers\Controller;
use App\Models\BloodUnit;
use App\Models\LabParameter;
use App\Models\LabTest;
use App\Models\LabTestDetail;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar kerja laboratorium, input hasil, dan validasi.
 * Hasil laboratorium adalah data kesehatan: hanya untuk lab-results.view.
 */
class LabTestController extends Controller
{
    public const TABS = ['pending' => 'Belum diperiksa', 'submitted' => 'Menunggu validasi', 'done' => 'Selesai'];

    public function index(Request $request): Response
    {
        Gate::authorize('lab-results.view');
        $tab = array_key_exists($request->input('tab'), self::TABS) ? $request->input('tab') : 'pending';

        $query = BloodUnit::query()
            ->with(['donation:id,donation_number,donor_id', 'donation.donor:id,donor_number,name,blood_group,rhesus', 'labTests' => fn ($q) => $q->with('enteredBy:id,name')->limit(1)])
            ->where('processing_status', '!=', 'voided')
            ->when($tab === 'pending', fn (Builder $q) => $q->where('lab_status', 'pending')->whereDoesntHave('labTests', fn (Builder $t) => $t->where('status', 'submitted')))
            ->when($tab === 'submitted', fn (Builder $q) => $q->whereHas('labTests', fn (Builder $t) => $t->where('status', 'submitted')))
            ->when($tab === 'done', fn (Builder $q) => $q->whereIn('lab_status', ['pass', 'fail']))
            ->when($request->filled('search'), fn (Builder $q) => $q->where('bag_number', 'like', '%'.strtoupper((string) $request->input('search')).'%'));

        $records = TableQuery::fromRequest($request, sortable: ['collected_at', 'bag_number'], searchable: [], defaultSort: 'collected_at', defaultDirection: $tab === 'done' ? 'desc' : 'asc')->apply($query);

        return Inertia::render('lab/index', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'counts' => [
                'pending' => BloodUnit::query()->where('processing_status', '!=', 'voided')->where('lab_status', 'pending')->whereDoesntHave('labTests', fn (Builder $t) => $t->where('status', 'submitted'))->count(),
                'submitted' => LabTest::query()->where('status', 'submitted')->count(),
            ],
            'records' => $records->through(fn (BloodUnit $unit) => [
                'id' => $unit->id,
                'bag_number' => $unit->bag_number,
                'collected_at' => $unit->collected_at->toIso8601String(),
                'lab_status' => $unit->lab_status,
                'blood_group' => $unit->bloodGroupLabel(),
                'declared_group' => $unit->donation->donor->bloodGroupLabel(),
                'donation_number' => $unit->donation->donation_number,
                'latest_test' => ($test = $unit->labTests->first()) ? ['id' => $test->id, 'status' => $test->status, 'entered_by' => $test->enteredBy?->name] : null,
            ]),
            'query' => $request->only(['tab', 'search', 'sort', 'direction', 'per_page', 'page']),
            'parametersConfigured' => LabParameter::query()->where('is_active', true)->where('required_for_release', true)->exists(),
            'can' => ['create' => $request->user()->can('lab-results.create'), 'approve' => $request->user()->can('lab-results.approve')],
        ]);
    }

    public function create(BloodUnit $unit): Response
    {
        Gate::authorize('lab-results.create');

        return Inertia::render('lab/create', [
            'unit' => [
                'id' => $unit->id,
                'bag_number' => $unit->bag_number,
                'collected_at' => $unit->collected_at->toIso8601String(),
                'declared_group' => $unit->donation->donor->bloodGroupLabel(),
                'lab_status' => $unit->lab_status,
            ],
            'parameters' => LabParameter::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (LabParameter $parameter) => $parameter->only(['id', 'code', 'name', 'method', 'result_type', 'options', 'pass_values', 'unit', 'required_for_release', 'sop_reference'])),
            'abo' => config('stock.abo'),
            'rh' => config('stock.rh'),
        ]);
    }

    public function store(Request $request, BloodUnit $unit, RecordLabTest $recorder): RedirectResponse
    {
        Gate::authorize('lab-results.create');

        $parameters = LabParameter::query()->where('is_active', true)->get();
        $rules = [
            'abo' => ['required', Rule::in(config('stock.abo'))],
            'rh' => ['required', Rule::in(array_keys(config('stock.rh')))],
            'tested_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toDateTimeString()],
            'notes' => ['nullable', 'string', 'max:500'],
            'results' => ['array'],
        ];
        $attributes = ['abo' => 'golongan ABO', 'rh' => 'rhesus', 'tested_at' => 'waktu pemeriksaan'];

        foreach ($parameters as $parameter) {
            $key = "results.{$parameter->id}";
            $rules["{$key}.result"] = [
                $parameter->required_for_release ? 'required' : 'nullable',
                ...match ($parameter->result_type) {
                    'select' => [Rule::in(array_keys($parameter->options ?? []))],
                    'number' => ['numeric'],
                    default => ['string', 'max:100'],
                },
            ];
            $rules["{$key}.reagent_lot"] = ['nullable', 'string', 'max:60'];
            $rules["{$key}.notes"] = ['nullable', 'string', 'max:255'];
            $attributes["{$key}.result"] = 'hasil '.$parameter->name;
        }

        $test = $recorder->handle($unit, $request->validate($rules, attributes: $attributes), $request->user());

        return to_route('lab.tests.show', $test)->with('success', 'Hasil disimpan dan menunggu validasi petugas lain.');
    }

    public function show(Request $request, LabTest $test): Response
    {
        Gate::authorize('lab-results.view');
        $test->load(['unit.donation.donor', 'details', 'enteredBy:id,name', 'validatedBy:id,name']);
        $unit = $test->unit;

        return Inertia::render('lab/show', [
            'test' => [
                ...$test->only(['id', 'abo', 'rh', 'status', 'outcome', 'notes', 'validation_note']),
                'blood_group' => $test->abo.(config("stock.rh.{$test->rh}") ?? ''),
                'tested_at' => $test->tested_at->toIso8601String(),
                'validated_at' => $test->validated_at?->toIso8601String(),
                'entered_by' => $test->enteredBy?->name,
                'validated_by' => $test->validatedBy?->name,
                'details' => $test->details->map(fn (LabTestDetail $detail) => [
                    'id' => $detail->id,
                    'name' => $detail->parameter['name'] ?? '?',
                    'method' => $detail->parameter['method'] ?? null,
                    'unit' => $detail->parameter['unit'] ?? null,
                    'result' => $detail->result,
                    'result_label' => $detail->result !== null ? ($detail->parameter['options'][$detail->result] ?? $detail->result) : null,
                    'is_pass' => $detail->is_pass,
                    'required' => $detail->required_for_release,
                    'reagent_lot' => $detail->reagent_lot,
                    'notes' => $detail->notes,
                ]),
            ],
            'unit' => [
                'id' => $unit->id,
                'bag_number' => $unit->bag_number,
                'lab_status' => $unit->lab_status,
                'collected_at' => $unit->collected_at->toIso8601String(),
                'declared_group' => $unit->donation->donor->bloodGroupLabel(),
                'donor_confirmed' => $unit->donation->donor->blood_group_confirmed,
            ],
            'history' => $unit->labTests()->with(['enteredBy:id,name', 'validatedBy:id,name'])->get()
                ->map(fn (LabTest $item) => [
                    'id' => $item->id,
                    'status' => $item->status,
                    'outcome' => $item->outcome,
                    'tested_at' => $item->tested_at->toIso8601String(),
                    'entered_by' => $item->enteredBy?->name,
                    'validated_by' => $item->validatedBy?->name,
                ]),
            'can' => [
                'validate' => $request->user()->can('lab-results.approve') && $test->status === 'submitted' && ($request->user()->isSuperAdmin() || $test->entered_by !== $request->user()->id),
                'selfEntered' => ! $request->user()->isSuperAdmin() && $test->entered_by === $request->user()->id,
                'retest' => $request->user()->can('lab-results.create') && $test->status !== 'submitted',
            ],
        ]);
    }

    public function validateTest(Request $request, LabTest $test, ValidateLabTest $validator): RedirectResponse
    {
        Gate::authorize('lab-results.approve');
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $test = $validator->handle($test, $request->user(), $validated['note'] ?? null);

        return back()->with($test->outcome === 'pass' ? 'success' : 'error', $test->outcome === 'pass'
            ? 'Hasil tervalidasi: memenuhi syarat. Produk dapat dirilis oleh petugas berwenang.'
            : 'Hasil tervalidasi: TIDAK memenuhi syarat. Semua produk dari kantong ini dinyatakan tidak layak.');
    }

    public function reject(Request $request, LabTest $test, RejectLabTest $rejecter): RedirectResponse
    {
        Gate::authorize('lab-results.approve');
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], attributes: ['reason' => 'alasan']);

        $rejecter->handle($test, $request->user(), $validated['reason']);

        return back()->with('success', 'Hasil dikembalikan untuk diperiksa/diinput ulang.');
    }
}
