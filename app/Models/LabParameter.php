<?php

namespace App\Models;

use Database\Factories\LabParameterFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Parameter uji laboratorium sesuai SOP.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $result_type
 * @property array<string, string>|null $options
 * @property list<string>|null $pass_values
 * @property string|null $pass_min
 * @property string|null $pass_max
 * @property bool $required_for_release
 * @property bool $is_active
 */
class LabParameter extends Model
{
    /** @use HasFactory<LabParameterFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code', 'name', 'method', 'result_type', 'options', 'pass_values', 'pass_min', 'pass_max', 'unit',
        'required_for_release', 'sop_reference', 'sort_order', 'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'pass_values' => 'array',
            'required_for_release' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Apakah hasil memenuhi syarat rilis. null = tidak dinilai (teks/kosong).
     */
    public function evaluate(?string $result): ?bool
    {
        if ($result === null || $result === '') {
            return null;
        }

        return match ($this->result_type) {
            'select' => in_array($result, $this->pass_values ?? [], true),
            'number' => is_numeric($result)
                && ($this->pass_min === null || (float) $result >= (float) $this->pass_min)
                && ($this->pass_max === null || (float) $result <= (float) $this->pass_max),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return $this->only(['id', 'code', 'name', 'method', 'result_type', 'options', 'pass_values', 'pass_min', 'pass_max', 'unit', 'sop_reference']);
    }
}
