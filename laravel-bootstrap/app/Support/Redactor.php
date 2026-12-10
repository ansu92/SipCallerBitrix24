<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Oculta credenciales en arrays antes de escribirlos en logs o guardarlos como
 * payload en la base de datos (auditoría S7).
 */
final class Redactor
{
    private const SENSITIVE_KEY = '/(^|_)(access_token|refresh_token|application_token|auth_id|refresh_id|client_secret|api_key|api_key_token|webhook_secret|password|secret|signature|token)$/i';

    private const MASK = '[redacted]';

    public static function array(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $out[$key] = $value === null || $value === '' ? $value : self::MASK;

                continue;
            }

            $out[$key] = is_array($value) ? self::array($value) : $value;
        }

        return $out;
    }

    public static function isSensitive(string $key): bool
    {
        return preg_match(self::SENSITIVE_KEY, $key) === 1;
    }
}
