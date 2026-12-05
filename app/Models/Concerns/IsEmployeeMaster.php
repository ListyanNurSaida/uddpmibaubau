<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Perilaku bersama master kepegawaian (unit kerja, jabatan, status pegawai).
 */
trait IsEmployeeMaster
{
    use SoftDeletes;

    public function initializeIsEmployeeMaster(): void
    {
        $this->mergeFillable(['code', 'name', 'description', 'is_active']);
        $this->mergeCasts(['is_active' => 'boolean']);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
