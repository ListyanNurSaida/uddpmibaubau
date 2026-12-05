<?php

namespace App\Enums;

enum AttendanceVerificationMode: string
{
    case Location = 'location';
    case Photo = 'photo';
    case LocationPhoto = 'location_photo';

    public function label(): string
    {
        return match ($this) {
            self::Location => 'Lokasi saja',
            self::Photo => 'Foto saja',
            self::LocationPhoto => 'Lokasi + foto',
        };
    }

    public function requiresLocation(): bool
    {
        return $this !== self::Photo;
    }

    public function requiresPhoto(): bool
    {
        return $this !== self::Location;
    }
}
