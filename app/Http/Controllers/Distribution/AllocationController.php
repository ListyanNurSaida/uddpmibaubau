<?php

namespace App\Http\Controllers\Distribution;

use App\Actions\Distribution\AllocateComponent;
use App\Http\Controllers\Controller;
use App\Models\BloodComponent;
use App\Models\BloodRequestAllocation;
use App\Models\BloodRequestItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AllocationController extends Controller
{
    public function store(Request $request, BloodRequestItem $item, AllocateComponent $allocator): RedirectResponse
    {
        Gate::authorize('blood-dispatch.create');
        $validated = $request->validate([
            'blood_component_id' => ['required', 'integer', 'exists:blood_components,id'],
            'compatibility' => ['required', Rule::in(array_keys(config('stock.compatibility_results')))],
            'compatibility_method' => ['nullable', 'required_if:compatibility,compatible', 'string', 'max:100'],
            'compatibility_note' => ['nullable', 'string', 'max:255'],
            'group_override_reason' => ['nullable', 'string', 'max:500'],
            'fefo_override_reason' => ['nullable', 'string', 'max:500'],
        ], attributes: ['blood_component_id' => 'kantong', 'compatibility' => 'hasil uji kompatibilitas', 'compatibility_method' => 'metode uji']);

        $allocation = $allocator->handle($item, BloodComponent::query()->findOrFail($validated['blood_component_id']), $validated, $request->user());

        return back()->with('success', "Kantong {$allocation->component->component_number} dialokasikan.");
    }

    public function destroy(Request $request, BloodRequestAllocation $allocation, AllocateComponent $allocator): RedirectResponse
    {
        Gate::authorize('blood-dispatch.create');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], attributes: ['reason' => 'alasan'])['reason'];
        $allocator->cancel($allocation, $reason, $request->user());

        return back()->with('success', 'Alokasi dibatalkan; kantong kembali tersedia.');
    }
}
