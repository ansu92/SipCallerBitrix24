<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Comparación de teléfonos tolerante al formato (auditoría B4).
 */
final class PhoneNumber
{
    /** Dígitos mínimos en común para aceptar que uno lleva prefijo de país y el otro no. */
    private const MIN_SUFFIX = 9;

    public static function digits(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        // 0034... equivale a +34...
        return str_starts_with($digits, '00') ? substr($digits, 2) : $digits;
    }

    public static function same(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        [$short, $long] = strlen($a) <= strlen($b) ? [$a, $b] : [$b, $a];

        return strlen($short) >= self::MIN_SUFFIX && str_ends_with($long, $short);
    }
}
