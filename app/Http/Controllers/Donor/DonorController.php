<?php

namespace App\Http\Controllers\Donor;

use App\Actions\Donor\RecordScreening;
use App\Actions\Donor\RegisterDonor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Donor\DonorRequest;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\ReferenceItem;
use App\Services\Audit\AuditLogger;
use App\Services\Donor\DuplicateDetector;
use App\Services\Reporting\TabularExporter;
use App\Support\Barcode\Code128;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DonorController extends Controller
{
    public function __construct(
        protected DuplicateDetector $duplicates,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('donors.view');

        $records = TableQuery::fromRequest($request, sortable: ['donor_number', 'name', 'last_donation_at', 'donation_count', 'created_at'], searchable: [], defaultSort: 'created_at')
            ->apply($this->filtered($request));

        return Inertia::render('donors/index', [
            'records' => $records->through(fn (Donor $donor) => $this->listItem($donor)),
            'query' => $request->only(['search', 'sort', 'direction', 'per_page', 'page', 'blood_group', 'rhesus', 'category', 'eligibility', 'status', 'donated_from', 'donated_to']),
            'options' => $this->options(),
            'can' => [
                'create' => $request->user()->can('donors.create'),
                'export' => $request->user()->can('donors.export'),
                'merge' => $request->user()->can('donors.merge'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('donors.create');

        return Inertia::render('donors/form', ['donor' => null, 'options' => $this->options()]);
    }

    public function store(DonorRequest $request, RegisterDonor $register): RedirectResponse
    {
        $this->guardDuplicates($request);

        $donor = $register->handle($request->donorData(), $request->user(), $request->boolean('confirm_not_duplicate'));

        return to_route('donors.show', $donor)->with('success', "Pendonor {$donor->donor_number} terdaftar.");
    }

    public function show(Request $request, Donor $donor): Response|RedirectResponse
    {
        Gate::authorize('donors.view');

        if ($donor->isMerged()) {
            return to_route('donors.show', $donor->merged_into_id)->with('info', "Data {$donor->donor_number} telah digabung ke data ini.");
        }

        $user = $request->user();
        $canHealth = $user->can('donor-screenings.view');
        $canReactions = $user->can('donation-reactions.view');
        $categories = config('donor.categories');
        $decisions = config('donor.decisions');

        $screenings = $donor->screenings()->with(['screener:id,name', 'hospital:id,name', 'donation:id,screening_id,donation_number'])->latest('screened_at')->latest('id')->get();
        $donations = $donor->donations()->with(['bagType:id,name', 'collector:id,name'])->withCount(['observations as reaction_count' => fn (Builder $query) => $query->where('has_reaction', true)])->latest('started_at')->get();

        return Inertia::render('donors/show', [
            'donor' => [
                ...$donor->only(['id', 'donor_number', 'name', 'gender', 'birth_place', 'blood_group', 'rhesus', 'blood_group_confirmed', 'email', 'address', 'city', 'occupation', 'default_category', 'contact_consent', 'notes', 'is_active', 'donation_count']),
                'identity_type' => $donor->identity_type,
                'identity_number' => $user->can('donors.update') ? $donor->identity_number : $donor->maskedIdentity(),
                'phone' => $donor->phone,
                'birth_date' => $donor->birth_date?->toDateString(),
                'age' => $donor->birth_date?->age,
                'blood_group_label' => $donor->bloodGroupLabel(),
                'eligibility' => $donor->currentEligibility(),
                'deferred_until' => $donor->deferred_until?->toDateString(),
                'last_donation_at' => $donor->last_donation_at?->toIso8601String(),
                'last_screened_at' => $donor->last_screened_at?->toIso8601String(),
                'created_at' => $donor->created_at?->toIso8601String(),
                'barcode' => Code128::dataUri($donor->donor_number, 2, 48),
            ],
            'screenings' => $screenings->map(fn (DonorScreening $screening) => [
                'id' => $screening->id,
                'screened_at' => $screening->screened_at->toIso8601String(),
                'category' => $categories[$screening->category] ?? $screening->category,
                'decision' => $screening->decision,
                'decision_label' => $decisions[$screening->decision] ?? $screening->decision,
                'deferred_until' => $screening->deferred_until?->toDateString(),
                'hospital' => $screening->hospital?->name,
                'location' => $this->locationLabel($screening->location_type, $screening->location_name),
                'screener' => $screening->screener?->name,
                'donation' => $screening->donation?->only(['id', 'donation_number']),
                // Data kesehatan hanya untuk petugas berwenang.
                'attention_count' => $canHealth ? $screening->attention_count : null,
                'decision_reason' => $canHealth ? $screening->decision_reason : null,
                'follow_up' => $canHealth ? $screening->follow_up : null,
                'answers' => $canHealth ? $screening->answers : null,
                'can_collect' => $screening->isEligible() && $screening->donation === null && $this->screeningStillValid($screening),
            ]),
            'donations' => $donations->map(fn (Donation $donation) => [
                ...$donation->only(['id', 'donation_number', 'bag_number', 'status', 'volume_ml']),
                'category' => $categories[$donation->category] ?? $donation->category,
                'started_at' => $donation->started_at->toIso8601String(),
                'bag_type' => $donation->bagType?->name,
                'collector' => $donation->collector?->name,
                'location' => $this->locationLabel($donation->location_type, $donation->location_name),
                'reaction_count' => $canReactions ? $donation->reaction_count : null,
            ]),
            'activeDeferral' => app(RecordScreening::class)->hasActiveDeferral($donor),
            'duplicates' => $user->can('donors.merge')
                ? $this->duplicates->candidates($donor->only(['name', 'phone', 'identity_number']) + ['birth_date' => $donor->birth_date?->toDateString()], $donor)
                    ->map(fn (array $candidate) => ['id' => $candidate['donor']->id, 'donor_number' => $candidate['donor']->donor_number, 'name' => $candidate['donor']->name, 'reasons' => $candidate['reasons']])
                : [],
            'options' => $this->options(),
            'can' => [
                'update' => $user->can('donors.update'),
                'delete' => $user->can('donors.delete') && $screenings->isEmpty(),
                'merge' => $user->can('donors.merge'),
                'screen' => $user->can('donor-screenings.create') && $donor->is_active,
                'collect' => $user->can('donations.create'),
                'viewHealth' => $canHealth,
                'viewDonations' => $user->can('donations.view'),
            ],
        ]);
    }

    public function edit(Donor $donor): Response
    {
        Gate::authorize('donors.update');
        abort_if($donor->isMerged(), 404);

        return Inertia::render('donors/form', [
            'donor' => [
                ...$donor->only(['id', 'donor_number', 'identity_type', 'identity_number', 'name', 'gender', 'birth_place', 'blood_group', 'rhesus', 'phone', 'email', 'address', 'city', 'occupation', 'default_category', 'contact_consent', 'notes', 'is_active']),
                'birth_date' => $donor->birth_date?->toDateString(),
                'blood_group_confirmed' => $donor->blood_group_confirmed,
            ],
            'options' => $this->options(),
        ]);
    }

    public function update(DonorRequest $request, Donor $donor): RedirectResponse
    {
        abort_if($donor->isMerged(), 404);
        $data = $request->donorData();

        if ($donor->blood_group_confirmed) {
            // Golongan darah terkonfirmasi laboratorium hanya diubah melalui modul laboratorium.
            unset($data['blood_group'], $data['rhesus']);
        }

        $donor->update($data);

        if ($donor->wasChanged()) {
            $this->auditLogger->logModelChange('donors.updated', $donor);
        }

        return to_route('donors.show', $donor)->with('success', 'Data pendonor diperbarui.');
    }

    public function destroy(Donor $donor): RedirectResponse
    {
        Gate::authorize('donors.delete');

        if ($donor->screenings()->exists() || $donor->donations()->exists()) {
            return back()->with('error', 'Pendonor yang sudah memiliki riwayat skrining/donasi tidak dapat dihapus. Nonaktifkan data tersebut.');
        }

        $donor->delete();
        $this->auditLogger->log('donors.deleted', $donor, oldValues: $donor->only(['donor_number', 'name']));

        return to_route('donors.index')->with('success', 'Data pendonor diarsipkan.');
    }

    /**
     * Pemeriksaan duplikat untuk formulir (dipanggil saat mengetik).
     */
    public function checkDuplicates(Request $request): JsonResponse
    {
        Gate::authorize('donors.create');

        $except = $request->integer('except') ? Donor::query()->find($request->integer('except')) : null;

        return response()->json([
            'candidates' => $this->duplicates->candidates($request->only(['name', 'birth_date', 'phone', 'identity_number']), $except, 5)
                ->map(fn (array $candidate) => [
                    'id' => $candidate['donor']->id,
                    'donor_number' => $candidate['donor']->donor_number,
                    'name' => $candidate['donor']->name,
                    'birth_date' => $candidate['donor']->birth_date?->toDateString(),
                    'reasons' => $candidate['reasons'],
                ]),
        ]);
    }

    /**
     * Pindai kartu/nomor pendonor.
     */
    public function lookup(Request $request): RedirectResponse
    {
        Gate::authorize('donors.view');
        $code = strtoupper(trim((string) $request->query('code')));
        $donor = $code === '' ? null : Donor::query()->where('donor_number', $code)->first();

        return $donor
            ? to_route('donors.show', $donor)
            : to_route('donors.index', ['search' => $code])->with('error', "Nomor pendonor {$code} tidak ditemukan.");
    }

    public function export(Request $request, TabularExporter $exporter): HttpResponse|StreamedResponse
    {
        Gate::authorize('donors.export');

        $query = $this->filtered($request)->orderBy('name');
        $count = (clone $query)->count();
        $format = $exporter->resolveFormat($request, 'csv');

        $this->auditLogger->log('donors.exported', metadata: ['format' => $format, 'rows' => $count, 'filters' => $request->only(['search', 'blood_group', 'rhesus', 'category', 'eligibility', 'status', 'donated_from', 'donated_to'])]);

        $categories = config('donor.categories');
        $eligibility = config('donor.eligibility') + ['deferral_ended' => 'Penangguhan berakhir'];

        if ($format !== 'csv') {
            $rows = $query->get()->map(fn (Donor $donor) => [
                $donor->donor_number, $donor->name, $donor->gender, $donor->birth_date?->format('d/m/Y'), $donor->bloodGroupLabel(),
                $donor->phone, $donor->city, $categories[$donor->default_category] ?? '', $eligibility[$donor->currentEligibility()] ?? '',
                $donor->donation_count, $donor->last_donation_at?->format('d/m/Y'), $donor->contact_consent ? 'Ya' : 'Tidak', $donor->is_active ? 'Ya' : 'Tidak',
            ]);

            return $exporter->stream(
                format: $format,
                filenameBase: 'pendonor',
                title: 'Daftar Pendonor UDD',
                headers: ['No. Pendonor', 'Nama', 'JK', 'Tanggal Lahir', 'Gol. Darah', 'Telepon', 'Kota', 'Kategori', 'Status Kelayakan', 'Jumlah Donasi', 'Donasi Terakhir', 'Bersedia Dihubungi', 'Aktif'],
                rows: $rows,
            );
        }

        return response()->streamDownload(function () use ($query, $categories, $eligibility): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['No. Pendonor', 'Nama', 'JK', 'Tanggal Lahir', 'Gol. Darah', 'Telepon', 'Kota', 'Kategori', 'Status Kelayakan', 'Jumlah Donasi', 'Donasi Terakhir', 'Bersedia Dihubungi', 'Aktif'], ';');

            $query->chunk(500, function ($donors) use ($handle, $categories, $eligibility): void {
                foreach ($donors as $donor) {
                    fputcsv($handle, [
                        $donor->donor_number, $donor->name, $donor->gender, $donor->birth_date?->format('d/m/Y'), $donor->bloodGroupLabel(),
                        $donor->phone, $donor->city, $categories[$donor->default_category] ?? '', $eligibility[$donor->currentEligibility()] ?? '',
                        $donor->donation_count, $donor->last_donation_at?->format('d/m/Y'), $donor->contact_consent ? 'Ya' : 'Tidak', $donor->is_active ? 'Ya' : 'Tidak',
                    ], ';');
                }
            });

            fclose($handle);
        }, 'pendonor-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<Donor>
     */
    protected function filtered(Request $request): Builder
    {
        return Donor::query()
            ->search($request->string('search')->toString())
            ->when($request->filled('blood_group'), fn (Builder $query) => $query->where('blood_group', $request->string('blood_group')))
            ->when($request->filled('rhesus'), fn (Builder $query) => $query->where('rhesus', $request->string('rhesus')))
            ->when($request->filled('category'), fn (Builder $query) => $query->where('default_category', $request->string('category')))
            ->when($request->input('eligibility') === 'deferral_ended', fn (Builder $query) => $query->where('eligibility_status', 'temporarily_deferred')->whereDate('deferred_until', '<', today()))
            ->when($request->input('eligibility') === 'temporarily_deferred', fn (Builder $query) => $query->where('eligibility_status', 'temporarily_deferred')->where(fn (Builder $inner) => $inner->whereNull('deferred_until')->orWhereDate('deferred_until', '>=', today())))
            ->when(in_array($request->input('eligibility'), ['unknown', 'eligible', 'permanently_deferred'], true), fn (Builder $query) => $query->where('eligibility_status', $request->input('eligibility')))
            ->when($request->input('status') === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when($request->filled('donated_from') || $request->filled('donated_to'), fn (Builder $query) => $query->whereHas('donations', fn (Builder $donations) => $donations
                ->where('status', 'completed')
                ->when($request->date('donated_from'), fn (Builder $inner, $from) => $inner->where('started_at', '>=', $from->startOfDay()))
                ->when($request->date('donated_to'), fn (Builder $inner, $to) => $inner->where('started_at', '<=', $to->endOfDay()))));
    }

    /**
     * @return array<string, mixed>
     */
    protected function listItem(Donor $donor): array
    {
        return [
            ...$donor->only(['id', 'donor_number', 'name', 'gender', 'phone', 'city', 'default_category', 'donation_count', 'is_active']),
            'identity' => $donor->maskedIdentity(),
            'birth_date' => $donor->birth_date?->toDateString(),
            'age' => $donor->birth_date?->age,
            'blood_group_label' => $donor->bloodGroupLabel(),
            'eligibility' => $donor->currentEligibility(),
            'deferred_until' => $donor->deferred_until?->toDateString(),
            'last_donation_at' => $donor->last_donation_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        $pairs = fn (array $items) => collect($items)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values();

        return [
            'blood_groups' => ReferenceItem::query()->ofType('blood-groups')->active()->orderBy('sort_order')->get(['code as value', 'name as label']),
            'rhesus' => ReferenceItem::query()->ofType('rhesus')->active()->orderBy('sort_order')->get(['code as value', 'name as label']),
            'categories' => $pairs(config('donor.categories')),
            'identity_types' => $pairs(config('donor.identity_types')),
            'eligibility' => $pairs(config('donor.eligibility') + ['deferral_ended' => 'Penangguhan berakhir (perlu skrining ulang)']),
            'location_types' => $pairs(config('donor.location_types')),
        ];
    }

    protected function guardDuplicates(DonorRequest $request): void
    {
        if ($request->boolean('confirm_not_duplicate')) {
            return;
        }

        $candidates = $this->duplicates->candidates($request->only(['name', 'birth_date', 'phone', 'identity_number']));

        if ($candidates->isNotEmpty()) {
            throw ValidationException::withMessages([
                'confirm_not_duplicate' => 'Ditemukan '.$candidates->count().' data yang mirip ('.$candidates->map(fn ($candidate) => $candidate['donor']->donor_number)->implode(', ').'). Periksa lebih dulu; centang konfirmasi bila memang orang yang berbeda.',
            ]);
        }
    }

    protected function locationLabel(string $type, ?string $name): string
    {
        $label = config("donor.location_types.{$type}", $type);

        return $name ? "{$label} — {$name}" : $label;
    }

    protected function screeningStillValid(DonorScreening $screening): bool
    {
        return ! $screening->screened_at->copy()->startOfDay()->addDays((int) config('donor.screening_valid_days', 0))->endOfDay()->isPast();
    }
}
