<?php

namespace App\Support;

use App\Models\EmploymentStatus;
use App\Models\Position;
use App\Models\WorkUnit;
use Illuminate\Database\Eloquent\Model;

/**
 * Jenis master kepegawaian yang dikelola melalui satu layar.
 */
enum EmployeeMasterType: string
{
    case WorkUnits = 'work-units';
    case Positions = 'positions';
    case EmploymentStatuses = 'employment-statuses';

    /**
     * @return class-string<Model>
     */
    public function model(): string
    {
        return match ($this) {
            self::WorkUnits => WorkUnit::class,
            self::Positions => Position::class,
            self::EmploymentStatuses => EmploymentStatus::class,
        };
    }

    public function table(): string
    {
        return (new ($this->model()))->getTable();
    }

    public function label(): string
    {
        return match ($this) {
            self::WorkUnits => 'Unit Kerja',
            self::Positions => 'Jabatan',
            self::EmploymentStatuses => 'Status Pegawai',
        };
    }

    public function employeeColumn(): string
    {
        return match ($this) {
            self::WorkUnits => 'work_unit_id',
            self::Positions => 'position_id',
            self::EmploymentStatuses => 'employment_status_id',
        };
    }
}
