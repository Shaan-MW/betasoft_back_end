<?php

namespace App\Rules;

use App\Support\SriLankanPhone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SriLankanMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || SriLankanPhone::normalize($value) === null) {
            $fail(SriLankanPhone::MESSAGE);
        }
    }
}
