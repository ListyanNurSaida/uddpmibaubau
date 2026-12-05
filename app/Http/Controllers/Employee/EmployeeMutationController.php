<?php

namespace App\Http\Controllers\Employee;

use App\Actions\Employee\RecordEmployeeMutation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\StoreEmployeeMutationRequest;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;

class EmployeeMutationController extends Controller
{
    public function store(StoreEmployeeMutationRequest $request, Employee $employee, RecordEmployeeMutation $recordMutation): RedirectResponse
    {
        $recordMutation->handle($request->user(), $employee, $request->validated());

        return back()->with('success', 'Mutasi berhasil dicatat.');
    }
}
