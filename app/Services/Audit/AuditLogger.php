<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pencatat audit terpusat.
 *
 * Nama event mengikuti pola `{domain}.{aksi}`, contoh `auth.login_failed`,
 * `stock.adjustment_approved`. Nilai sensitif dimasking sebelum disimpan.
 */
class AuditLogger
{
    public const MASK = '***';

    /**
     * Kunci yang selalu dimasking (dicocokkan tanpa memperhatikan huruf besar/kecil
     * dan sebagai bagian nama kunci).
     *
     * @var list<string>
     */
    protected array $sensitiveKeys = [
        'password',
        'secret',
        'token',
        'api_key',
        'remember',
        'two_factor',
        'nik',
        'ktp',
        'identity_number',
        'phone',
        'telepon',
        'whatsapp',
        'diagnosis',
        'patient_reference',
        'indication',
        'requester_phone',
        'webhook_secret',
        'bearer',
        'authorization',
        'cookie',
    ];

    public function __construct(
        protected Request $request,
        protected AuthFactory $auth,
    ) {}

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $event,
        ?Model $subject = null,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
        ?string $reason = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => $this->auth->guard()->id(),
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $oldValues === [] ? null : $this->mask($oldValues),
            'new_values' => $newValues === [] ? null : $this->mask($newValues),
            'metadata' => $metadata === [] ? null : $this->mask($metadata),
            'reason' => $reason,
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 500, ''),
            'url' => Str::limit($this->request->fullUrl(), 2000, ''),
        ]);
    }

    /**
     * Catat perubahan model berdasarkan atribut yang berubah (dirty/changes).
     *
     * @param  array<string, mixed>  $metadata
     */
    public function logModelChange(string $event, Model $subject, array $metadata = [], ?string $reason = null): AuditLog
    {
        $changes = $subject->getChanges();
        unset($changes['updated_at']);

        $original = array_intersect_key($subject->getPrevious(), $changes);

        return $this->log($event, $subject, $original, $changes, $metadata, $reason);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $values[$key] = self::MASK;

                continue;
            }

            if (is_array($value)) {
                $values[$key] = $this->mask($value);
            }
        }

        return $values;
    }

    protected function isSensitiveKey(string $key): bool
    {
        $normalizedKey = Str::lower($key);

        foreach ($this->sensitiveKeys as $sensitiveKey) {
            if (Str::contains($normalizedKey, $sensitiveKey)) {
                return true;
            }
        }

        return false;
    }
}
