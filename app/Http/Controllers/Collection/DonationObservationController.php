<?php

namespace App\Http\Controllers\Collection;

use App\Actions\Collection\RecordObservation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collection\StoreObservationRequest;
use App\Models\Donation;
use Illuminate\Http\RedirectResponse;

class DonationObservationController extends Controller
{
    public function store(StoreObservationRequest $request, Donation $donation, RecordObservation $recorder): RedirectResponse
    {
        $recorder->handle($donation, $request->validated(), $request->user());

        return back()->with('success', 'Observasi pascadonor disimpan.');
    }
}
