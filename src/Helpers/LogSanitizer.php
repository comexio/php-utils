<?php

namespace Logcomex\PhpUtils\Helpers;

/**
 * Class LogSanitizer
 *
 * Redige, de forma recursiva, valores de chaves sensiveis antes de ir para o log.
 */
class LogSanitizer
{
    /**
     * @var string
     */
    public const REDACTED = '[REDACTED]';

    /**
     * @var array
     */
    private const SENSITIVE_KEYS = [
        'authorization',
        'cookie',
        'set-cookie',
        'x-api-key',
        'api-key',
        'api_key',
        'apikey',
        'x-infra-key',
        'infra-key',
        'password',
        'pass',
        'token',
        'access_token',
        'refresh_token',
        'email',
    ];

    /**
     * @param mixed $data
     * @return mixed
     */
    public static function sanitize($data)
    {
        if (is_array($data)) {
            $sanitized = [];
            foreach ($data as $key => $value) {
                $sanitized[$key] = self::isSensitiveKey($key)
                    ? self::REDACTED
                    : self::sanitize($value);
            }

            return $sanitized;
        }

        if (is_object($data)) {
            $encoded = json_encode($data);
            if ($encoded === false) {
                return self::REDACTED;
            }

            $decoded = json_decode($encoded, true);
            if (!is_array($decoded)) {
                return $decoded;
            }

            return self::sanitize($decoded);
        }

        return $data;
    }

    /**
     * @param mixed $key
     * @return bool
     */
    private static function isSensitiveKey($key): bool
    {
        return in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true);
    }
}
