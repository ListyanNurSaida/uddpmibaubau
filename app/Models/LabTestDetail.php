<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed> $parameter salinan definisi parameter saat diperiksa
 * @property string|null $result
 * @property bool|null $is_pass
 * @property bool $required_for_release
 */
class LabTestDetail extends Model
{
    protected $fillable = ['lab_test_id', 'lab_parameter_id', 'parameter', 'result', 'is_pass', 'required_for_release', 'reagent_lot', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parameter' => 'array',
            'is_pass' => 'boolean',
            'required_for_release' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<LabTest, $this>
     */
    public function labTest(): BelongsTo
    {
        return $this->belongsTo(LabTest::class);
    }
}
