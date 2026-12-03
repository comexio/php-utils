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
     * Chaves sensiveis adicionais definidas no .env da aplicacao (separadas por virgula).
     *
     * @var string
     */
    private const SENSITIVE_KEYS_ENV = 'PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS';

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
     * Chaves cujo valor pode ser uma string "encoded" (query/form) que precisa
     * ser parseada para redigir chaves sensiveis.
     *
     * @var array
     */
    private const ENCODED_FIELD_KEYS = [
        'query',
        'body',
    ];

    /**
     * Chaves sensiveis resolvidas (pre-definidas + extras do .env).
     *
     * @var array|null
     */
    private static $resolvedSensitiveKeys;

    /**
     * Valor bruto do .env usado no cache atual, para invalidar quando ele mudar.
     *
     * @var string|null
     */
    private static $resolvedSensitiveKeysFromEnv;

    /**
     * @param mixed $data
     * @return mixed
     */
    public static function sanitize($data)
    {
        if (is_array($data)) {
            return self::sanitizeArray($data);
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
     * @param array $data
     * @return array
     */
    private static function sanitizeArray(array $data): array
    {
        // Parte multipart/form (ex.: Guzzle): ['name' => 'token', 'contents' => 'secret'].
        $sensitivePart = isset($data['name'])
            && is_string($data['name'])
            && self::isSensitiveKey($data['name'])
            && array_key_exists('contents', $data);

        $sanitized = [];
        foreach ($data as $key => $value) {
            if (self::isSensitiveKey($key)) {
                $sanitized[$key] = self::REDACTED;
                continue;
            }

            if ($sensitivePart && $key === 'contents') {
                $sanitized[$key] = self::REDACTED;
                continue;
            }

            if (is_string($value) && self::isEncodedFieldKey($key)) {
                $sanitized[$key] = self::sanitizeEncodedString($value);
                continue;
            }

            $sanitized[$key] = self::sanitize($value);
        }

        return $sanitized;
    }

    /**
     * @param string $url
     * @return string
     */
    public static function sanitizeUrl(string $url): string
    {
        $url = self::stripUserInfo($url);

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
        if (self::isUrl($value)) {
            return self::sanitizeUrl($value);
        }

        return self::sanitizeJsonString($value);
    }

    /**
     * @param string $value
     * @return string
     */
    private static function sanitizeEncodedString(string $value): string
    {
        $trimmed = ltrim($value);
        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            return self::sanitizeJsonString($value);
        }

        if (strpos($value, '=') === false) {
            return $value;
        }

        parse_str($value, $parameters);

        return http_build_query(self::sanitize($parameters));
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
        // pode esconder um segredo (profundidade, truncamento, etc.). Ignora
        // espacos iniciais ao detectar o "container".
        $trimmed = ltrim($value);
        if ($error !== JSON_ERROR_NONE && $trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            return self::REDACTED;
        }

        return $value;
    }

    /**
     * @param string $value
     * @return bool
     */
    private static function isUrl(string $value): bool
    {
        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $value) === 1) {
            return true;
        }

        // URI relativa com query (ex.: /api/check-token?token=...).
        return strpos($value, '/') === 0
            && strpos($value, '?') !== false
            && strpos($value, ' ') === false;
    }

    /**
     * @param string $url
     * @return string
     */
    private static function stripUserInfo(string $url): string
    {
        return preg_replace('#^([a-z][a-z0-9+.\-]*://)[^/@]*@#i', '$1', $url);
    }

    /**
     * @param mixed $key
     * @return bool
     */
    private static function isSensitiveKey($key): bool
    {
        return in_array(strtolower((string) $key), self::getSensitiveKeys(), true);
    }

    /**
     * Mescla as chaves pre-definidas com as definidas no .env da aplicacao.
     *
     * @return array
     */
    private static function getSensitiveKeys(): array
    {
        $fromEnv = self::getSensitiveKeysFromEnv();

        if (self::$resolvedSensitiveKeys === null || self::$resolvedSensitiveKeysFromEnv !== $fromEnv) {
            self::$resolvedSensitiveKeysFromEnv = $fromEnv;
            self::$resolvedSensitiveKeys = self::mergeSensitiveKeys($fromEnv);
        }

        return self::$resolvedSensitiveKeys;
    }

    /**
     * @param string|null $fromEnv
     * @return array
     */
    private static function mergeSensitiveKeys(?string $fromEnv): array
    {
        return array_values(array_unique(array_merge(
            self::SENSITIVE_KEYS,
            self::parseSensitiveKeysFromEnv($fromEnv)
        )));
    }

    /**
     * Quebra o valor do .env por virgula e normaliza cada chave (trim + lowercase),
     * descartando entradas vazias.
     *
     * @param string|null $fromEnv
     * @return array
     */
    private static function parseSensitiveKeysFromEnv(?string $fromEnv): array
    {
        if ($fromEnv === null) {
            return [];
        }

        $keys = [];
        foreach (explode(',', $fromEnv) as $key) {
            $key = strtolower(trim($key));
            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @return string|null
     */
    private static function getSensitiveKeysFromEnv(): ?string
    {
        if (function_exists('env')) {
            $value = env(self::SENSITIVE_KEYS_ENV);
        } else {
            $value = getenv(self::SENSITIVE_KEYS_ENV);
            $value = $value === false ? null : $value;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * @param mixed $key
     * @return bool
     */
    private static function isEncodedFieldKey($key): bool
    {
        return in_array(strtolower((string) $key), self::ENCODED_FIELD_KEYS, true);
    }
}
