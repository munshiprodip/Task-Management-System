<?php

namespace App\Enums;

enum RequestSource: string
{
    case Phone = 'phone';
    case Form = 'form';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Phone',
            self::Form => 'Complaint Form',
            self::Internal => 'Internal',
        };
    }
}
