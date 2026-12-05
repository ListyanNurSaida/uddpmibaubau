<?php

namespace App\Services\Messaging;

use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\RecipientContact;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Merender template dengan placeholder yang diizinkan saja.
 */
class MessageRenderer
{
    /**
     * @return list<string>
     */
    public function placeholdersIn(string $body): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $body, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Placeholder yang tidak dikenal (termasuk penulisan yang salah).
     *
     * @return list<string>
     */
    public function unknownPlaceholders(string $body): array
    {
        $allowed = array_keys(config('messaging.placeholders'));
        $unknown = array_diff($this->placeholdersIn($body), $allowed);

        // Kurung kurawal yang tidak berpola placeholder juga dianggap salah tulis.
        if (preg_match('/\{(?![a-z_]+\})/', $body) === 1) {
            $unknown[] = '{…}';
        }

        return array_values($unknown);
    }

    /**
     * @return list<string>
     */
    public function blockedTermsIn(string $body): array
    {
        $text = Str::lower($body);

        return array_values(array_filter(config('messaging.blocked_terms', []), fn (string $term) => preg_match('/\b'.preg_quote(Str::lower($term), '/').'\b/u', $text) === 1));
    }

    /**
     * @param  array<string, string>  $variables
     */
    public function render(string $body, array $variables): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn (array $match) => $variables[$match[1]] ?? $match[0], $body) ?? $body;
    }

    /**
     * Nilai placeholder dari data yang sudah dikonfirmasi rumah sakit.
     *
     * @param  Collection<int, BloodRequestAllocation>  $allocations
     * @return array<string, string>
     */
    public function variables(BloodRequest $request, ?RecipientContact $contact, Collection $allocations): array
    {
        $latest = $allocations->max('hospital_status_at');

        return [
            'nama_penerima' => $contact?->name ?? '',
            'rumah_sakit' => $request->hospital?->name ?? $request->hospital_name ?? '',
            'status_penggunaan' => $this->usageStatusLabel($allocations),
            'tanggal_konfirmasi' => $latest ? Format::date($latest) : '',
            'nomor_permintaan' => $request->request_number,
            'nama_udd' => (string) config('udd.name'),
            'telepon_udd' => (string) (config('udd.phone') ?? ''),
        ];
    }

    /**
     * Semua digunakan → "digunakan"; selain itu "diterima". Hanya dari konfirmasi RS.
     *
     * @param  Collection<int, BloodRequestAllocation>  $allocations
     */
    public function usageStatus(Collection $allocations): string
    {
        return $allocations->isNotEmpty() && $allocations->every(fn ($allocation) => $allocation->hospital_status === 'used') ? 'used' : 'received';
    }

    /**
     * @param  Collection<int, BloodRequestAllocation>  $allocations
     */
    public function usageStatusLabel(Collection $allocations): string
    {
        return config('messaging.notifiable_hospital_statuses.'.$this->usageStatus($allocations));
    }

    /**
     * Jumlah segmen SMS (GSM-7: 160/153; Unicode: 70/67).
     */
    public static function smsSegments(string $text): int
    {
        $unicode = preg_match('/[^\x0A\x0D\x20-\x7E]/', $text) === 1;
        $length = mb_strlen($text);
        [$single, $multi] = $unicode ? [70, 67] : [160, 153];

        return $length <= $single ? 1 : (int) ceil($length / $multi);
    }
}
