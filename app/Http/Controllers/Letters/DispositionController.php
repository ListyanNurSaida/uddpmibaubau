<?php

namespace App\Http\Controllers\Letters;

use App\Actions\Letters\IncomingLetterWorkflow;
use App\Http\Controllers\Controller;
use App\Models\LetterDisposition;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Disposisi Saya: semua pegawai dapat melihat dan menindaklanjuti disposisi
 * yang ditujukan kepadanya (tanpa permission tambahan).
 */
class DispositionController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = in_array($request->input('tab'), ['open', 'done', 'sent'], true) ? $request->input('tab') : 'open';
        $user = $request->user();

        $query = LetterDisposition::query()
            ->with(['letter:id,agenda_number,subject,sender,confidentiality', 'from:id,name', 'to:id,name'])
            ->when($tab === 'sent', fn (Builder $q) => $q->where('from_user_id', $user->id), fn (Builder $q) => $q->where('to_user_id', $user->id))
            ->when($tab === 'open', fn (Builder $q) => $q->where('status', '!=', 'done'))
            ->when($tab === 'done', fn (Builder $q) => $q->where('status', 'done'));

        $records = TableQuery::fromRequest($request, sortable: ['due_date', 'created_at'], searchable: [], defaultSort: $tab === 'open' ? 'due_date' : 'created_at', defaultDirection: $tab === 'open' ? 'asc' : 'desc')->apply($query);

        return Inertia::render('letters/dispositions', [
            'records' => $records->through(fn (LetterDisposition $disposition) => [
                ...IncomingLetterController::disposition($disposition),
                'letter_id' => $disposition->incoming_letter_id,
                'agenda_number' => $disposition->letter->agenda_number,
                'subject' => $disposition->letter->subject,
                'sender' => $disposition->letter->sender,
            ]),
            'tab' => $tab,
            'counts' => [
                'open' => LetterDisposition::query()->where('to_user_id', $user->id)->where('status', '!=', 'done')->count(),
                'overdue' => LetterDisposition::query()->where('to_user_id', $user->id)->where('status', '!=', 'done')->whereDate('due_date', '<', today())->count(),
            ],
            'query' => $request->only(['tab', 'sort', 'direction', 'per_page', 'page']),
            'statuses' => config('letters.disposition_statuses'),
        ]);
    }

    public function respond(Request $request, LetterDisposition $disposition, IncomingLetterWorkflow $workflow): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin() || $disposition->to_user_id === $request->user()->id, 404);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['in_progress', 'done'])],
            'response' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['response' => 'catatan tindak lanjut']);

        $workflow->respond($disposition, $validated['status'], $validated['response'] ?? null, $request->user());

        return back()->with('success', $validated['status'] === 'done' ? 'Disposisi diselesaikan.' : 'Status disposisi diperbarui.');
    }
}
