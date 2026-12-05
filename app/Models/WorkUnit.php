<?php

namespace App\Models;

use App\Models\Concerns\IsEmployeeMaster;
use Database\Factories\WorkUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $code
 * @property string $name
 * @property bool $is_active
 */
class WorkUnit extends Model
{
    /** @use HasFactory<WorkUnitFactory> */
    use HasFactory, IsEmployeeMaster;

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
