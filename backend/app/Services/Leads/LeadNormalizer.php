<?php

namespace App\Services\Leads;

/**
 * Canonical forms used only for matching. The value the user typed is always stored unchanged.
 */
final class LeadNormalizer
{
    /** Country => [calling code, national number length] for numbers typed without a country code. */
    private const DIALLING = [
        'IN' => ['91', 10], 'AE' => ['971', 9], 'US' => ['1', 10], 'CA' => ['1', 10], 'GB' => ['44', 10],
        'AU' => ['61', 9], 'SG' => ['65', 8], 'SA' => ['966', 9], 'QA' => ['974', 8], 'OM' => ['968', 8],
        'KW' => ['965', 8], 'BH' => ['973', 8],
    ];

    public static function email(?string $value): ?string
    {
        $value = mb_strtolower(trim((string) $value));

        return $value === '' ? null : $value;
    }

    /**
     * Returns "+<country><number>" when the country is known, otherwise the bare digits.
     * A number is never given a country code that cannot be justified from the input.
     */
    public static function phone(?string $value, ?string $country = 'IN'): ?string
    {
        $value = trim((string) $value);
        $digits = preg_replace('/\D+/', '', $value);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($value, '+')) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }
        [$code, $length] = self::DIALLING[strtoupper((string) $country)] ?? [null, 0];
        if ($code === null) {
            return $digits;
        }
        $national = ltrim($digits, '0');
        if (strlen($national) === $length) {
            return '+'.$code.$national;
        }
        if (strlen($digits) === strlen($code) + $length && str_starts_with($digits, $code)) {
            return '+'.$digits;
        }

        return $digits;
    }

    public static function isPlausiblePhone(?string $value): bool
    {
        $value = trim((string) $value);

        return preg_match('/^\+?[\d\s().\-]+(?:\s*(?:x|ext\.?)\s*\d+)?$/i', $value) === 1
            && strlen(preg_replace('/\D+/', '', $value)) >= 6
            && strlen(preg_replace('/\D+/', '', $value)) <= 20;
    }
}
