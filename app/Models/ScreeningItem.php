<?php

namespace App\Models;

use Database\Factories\ScreeningItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pertanyaan anamnesis / item pemeriksaan fisik yang dikonfigurasi sesuai SOP.
 *
 * @property int $id
 * @property string $code
 * @property string $section
 * @property string $label
 * @property string $answer_type
 * @property array<string, string>|null $options
 * @property string|null $unit
 * @property string|null $attention_answer
 * @property string|null $attention_below
 * @property string|null $attention_above
 * @property bool $is_required
 * @property bool $is_active
 */
class ScreeningItem extends Model
{
    /** @use HasFactory<ScreeningItemFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code', 'section', 'label', 'help_text', 'answer_type', 'options', 'unit',
        'attention_answer', 'attention_below', 'attention_above', 'sop_reference',
        'is_required', 'sort_order', 'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Penanda "perlu perhatian" untuk ditinjau petugas. Bukan keputusan kelayakan.
     */
    public function needsAttention(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (in_array($this->answer_type, ['yes_no', 'select'], true)) {
            return $this->attention_answer !== null && (string) $value === $this->attention_answer;
        }

        if ($this->answer_type === 'number' && is_numeric($value)) {
            return ($this->attention_below !== null && (float) $value < (float) $this->attention_below)
                || ($this->attention_above !== null && (float) $value > (float) $this->attention_above);
        }

        return false;
    }

    /**
     * Salinan definisi saat skrining disimpan agar riwayat tidak berubah
     * ketika pertanyaan diedit.
     *
     * @return array<string, mixed>
     */
    public function snapshot(mixed $value): array
    {
        return [
            'item_id' => $this->id,
            'code' => $this->code,
            'section' => $this->section,
            'label' => $this->label,
            'answer_type' => $this->answer_type,
            'unit' => $this->unit,
            'options' => $this->options,
            'value' => $value,
            'attention' => $this->needsAttention($value),
        ];
    }
}
