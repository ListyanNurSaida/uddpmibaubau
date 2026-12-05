<?php

namespace App\Models;

use Database\Factories\ReferenceItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Master data umum berbasis tipe (lihat config/master-data.php).
 *
 * @property int $id
 * @property string $type
 * @property string $code
 * @property string $name
 * @property array<string, mixed>|null $attributes
 * @property bool $is_active
 * @property bool $is_system
 */
class ReferenceItem extends Model
{
    /** @use HasFactory<ReferenceItemFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['type', 'code', 'name', 'description', 'attributes', 'sort_order', 'is_active', 'is_system'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * @param  Builder<ReferenceItem>  $query
     */
    public function scopeOfType(Builder $query, string $type): void
    {
        $query->where('type', $type);
    }

    /**
     * @param  Builder<ReferenceItem>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
