<?php

namespace App\Services\Donor;

use App\Models\Donor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Mencari kemungkinan data pendonor ganda. Hasilnya hanya saran untuk
 * ditinjau petugas; penggabungan selalu dilakukan manual dengan alasan.
 */
class DuplicateDetector
{
    /**
     * @param  array<string, mixed>  $data  name, birth_date, phone, identity_type, identity_number
     * @return Collection<int, array{donor: Donor, reasons: list<string>, score: int}>
     */
    public function candidates(array $data, ?Donor $except = null, int $limit = 10): Collection
    {
        $identity = $this->identity($data);
        $phone = Donor::normalizePhone($data['phone'] ?? null);
        $name = Donor::normalizeName($data['name'] ?? null);
        $birthDate = $data['birth_date'] ?? null;

        if ($identity === null && $phone === null && ($name === '' || $birthDate === null)) {
            return collect();
        }

        $donors = Donor::query()
            ->whereNull('merged_into_id')
            ->when($except, fn (Builder $query) => $query->whereKeyNot($except->getKey()))
            ->where(function (Builder $query) use ($identity, $phone, $name, $birthDate): void {
                if ($identity !== null) {
                    $query->orWhere('identity_number', $identity);
                }

                if ($phone !== null && strlen($phone) >= 8) {
                    $query->orWhere('phone_normalized', $phone);
                }

                if ($name !== '' && $birthDate !== null) {
                    $query->orWhere(fn (Builder $inner) => $inner->where('name_normalized', $name)->whereDate('birth_date', $birthDate));
                }
            })
            ->limit(50)
            ->get();

        return $donors
            ->map(function (Donor $donor) use ($identity, $phone, $name, $birthDate): array {
                $reasons = [];
                $score = 0;

                if ($identity !== null && $donor->identity_number === $identity) {
                    $reasons[] = 'Nomor identitas sama';
                    $score += 100;
                }

                if ($name !== '' && $birthDate !== null && $donor->name_normalized === $name && $donor->birth_date?->toDateString() === (string) $birthDate) {
                    $reasons[] = 'Nama dan tanggal lahir sama';
                    $score += 60;
                }

                if ($phone !== null && $donor->phone_normalized === $phone) {
                    $reasons[] = 'Nomor telepon sama';
                    $score += 30;
                }

                return ['donor' => $donor, 'reasons' => $reasons, 'score' => $score];
            })
            ->filter(fn (array $candidate) => $candidate['score'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    /**
     * Pasangan kemungkinan duplikat di seluruh data (untuk halaman tinjauan).
     *
     * @return Collection<int, array{key: string, reason: string, donors: Collection<int, Donor>}>
     */
    public function groups(int $limit = 50): Collection
    {
        $active = fn (Builder $query) => $query->whereNull('merged_into_id')->whereNull('deleted_at');

        $byPhone = Donor::query()->tap($active)->whereNotNull('phone_normalized')
            ->select('phone_normalized')->groupBy('phone_normalized')->havingRaw('count(*) > 1')->limit($limit)->pluck('phone_normalized')
            ->map(fn (string $phone) => ['key' => "phone:{$phone}", 'reason' => 'Nomor telepon sama', 'donors' => Donor::query()->tap($active)->where('phone_normalized', $phone)->get()]);

        $byNameBirth = Donor::query()->tap($active)->whereNotNull('birth_date')
            ->select('name_normalized', 'birth_date')->groupBy('name_normalized', 'birth_date')->havingRaw('count(*) > 1')->limit($limit)->get()
            ->map(fn (Donor $row) => [
                'key' => 'name:'.$row->name_normalized.'|'.$row->birth_date?->toDateString(),
                'reason' => 'Nama dan tanggal lahir sama',
                'donors' => Donor::query()->tap($active)->where('name_normalized', $row->name_normalized)->whereDate('birth_date', $row->birth_date)->get(),
            ]);

        return $byPhone->concat($byNameBirth)->take($limit)->values();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function identity(array $data): ?string
    {
        $value = strtoupper((string) preg_replace('/\s+/', '', (string) ($data['identity_number'] ?? '')));

        return $value === '' ? null : $value;
    }
}
