<?php

namespace App\Support;

use App\Models\User;
use Closure;

class LoginIdentifier
{
    public static function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public static function isValidFormat(string $value): bool
    {
        $normalized = self::normalize($value);

        if ($normalized === '' || mb_strlen($normalized) > 190 || preg_match('/\s/u', $normalized)) {
            return false;
        }

        if (str_contains($normalized, '@')) {
            return filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false;
        }

        return preg_match('/^[a-z0-9._-]+$/', $normalized) === 1;
    }

    public static function rules(?int $ignoreUserId = null): array
    {
        return [
            'required',
            'string',
            'max:190',
            function (string $attribute, mixed $value, Closure $fail) use ($ignoreUserId): void {
                $raw = trim((string) $value);
                $normalized = self::normalize($raw);

                if (preg_match('/\s/u', $raw)) {
                    $fail('The email / username must not contain spaces.');

                    return;
                }

                if (! self::isValidFormat($raw)) {
                    $fail('Enter a valid email address or username (letters, numbers, ".", "_", "-").');

                    return;
                }

                $exists = User::query()
                    ->whereRaw('LOWER(email) = ?', [$normalized])
                    ->when($ignoreUserId !== null, fn ($q) => $q->where('id', '!=', $ignoreUserId))
                    ->exists();

                if ($exists) {
                    $fail('This email / username is already in use.');
                }
            },
        ];
    }
}
