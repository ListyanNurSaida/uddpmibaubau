<?php

namespace App\Models;

use Database\Factories\SignatoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pejabat penandatangan dokumen. Gambar tanda tangan & stempel disimpan privat.
 *
 * @property int $id
 * @property string $name
 * @property string $position_title
 * @property list<string> $document_types
 * @property string|null $signature_path
 * @property string|null $stamp_path
 * @property bool $is_active
 */
class Signatory extends Model
{
    /** @use HasFactory<SignatoryFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var array<string, string>
     */
    public const DOCUMENT_TYPES = [
        'letter' => 'Surat keluar',
        'report' => 'Laporan',
        'handover' => 'Berita acara serah terima/distribusi',
        'certificate' => 'Piagam/sertifikat',
        'other' => 'Dokumen lain',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id', 'name', 'position_title', 'identity_number', 'document_types',
        'signature_path', 'stamp_path', 'valid_from', 'valid_until', 'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_types' => 'array',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
