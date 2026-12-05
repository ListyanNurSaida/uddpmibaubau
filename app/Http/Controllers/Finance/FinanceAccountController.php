<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengelolaan master akun kas tunai & rekening bank UDD.
 */
class FinanceAccountController extends Controller
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function index(Request $request): Response
    {
        Gate::authorize('finance-accounts.view');

        $accounts = FinanceAccount::query()
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get()
            ->map(fn (FinanceAccount $acc) => [
                'id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'type' => $acc->type,
                'type_label' => config("finance.account_types.{$acc->type}", $acc->type),
                'bank_name' => $acc->bank_name,
                'account_number' => $acc->account_number,
                'opening_balance' => $acc->opening_balance,
                'current_balance' => $acc->current_balance,
                'is_active' => $acc->is_active,
                'notes' => $acc->notes,
            ]);

        return Inertia::render('finance/accounts', [
            'accounts' => $accounts,
            'can' => [
                'create' => $request->user()->can('finance-accounts.create'),
                'update' => $request->user()->can('finance-accounts.update'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('finance-accounts.create');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('finance_accounts', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['cash', 'bank'])],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'opening_balance' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $opening = (int) $validated['opening_balance'];
        $account = FinanceAccount::query()->create([
            ...$validated,
            'code' => strtoupper(trim($validated['code'])),
            'current_balance' => $opening,
            'is_active' => true,
        ]);

        $this->auditLogger->log('finance.account_created', $account, newValues: [
            'code' => $account->code,
            'name' => $account->name,
            'opening_balance' => $opening,
        ]);

        return back()->with('success', "Akun {$account->code} ditambahkan.");
    }

    public function update(Request $request, FinanceAccount $account): RedirectResponse
    {
        Gate::authorize('finance-accounts.update');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['cash', 'bank'])],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $before = $account->only(['name', 'type', 'is_active']);
        $account->update($validated);
        $this->auditLogger->log('finance.account_updated', $account, oldValues: $before, newValues: $account->only(['name', 'type', 'is_active']));

        return back()->with('success', "Akun {$account->code} diperbarui.");
    }
}
