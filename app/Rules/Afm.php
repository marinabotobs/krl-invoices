<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Afm implements ValidationRule
{
    public static function normalize(string $value): string
    {
        $value = preg_replace('/[\s.\-\x{00a0}]+/u', '', trim($value)) ?? trim($value);

        return preg_replace('/^(?:EL|GR|ΕΛ)(?=[0-9])/iu', '', $value) ?? $value;
    }

    public static function isValid(string $afm): bool
    {
        if (! preg_match('/\A[0-9]{9}\z/D', $afm) || $afm === '000000000') {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 8; $i++) {
            $sum += (int) $afm[$i] * (2 ** (8 - $i));
        }

        return (string) (($sum % 11) % 10) === $afm[8];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid(self::normalize($value))) {
            $fail(__('Το ΑΦΜ δεν είναι έγκυρο. Ελέγξτε τα 9 ψηφία.'));
        }
    }
}
