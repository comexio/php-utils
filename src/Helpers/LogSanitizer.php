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
        'auth',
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

        if (is_string($data)) {
            return self::sanitizeString($data);
        }

        return $data;
    }

    /**
     * @param string $url
     * @return string
     */
    public static function sanitizeUrl(string $url): string
    {
        $queryPosition = strpos($url, '?');
        if ($queryPosition === false) {
            return $url;
        }

        $base = substr($url, 0, $queryPosition);
        $query = substr($url, $queryPosition + 1);

        $fragment = '';
        $fragmentPosition = strpos($query, '#');
        if ($fragmentPosition !== false) {
            $fragment = substr($query, $fragmentPosition);
            $query = substr($query, 0, $fragmentPosition);
        }

        if ($query === '') {
            return $base . '?' . $fragment;
        }

        parse_str($query, $parameters);
        $parameters = self::sanitize($parameters);

        return $base . '?' . http_build_query($parameters) . $fragment;
    }

    /**
     * @param string $value
     * @return string
     */
    private static function sanitizeString(string $value): string
    {
        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $value) === 1) {
            return self::sanitizeUrl($value);
        }

        return self::sanitizeJsonString($value);
    }

    /**
     * @param string $value
     * @return string
     */
    private static function sanitizeJsonString(string $value): string
    {
        $decoded = json_decode($value, true);
        $error = json_last_error();

        if ($error === JSON_ERROR_NONE && is_array($decoded)) {
            $sanitized = self::sanitize($decoded);
            if ($sanitized !== $decoded) {
                return json_encode($sanitized);
            }

            return $value;
        }

        // Fail closed: string que parece um container JSON mas nao decodifica
        // pode esconder um segredo (profundidade, truncamento, etc.).
        if ($error !== JSON_ERROR_NONE && $value !== '' && ($value[0] === '{' || $value[0] === '[')) {
            return self::REDACTED;
        }

        return $value;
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
