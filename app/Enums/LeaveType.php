<?php

namespace App\Enums;

enum LeaveType: string
{
    case Permission = 'permission';
    case Sick = 'sick';
    case Annual = 'annual';
    case OfficialDuty = 'official_duty';

    public function label(): string
    {
        return match ($this) {
            self::Permission => 'Izin',
            self::Sick => 'Sakit',
            self::Annual => 'Cuti',
            self::OfficialDuty => 'Dinas Luar',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
