<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Assigner = 'assigner';
    case Receptionist = 'receptionist';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Assigner => 'Assigner',
            self::Receptionist => 'Receptionist',
            self::Staff => 'Technical Staff',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Assigner => 'Assigner',
            self::Receptionist => 'Receptionist',
            self::Staff => 'Staff',
        };
    }
}
