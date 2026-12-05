<?php

namespace App\Http\Controllers\Donor;

use App\Actions\Donor\MergeDonors;
use App\Http\Controllers\Controller;
use App\Models\Donor;
use App\Services\Donor\DuplicateDetector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tinjauan kemungkinan duplikat dan penggabungan data pendonor.
 */
class DonorMergeController extends Controller
{
    public function index(DuplicateDetector $duplicates): Response
    {
        Gate::authorize('donors.merge');

        return Inertia::render('donors/duplicates', [
            'groups' => $duplicates->groups()->map(fn (array $group) => [
                'key' => $group['key'],
                'reason' => $group['reason'],
                'donors' => $group['donors']->map(fn (Donor $donor) => $this->summary($donor))->values(),
            ]),
        ]);
    }

    public function create(Request $request, Donor $donor): Response
    {
        Gate::authorize('donors.merge');
        abort_if($donor->isMerged(), 404);

        $secondary = $request->integer('with') ? Donor::query()->whereNull('merged_into_id')->find($request->integer('with')) : null;
        $search = trim((string) $request->query('search'));

        return Inertia::render('donors/merge', [
            'primary' => $this->summary($donor),
            'secondary' => $secondary && ! $secondary->is($donor) ? $this->summary($secondary) : null,
            'results' => $search === '' ? [] : Donor::query()->search($search)->whereNull('merged_into_id')->whereKeyNot($donor->id)->limit(10)->get()->map(fn (Donor $item) => $this->summary($item)),
            'search' => $search,
            'fields' => collect(Donor::MERGEABLE)->map(fn (string $field) => ['key' => $field, 'label' => $this->fieldLabel($field)]),
        ]);
    }

    public function store(Request $request, Donor $donor, MergeDonors $merge): RedirectResponse
    {
        Gate::authorize('donors.merge');

        $validated = $request->validate([
            'secondary_id' => ['required', 'integer', Rule::exists('donors', 'id')->whereNull('deleted_at')],
            'fields' => ['array'],
            'fields.*' => [Rule::in(Donor::MERGEABLE)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ], attributes: ['secondary_id' => 'data yang digabung', 'reason' => 'alasan penggabungan']);

        $primary = $merge->handle($donor, Donor::query()->findOrFail($validated['secondary_id']), array_values($validated['fields'] ?? []), $validated['reason'], $request->user());

        return to_route('donors.show', $primary)->with('success', 'Data pendonor berhasil digabung.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary(Donor $donor): array
    {
        return [
            ...$donor->only(['id', 'donor_number', 'name', 'gender', 'identity_type', 'birth_place', 'blood_group', 'rhesus', 'phone', 'email', 'address', 'city', 'occupation', 'donation_count']),
            'identity_number' => $donor->identity_number,
            'birth_date' => $donor->birth_date?->toDateString(),
            'blood_group_label' => $donor->bloodGroupLabel(),
            'screening_count' => $donor->screenings()->count(),
            'last_donation_at' => $donor->last_donation_at?->toIso8601String(),
            'created_at' => $donor->created_at?->toIso8601String(),
        ];
    }

    protected function fieldLabel(string $field): string
    {
        return [
            'identity_type' => 'Jenis identitas', 'identity_number' => 'Nomor identitas', 'birth_place' => 'Tempat lahir', 'birth_date' => 'Tanggal lahir',
            'blood_group' => 'Golongan darah', 'rhesus' => 'Rhesus', 'phone' => 'Telepon', 'email' => 'Email', 'address' => 'Alamat', 'city' => 'Kota',
            'occupation' => 'Pekerjaan',
        ][$field] ?? $field;
    }
}
