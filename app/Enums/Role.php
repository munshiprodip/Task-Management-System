<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Assigner = 'assigner';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Assigner => 'Receptionist / Assigner',
            self::Staff => 'Technical Staff',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Assigner => 'Assigner',
            self::Staff => 'Staff',
        };
    }
}
