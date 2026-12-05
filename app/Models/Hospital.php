<?php

namespace App\Models;

use Database\Factories\HospitalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Rumah sakit / fasilitas kesehatan penerima darah.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $facility_type
 * @property bool $is_active
 */
class Hospital extends Model
{
    /** @use HasFactory<HospitalFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Jenis fasilitas kesehatan.
     *
     * @var array<string, string>
     */
    public const FACILITY_TYPES = [
        'hospital' => 'Rumah Sakit',
        'puskesmas' => 'Puskesmas',
        'clinic' => 'Klinik',
        'udd' => 'UDD/UTD lain',
        'other' => 'Lainnya',
    ];

    /**
     * @var array<string, string>
     */
    public const OWNERSHIPS = [
        'government' => 'Pemerintah',
        'military_police' => 'TNI/Polri',
        'private' => 'Swasta',
        'other' => 'Lainnya',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code', 'name', 'facility_type', 'class', 'ownership', 'address', 'city', 'province',
        'phone', 'email', 'contact_person', 'contact_phone', 'notes', 'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
