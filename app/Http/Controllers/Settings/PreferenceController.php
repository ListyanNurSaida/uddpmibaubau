<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Preferensi tampilan pribadi pengguna.
 */
class PreferenceController extends Controller
{
    public function updateTable(Request $request): RedirectResponse
    {
        $settings = TableQuery::settings();

        $validated = $request->validate([
            'table_per_page' => ['nullable', 'integer', Rule::in($settings['options'])],
        ], attributes: ['table_per_page' => 'jumlah baris bawaan']);

        $user = $request->user();
        $user->forceFill(['preferences' => [...($user->preferences ?? []), 'table_per_page' => $validated['table_per_page'] ?? null]])->save();

        return back()->with('success', 'Preferensi tabel disimpan.');
    }
}
