<?php

namespace App\Support;

/**
 * Sri Lankan mobile numbers.
 *
 * Accepted input (spaces, dashes and brackets are ignored):
 *   0771234567, 077 123 4567, +94771234567, +94 77 123 4567, 0094771234567, 94771234567
 *
 * Numbers are stored in one canonical national form (0771234567) so the
 * same number can never be registered twice in different formats.
 */
final class SriLankanPhone
{
    /** Canonical form: 0 + operator (70-78) + 7 digits. */
    public const PATTERN = '/^07[0-8][0-9]{7}$/';

    /**
     * Convert any accepted format to the canonical national form.
     * Returns null when the value is not a valid Sri Lankan mobile number.
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || ! preg_match('/^\+?[0-9\s\-().]+$/', $value)) {
            return null;
        }

        $hadPlus = str_starts_with($value, '+');
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (str_starts_with($digits, '0094')) {
            $digits = '0'.substr($digits, 4);
        } elseif ($hadPlus && str_starts_with($digits, '94')) {
            $digits = '0'.substr($digits, 2);
        } elseif (! $hadPlus && strlen($digits) === 11 && str_starts_with($digits, '94')) {
            $digits = '0'.substr($digits, 2);
        }

        return preg_match(self::PATTERN, $digits) === 1 ? $digits : null;
    }

    /** Validation message shown to users. */
    public const MESSAGE = 'Enter a valid Sri Lankan mobile number, for example 077 123 4567 or +94 77 123 4567.';
}
