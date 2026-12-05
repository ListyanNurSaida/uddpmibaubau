<?php

namespace App\Http\Controllers\Collection;

use App\Actions\Collection\RecordDonation;
use App\Actions\Collection\VoidDonation;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Donor\DonorController;
use App\Http\Requests\Collection\StoreDonationRequest;
use App\Models\Donation;
use App\Models\DonationObservation;
use App\Models\DonorScreening;
use App\Models\Employee;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\Numbering\NumberGenerator;
use App\Support\Barcode\Code128;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DonationController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        Gate::authorize('donations.view');

        $records = TableQuery::fromRequest($request, sortable: ['donation_number', 'bag_number', 'started_at', 'volume_ml'], searchable: [], defaultSort: 'started_at')
            ->apply($this->filtered($request)->with(['donor:id,donor_number,name,blood_group,rhesus', 'bagType:id,name', 'collector:id,name']));

        $categories = config('donor.categories');

        return Inertia::render('donations/index', [
            'records' => $records->through(fn (Donation $donation) => [
                ...$donation->only(['id', 'donation_number', 'bag_number', 'status', 'volume_ml', 'category']),
                'category_label' => $categories[$donation->category] ?? $donation->category,
                'started_at' => $donation->started_at->toIso8601String(),
                'donor' => [...$donation->donor->only(['id', 'donor_number', 'name']), 'blood_group_label' => $donation->donor->bloodGroupLabel()],
                'bag_type' => $donation->bagType?->name,
                'collector' => $donation->collector?->name,
            ]),
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page', 'from', 'to', 'category', 'status', 'location_type']),
            'options' => DonorController::options() + [
                'statuses' => collect(config('donor.donation_statuses'))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ],
            'can' => ['export' => $request->user()->can('donations.export')],
        ]);
    }

    public function create(Request $request, DonorScreening $screening, NumberGenerator $numbers): Response|RedirectResponse
    {
        Gate::authorize('donations.create');

        if ($screening->donation()->exists()) {
            return to_route('donations.show', $screening->donation)->with('info', 'Skrining ini sudah memiliki data pengambilan darah.');
        }

        if (! $screening->isEligible()) {
            return to_route('donors.show', $screening->donor_id)->with('error', 'Pengambilan darah hanya dari skrining dengan keputusan "Layak donor".');
        }

        $donor = $screening->donor;
        $currentEmployee = $request->user()->employee;

        return Inertia::render('donations/create', [
            'screening' => [
                ...$screening->only(['id', 'category', 'location_type', 'location_name']),
                'screened_at' => $screening->screened_at->toIso8601String(),
                'category_label' => config("donor.categories.{$screening->category}"),
                'hospital' => $screening->hospital?->name,
            ],
            'donor' => [...$donor->only(['id', 'donor_number', 'name', 'gender', 'donation_count']), 'blood_group_label' => $donor->bloodGroupLabel(), 'age' => $donor->birth_date?->age],
            'bagTypes' => ReferenceItem::query()->ofType('bag-types')->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'attributes']),
            'collectors' => Employee::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'employee_number']),
            'defaultCollectorId' => $currentEmployee?->is_active ? $currentEmployee->id : null,
            'nextBagNumber' => $numbers->preview('bag'),
            'locationTypes' => DonorController::options()['location_types'],
        ]);
    }

    public function store(StoreDonationRequest $request, DonorScreening $screening, RecordDonation $recorder): RedirectResponse
    {
        $donation = $recorder->handle($screening, $request->donationData(), $request->user());

        return to_route('donations.show', $donation)->with('success', "Pengambilan darah tercatat. No. kantong {$donation->bag_number}.");
    }

    public function show(Request $request, Donation $donation): Response
    {
        Gate::authorize('donations.view');
        $donation->load(['donor', 'screening.hospital:id,name', 'bagType:id,name,attributes', 'collector:id,name,employee_number', 'recorder:id,name', 'voider:id,name', 'observations.observer:id,name']);
        $user = $request->user();
        $canReactions = $user->can('donation-reactions.view');
        $reactionNames = ReferenceItem::query()->ofType('donor-reactions')->pluck('name', 'code');

        return Inertia::render('donations/show', [
            'donation' => [
                ...$donation->only(['id', 'donation_number', 'bag_number', 'status', 'volume_ml', 'incomplete_reason', 'location_type', 'location_name', 'notes', 'void_reason']),
                'category_label' => config("donor.categories.{$donation->category}"),
                'status_label' => config("donor.donation_statuses.{$donation->status}"),
                'location_label' => config("donor.location_types.{$donation->location_type}"),
                'started_at' => $donation->started_at->toIso8601String(),
                'ended_at' => $donation->ended_at?->toIso8601String(),
                'duration_minutes' => $donation->ended_at ? (int) $donation->started_at->diffInMinutes($donation->ended_at) : null,
                'voided_at' => $donation->voided_at?->toIso8601String(),
                'voided_by' => $donation->voider?->name,
                'bag_type' => $donation->bagType?->name,
                'collector' => $donation->collector ? "{$donation->collector->name} ({$donation->collector->employee_number})" : null,
                'recorded_by' => $donation->recorder?->name,
                'hospital' => $donation->screening?->hospital?->name,
                'screening_id' => $donation->screening_id,
                'screened_at' => $donation->screening?->screened_at?->toIso8601String(),
                'bag_barcode' => Code128::dataUri($donation->bag_number, 2, 56),
                'donation_barcode' => Code128::dataUri($donation->donation_number, 2, 40),
            ],
            'donor' => [...$donation->donor->only(['id', 'donor_number', 'name', 'gender']), 'blood_group_label' => $donation->donor->bloodGroupLabel()],
            'observations' => $canReactions ? $donation->observations->map(fn (DonationObservation $observation) => [
                ...$observation->only(['id', 'has_reaction', 'other_reaction', 'actions_taken', 'follow_up', 'notes']),
                'observed_at' => $observation->observed_at->toIso8601String(),
                'reactions' => collect($observation->reactions ?? [])->map(fn (string $code) => $reactionNames[$code] ?? $code)->values(),
                'onset' => $observation->onset ? config("donor.reaction_onsets.{$observation->onset}") : null,
                'severity' => $observation->severity,
                'severity_label' => $observation->severity ? config("donor.reaction_severities.{$observation->severity}") : null,
                'outcome' => $observation->outcome ? config("donor.reaction_outcomes.{$observation->outcome}") : null,
                'observer' => $observation->observer?->name,
            ]) : null,
            'reactionOptions' => [
                'types' => ReferenceItem::query()->ofType('donor-reactions')->active()->orderBy('sort_order')->get(['code as value', 'name as label']),
                'onsets' => $this->pairs('donor.reaction_onsets'),
                'severities' => $this->pairs('donor.reaction_severities'),
                'outcomes' => $this->pairs('donor.reaction_outcomes'),
            ],
            'can' => [
                'void' => $user->can('donations.void') && ! $donation->isVoided(),
                'print' => $user->can('donations.print') && ! $donation->isVoided(),
                'observe' => $user->can('donation-reactions.create') && ! $donation->isVoided(),
                'viewReactions' => $canReactions,
                'viewScreening' => $user->can('donor-screenings.view'),
            ],
        ]);
    }

    public function void(Request $request, Donation $donation, VoidDonation $voider): RedirectResponse
    {
        Gate::authorize('donations.void');
        $validated = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], attributes: ['reason' => 'alasan pembatalan']);

        $voider->handle($donation, $validated['reason'], $request->user());

        return back()->with('success', 'Catatan pengambilan darah dibatalkan.');
    }

    /**
     * Label kantong dan tabung sampel untuk dicetak (Code 128).
     */
    public function label(Request $request, Donation $donation): Response
    {
        Gate::authorize('donations.print');
        abort_if($donation->isVoided(), 404);
        $copies = max(1, min(8, $request->integer('copies', 3)));

        $this->auditLogger->log('donations.label_printed', $donation, metadata: ['copies' => $copies]);

        return Inertia::render('donations/label', [
            'label' => [
                'bag_number' => $donation->bag_number,
                'donation_number' => $donation->donation_number,
                'collected_at' => $donation->started_at->toIso8601String(),
                'bag_type' => $donation->bagType?->name,
                'bag_barcode' => Code128::dataUri($donation->bag_number, 2, 50, false),
                'donation_barcode' => Code128::dataUri($donation->donation_number, 1, 30, false),
                'udd' => config('udd.short_name') ?: config('udd.name'),
            ],
            'donationId' => $donation->id,
            'copies' => $copies,
        ]);
    }

    /**
     * Pindai barcode: nomor kantong atau nomor donasi.
     */
    public function lookup(Request $request): RedirectResponse
    {
        Gate::authorize('donations.view');
        $code = strtoupper(trim((string) $request->query('code')));
        $donation = $code === '' ? null : Donation::query()->where('bag_number', $code)->orWhere('donation_number', $code)->first();

        return $donation
            ? to_route('donations.show', $donation)
            : to_route('donations.index', ['search' => $code])->with('error', "Kantong/donasi {$code} tidak ditemukan.");
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('donations.export');

        $query = $this->filtered($request)->with(['donor', 'bagType:id,name', 'collector:id,name'])->orderBy('started_at');
        $this->auditLogger->log('donations.exported', metadata: ['rows' => (clone $query)->count(), 'filters' => $request->only(['search', 'from', 'to', 'category', 'status', 'location_type'])]);

        $categories = config('donor.categories');
        $statuses = config('donor.donation_statuses');
        $locations = config('donor.location_types');

        return response()->streamDownload(function () use ($query, $categories, $statuses, $locations): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['No. Donasi', 'No. Kantong', 'Waktu Mulai', 'Waktu Selesai', 'No. Pendonor', 'Nama Pendonor', 'Gol. Darah', 'Kategori', 'Jenis Kantong', 'Volume (ml)', 'Lokasi', 'Nama Lokasi', 'Petugas', 'Status'], ';');

            $query->chunk(500, function ($donations) use ($handle, $categories, $statuses, $locations): void {
                foreach ($donations as $donation) {
                    fputcsv($handle, [
                        $donation->donation_number, $donation->bag_number, $donation->started_at->format('d/m/Y H:i'), $donation->ended_at?->format('d/m/Y H:i'),
                        $donation->donor->donor_number, $donation->donor->name, $donation->donor->bloodGroupLabel(), $categories[$donation->category] ?? '',
                        $donation->bagType?->name, $donation->volume_ml, $locations[$donation->location_type] ?? '', $donation->location_name,
                        $donation->collector?->name, $statuses[$donation->status] ?? '',
                    ], ';');
                }
            });

            fclose($handle);
        }, 'pengambilan-darah-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<Donation>
     */
    protected function filtered(Request $request): Builder
    {
        $search = strtoupper(trim((string) $request->query('search')));

        return Donation::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('donation_number', $search)
                ->orWhere('bag_number', $search)
                ->orWhereHas('donor', fn (Builder $donor) => $donor->search($search))))
            ->when($request->date('from'), fn (Builder $query, $from) => $query->where('started_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn (Builder $query, $to) => $query->where('started_at', '<=', $to->endOfDay()))
            ->when($request->filled('category'), fn (Builder $query) => $query->where('category', $request->string('category')))
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->string('status')))
            ->when($request->filled('location_type'), fn (Builder $query) => $query->where('location_type', $request->string('location_type')));
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function pairs(string $key): array
    {
        return collect(config($key))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();
    }
}
