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
        'senha',
        'certificate_password',
        'cert_key',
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
        'query_string',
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
     * Chaves sensiveis aplicaveis a caminhos "encoded" (query/form), nos quais o
     * parse_str() converte pontos e espacos dos nomes em underscore.
     *
     * @var array|null
     */
    private static $resolvedEncodedSensitiveKeys;

    /**
     * @param mixed $data
     * @return mixed
     */
    public static function sanitize($data)
    {
        return self::sanitizeValue($data, false);
    }

    /**
     * Sanitiza dados de entrada ja parseados pelo PHP (ex.: $request->all()), nos quais o
     * parse_str() converteu pontos e espacos dos nomes em underscore (client.secret -> client_secret).
     *
     * @param mixed $data
     * @return mixed
     */
    public static function sanitizeParsedInput($data)
    {
        return self::sanitizeValue($data, true);
    }

    /**
     * @param mixed $data
     * @param bool $encodedContext
     * @return mixed
     */
    private static function sanitizeValue($data, bool $encodedContext)
    {
        if (is_array($data)) {
            return self::sanitizeArray($data, $encodedContext);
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

            return self::sanitizeValue($decoded, $encodedContext);
        }

        if (is_string($data)) {
            return self::sanitizeString($data);
        }

        return $data;
    }

    /**
     * @param array $data
     * @param bool $encodedContext
     * @return array
     */
    private static function sanitizeArray(array $data, bool $encodedContext = false): array
    {
        // Parte multipart/form (ex.: Guzzle): ['name' => 'token', 'contents' => 'secret'].
        $sensitivePart = isset($data['name'])
            && is_string($data['name'])
            && self::isSensitiveKey($data['name'])
            && array_key_exists('contents', $data);

        $sanitized = [];
        foreach ($data as $key => $value) {
            if (self::isSensitiveKey($key, $encodedContext)) {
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

            $sanitized[$key] = self::sanitizeValue($value, $encodedContext);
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
        $parameters = self::sanitizeValue($parameters, true);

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

        return http_build_query(self::sanitizeValue($parameters, true));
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
     * @param bool $encodedContext
     * @return bool
     */
    private static function isSensitiveKey($key, bool $encodedContext = false): bool
    {
        $normalized = self::stripPropertyVisibilityPrefix(strtolower((string) $key));

        if (in_array($normalized, self::getSensitiveKeys(), true)) {
            return true;
        }

        $headerName = self::headerNameFromServerKey($normalized);
        if ($headerName !== null && in_array($headerName, self::getSensitiveKeys(), true)) {
            return true;
        }

        return $encodedContext && in_array($normalized, self::getEncodedSensitiveKeys(), true);
    }

    /**
     * Remove o prefixo que o cast (array) de um objeto adiciona as propriedades
     * privadas ("\0Classe\0prop") e protegidas ("\0*\0prop").
     *
     * @param string $key
     * @return string
     */
    private static function stripPropertyVisibilityPrefix(string $key): string
    {
        if ($key === '' || $key[0] !== "\0") {
            return $key;
        }

        return (string) substr($key, strrpos($key, "\0") + 1);
    }

    /**
     * Converte uma chave de server no nome de header equivalente
     * (ex.: HTTP_X_API_KEY -> x-api-key), ou null se nao for um header.
     *
     * @param string $key
     * @return string|null
     */
    private static function headerNameFromServerKey(string $key): ?string
    {
        if (strpos($key, 'http_') !== 0) {
            return null;
        }

        return str_replace('_', '-', substr($key, 5));
    }

    /**
     * Chaves pre-definidas mescladas com as definidas no .env da aplicacao.
     *
     * @return array
     */
    private static function getSensitiveKeys(): array
    {
        self::resolveSensitiveKeys();

        return self::$resolvedSensitiveKeys;
    }

    /**
     * Chaves sensiveis no formato que o parse_str() produz em caminhos encoded,
     * onde pontos e espacos dos nomes viram underscore (ex.: client.secret -> client_secret).
     *
     * @return array
     */
    private static function getEncodedSensitiveKeys(): array
    {
        self::resolveSensitiveKeys();

        return self::$resolvedEncodedSensitiveKeys;
    }

    /**
     * @return void
     */
    private static function resolveSensitiveKeys(): void
    {
        $fromEnv = self::getSensitiveKeysFromEnv();

        if (self::$resolvedSensitiveKeys !== null && self::$resolvedSensitiveKeysFromEnv === $fromEnv) {
            return;
        }

        self::$resolvedSensitiveKeysFromEnv = $fromEnv;
        self::$resolvedSensitiveKeys = self::mergeSensitiveKeys($fromEnv);

        $encodedKeys = self::$resolvedSensitiveKeys;
        foreach (self::$resolvedSensitiveKeys as $key) {
            $mangled = str_replace(['.', ' '], '_', $key);
            if ($mangled !== $key) {
                $encodedKeys[] = $mangled;
            }
        }

        self::$resolvedEncodedSensitiveKeys = array_values(array_unique($encodedKeys));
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
