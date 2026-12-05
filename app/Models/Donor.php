<?php

namespace App\Models;

use Database\Factories\DonorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $donor_number
 * @property string|null $identity_type
 * @property string|null $identity_number
 * @property string $name
 * @property string $gender
 * @property Carbon|null $birth_date
 * @property string|null $blood_group
 * @property string|null $rhesus
 * @property string|null $phone
 * @property string $default_category
 * @property string $eligibility_status
 * @property Carbon|null $deferred_until
 * @property Carbon|null $last_donation_at
 * @property int $donation_count
 * @property bool $is_active
 * @property int|null $merged_into_id
 */
class Donor extends Model
{
    /** @use HasFactory<DonorFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Kolom yang dapat diisi melalui formulir. Status kelayakan, ringkasan
     * donasi, dan penggabungan hanya diubah oleh Action terkait.
     *
     * @var list<string>
     */
    protected $fillable = [
        'identity_type',
        'identity_number',
        'name',
        'gender',
        'birth_place',
        'birth_date',
        'blood_group',
        'rhesus',
        'phone',
        'email',
        'address',
        'city',
        'occupation',
        'default_category',
        'contact_consent',
        'notes',
        'is_active',
    ];

    /**
     * Kolom identitas yang dibandingkan/digabung saat merge.
     *
     * @var list<string>
     */
    public const MERGEABLE = [
        'identity_type', 'identity_number', 'birth_place', 'birth_date', 'blood_group', 'rhesus',
        'phone', 'email', 'address', 'city', 'occupation',
    ];

    protected static function booted(): void
    {
        static::saving(function (Donor $donor): void {
            $donor->name_normalized = self::normalizeName($donor->name);
            $donor->phone_normalized = self::normalizePhone($donor->phone);
            $donor->identity_number = $donor->identity_number !== null && trim($donor->identity_number) !== ''
                ? strtoupper(preg_replace('/\s+/', '', $donor->identity_number))
                : null;

            if ($donor->identity_number === null) {
                $donor->identity_type = null;
            }

            if ($donor->isDirty('contact_consent')) {
                $donor->contact_consent_at = $donor->contact_consent ? now() : null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'deferred_until' => 'date',
            'last_screened_at' => 'datetime',
            'last_donation_at' => 'datetime',
            'contact_consent' => 'boolean',
            'contact_consent_at' => 'datetime',
            'blood_group_confirmed' => 'boolean',
            'is_active' => 'boolean',
            'merged_at' => 'datetime',
        ];
    }

    public static function normalizeName(?string $name): string
    {
        $name = mb_strtolower((string) $name);
        $name = (string) preg_replace('/[^\p{L}\s]/u', ' ', $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    /**
     * 0812-3456 7890 / +62 812… / 62812… => 081234567890
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /**
     * NIK/nomor identitas disamarkan untuk tampilan daftar.
     */
    public function maskedIdentity(): ?string
    {
        if ($this->identity_number === null) {
            return null;
        }

        $length = strlen($this->identity_number);

        return $length <= 4 ? str_repeat('•', $length) : str_repeat('•', $length - 4).substr($this->identity_number, -4);
    }

    public function bloodGroupLabel(): ?string
    {
        if ($this->blood_group === null) {
            return null;
        }

        return $this->blood_group.match ($this->rhesus) {
            'POS' => '+',
            'NEG' => '−',
            default => '',
        };
    }

    /**
     * Status kelayakan saat ini. Penangguhan sementara yang telah lewat
     * menjadi "perlu skrining ulang" — bukan otomatis layak.
     */
    public function currentEligibility(): string
    {
        if ($this->eligibility_status === 'temporarily_deferred' && $this->deferred_until !== null && $this->deferred_until->isBefore(today())) {
            return 'deferral_ended';
        }

        return $this->eligibility_status;
    }

    public function isMerged(): bool
    {
        return $this->merged_into_id !== null;
    }

    /**
     * @param  Builder<Donor>  $query
     * @return Builder<Donor>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $phone = self::normalizePhone($term);
        $name = self::normalizeName($term);

        return $query->where(function (Builder $inner) use ($term, $phone, $name): void {
            $inner->where('donor_number', strtoupper($term))
                ->orWhere('identity_number', strtoupper((string) preg_replace('/\s+/', '', $term)));

            // Nama hanya dicocokkan bila kata kunci memuat huruf (bukan nomor).
            if (mb_strlen($name) >= 2) {
                $inner->orWhere('name_normalized', 'like', '%'.$name.'%');
            }

            if ($phone !== null && strlen($phone) >= 6) {
                $inner->orWhere('phone_normalized', 'like', "%{$phone}%");
            }
        });
    }

    /**
     * @return HasMany<DonorScreening, $this>
     */
    public function screenings(): HasMany
    {
        return $this->hasMany(DonorScreening::class);
    }

    /**
     * @return HasMany<Donation, $this>
     */
    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    /**
     * @return BelongsTo<Donor, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Donor::class, 'merged_into_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
