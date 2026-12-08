<?php

namespace App\Enums;

enum CommentKind: string
{
    case Comment = 'comment';
    case Resolution = 'resolution';
    case Verification = 'verification';
    case Return = 'return';
    case Reopen = 'reopen';
    case Cancellation = 'cancellation';

    public function label(): string
    {
        return match ($this) {
            self::Comment => 'Comment',
            self::Resolution => 'Resolution Note',
            self::Verification => 'Verification Note',
            self::Return => 'Return Reason',
            self::Reopen => 'Reopen Reason',
            self::Cancellation => 'Cancellation Reason',
        };
    }
}
