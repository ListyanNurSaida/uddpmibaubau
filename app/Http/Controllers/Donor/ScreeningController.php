<?php

namespace App\Http\Controllers\Donor;

use App\Actions\Donor\RecordScreening;
use App\Http\Controllers\Controller;
use App\Http\Requests\Donor\StoreScreeningRequest;
use App\Models\Donor;
use App\Models\DonorScreening;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use App\Models\ScreeningItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ScreeningController extends Controller
{
    public function create(Donor $donor, RecordScreening $recorder): Response
    {
        Gate::authorize('donor-screenings.create');
        abort_if($donor->isMerged(), 404);

        $last = $donor->screenings()->latest('screened_at')->first();

        return Inertia::render('donors/screening', [
            'donor' => [
                ...$donor->only(['id', 'donor_number', 'name', 'gender', 'default_category', 'donation_count', 'eligibility_status']),
                'age' => $donor->birth_date?->age,
                'blood_group_label' => $donor->bloodGroupLabel(),
                'deferred_until' => $donor->deferred_until?->toDateString(),
                'last_donation_at' => $donor->last_donation_at?->toIso8601String(),
                'days_since_last_donation' => $donor->last_donation_at ? (int) $donor->last_donation_at->startOfDay()->diffInDays(today()) : null,
                'last_decision_reason' => $last?->decision_reason,
            ],
            'activeDeferral' => $recorder->hasActiveDeferral($donor),
            'items' => ScreeningItem::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (ScreeningItem $item) => [
                    ...$item->only(['id', 'code', 'section', 'label', 'help_text', 'answer_type', 'options', 'unit', 'attention_answer', 'is_required', 'sop_reference']),
                    'attention_below' => $item->attention_below !== null ? (float) $item->attention_below : null,
                    'attention_above' => $item->attention_above !== null ? (float) $item->attention_above : null,
                ]),
            'sections' => config('donor.screening_sections'),
            'hospitals' => Hospital::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'deferralReasons' => ReferenceItem::query()->ofType('deferral-reasons')->active()->orderBy('sort_order')->orderBy('name')->get(['code', 'name', 'attributes']),
            'options' => DonorController::options() + [
                'decisions' => collect(config('donor.decisions'))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ],
        ]);
    }

    public function store(StoreScreeningRequest $request, Donor $donor, RecordScreening $recorder): RedirectResponse
    {
        abort_if($donor->isMerged(), 404);

        $screening = $recorder->handle($donor, $request->validated(), $request->user());

        if ($screening->isEligible() && $request->user()->can('donations.create')) {
            return to_route('donations.create', $screening)->with('success', 'Skrining disimpan: layak donor. Lanjutkan pengambilan darah.');
        }

        return to_route('donors.show', $donor)->with('success', 'Hasil skrining disimpan.');
    }

    public function show(DonorScreening $screening): Response
    {
        Gate::authorize('donor-screenings.view');
        $screening->load(['donor', 'screener:id,name', 'hospital:id,name', 'donation:id,screening_id,donation_number']);

        return Inertia::render('donors/screening-show', [
            'screening' => [
                ...$screening->only(['id', 'category', 'replacement_reference', 'location_type', 'location_name', 'answers', 'attention_count', 'decision', 'deferral_reason_code', 'decision_reason', 'follow_up', 'deferral_acknowledged']),
                'screened_at' => $screening->screened_at->toIso8601String(),
                'deferred_until' => $screening->deferred_until?->toDateString(),
                'hospital' => $screening->hospital?->name,
                'screener' => $screening->screener?->name,
                'donation' => $screening->donation?->only(['id', 'donation_number']),
                'deferral_reason' => $screening->deferral_reason_code ? ReferenceItem::query()->ofType('deferral-reasons')->where('code', $screening->deferral_reason_code)->value('name') : null,
            ],
            'donor' => $screening->donor->only(['id', 'donor_number', 'name']),
            'labels' => [
                'categories' => config('donor.categories'),
                'decisions' => config('donor.decisions'),
                'locations' => config('donor.location_types'),
                'sections' => config('donor.screening_sections'),
            ],
        ]);
    }
}
