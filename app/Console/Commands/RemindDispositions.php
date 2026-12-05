<?php

namespace App\Console\Commands;

use App\Models\LetterDisposition;
use App\Services\Notifications\DispositionNotification;
use Illuminate\Console\Command;

/**
 * Pengingat disposisi yang mendekati/melewati tenggat (sekali per hari per disposisi).
 */
class RemindDispositions extends Command
{
    protected $signature = 'letters:remind-dispositions';

    protected $description = 'Kirim pengingat disposisi surat yang mendekati atau melewati tenggat';

    public function handle(): int
    {
        $horizon = today()->addDays(max(0, (int) config('udd.letters.reminder_days', 1)));
        $count = 0;

        LetterDisposition::query()
            ->with(['letter:id,agenda_number,status', 'to'])
            ->where('status', '!=', 'done')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $horizon)
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhereDate('last_reminded_at', '<', today()))
            ->whereHas('letter', fn ($q) => $q->whereNotIn('status', ['completed', 'archived']))
            ->chunkById(200, function ($dispositions) use (&$count): void {
                foreach ($dispositions as $disposition) {
                    $kind = $disposition->due_date->lt(today()) ? 'overdue' : 'reminder';
                    $disposition->to?->notify(new DispositionNotification($disposition->id, $disposition->letter->agenda_number, $disposition->due_date->toDateString(), $kind));
                    $disposition->forceFill(['last_reminded_at' => now()])->save();
                    $count++;
                }
            });

        $this->components->info("Pengingat dikirim: {$count}.");

        return self::SUCCESS;
    }
}
