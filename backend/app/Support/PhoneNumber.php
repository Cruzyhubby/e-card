<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Normalise a local or international phone number to E.164 digits without
     * the leading plus, using the configured default country code.
     */
    public static function normalize(string $phone, string $countryCode): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        $code = preg_replace('/\D+/', '', $countryCode);

        if (! is_string($digits) || $digits === '' || ! is_string($code) || $code === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '0')) {
            $digits = $code.substr($digits, 1);
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }

    /**
     * Last four digits only, for logs and audit records.
     */
    public static function mask(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        if (! is_string($digits) || strlen($digits) < 4) {
            return '****';
        }

        return str_repeat('*', strlen($digits) - 4).substr($digits, -4);
    }
}
