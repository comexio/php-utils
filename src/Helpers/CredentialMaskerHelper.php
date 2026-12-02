<?php

namespace Logcomex\PhpUtils\Helpers;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Psr\Http\Message\UriInterface;

class CredentialMaskerHelper
{
    /**
     * @var string
     */
    public const MASK = '[REDACTED]';

    /**
     * Trechos que tornam uma chave sensivel. A chave e comparada em minusculo e sem separadores,
     * entao `x-api-key`, `apiKey`, `api_key` e `X_API_KEY` viram todas `xapikey`/`apikey`.
     * @var string[]
     */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'infrakey',
        'apikey',
        'authorization',
        'token',
        'password',
        'secret',
    ];

    /**
     * Chaves sensiveis apenas quando o nome bate por inteiro (ja normalizado).
     * `auth` e a option do Guzzle que carrega [usuario, senha].
     * @var string[]
     */
    private const SENSITIVE_KEYS = [
        'auth',
        'cookie',
        'setcookie',
    ];

    /**
     * Mesmo criterio de SENSITIVE_KEY_FRAGMENTS, para chaves dentro de texto (query string, form body).
     * @var string
     */
    private const SENSITIVE_KEY_REGEX = 'infra[-_]?key|api[-_]?key|authorization|token|password|secret';

    /**
     * @param mixed $data
     * @return mixed
     */
    public static function mask($data)
    {
        if (is_array($data)) {
            return self::maskArray($data);
        }

        if (is_string($data)) {
            return self::maskString($data);
        }

        if ($data instanceof UriInterface) {
            return self::maskString((string) $data);
        }

        if ($data instanceof JsonSerializable) {
            return self::mask($data->jsonSerialize());
        }

        if ($data instanceof Arrayable) {
            return self::maskArray($data->toArray());
        }

        return $data;
    }

    /**
     * @param string|int $key
     * @return bool
     */
    public static function isSensitiveKey($key): bool
    {
        if (!is_string($key)) {
            return false;
        }

        $normalizedKey = preg_replace('/[^a-z0-9]/', '', strtolower($key));

        if (in_array($normalizedKey, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (strpos($normalizedKey, $fragment) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array $data
     * @return array
     */
    private static function maskArray(array $data): array
    {
        // Parte de um multipart do Guzzle: ['name' => 'password', 'contents' => '...']
        $isSensitiveMultipartPart = isset($data['name'])
            && array_key_exists('contents', $data)
            && self::isSensitiveKey($data['name']);

        $masked = [];
        foreach ($data as $key => $value) {
            if (self::isSensitiveKey($key) || ($isSensitiveMultipartPart && $key === 'contents')) {
                $masked[$key] = self::MASK;
                continue;
            }

            $masked[$key] = self::mask($value);
        }

        return $masked;
    }

    /**
     * @param string $data
     * @return string
     */
    private static function maskString(string $data): string
    {
        $firstChar = ltrim($data)[0] ?? '';
        if ($firstChar === '{' || $firstChar === '[') {
            $decoded = json_decode($data, true);
            if (is_array($decoded)) {
                return json_encode(
                    self::maskArray($decoded),
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                );
            }
        }

        $masked = preg_replace(
            [
                // chave=valor em query string ou form body
                '/([\w.\-\[\]%]*(?:' . self::SENSITIVE_KEY_REGEX . ')[\w.\-\[\]%]*=)[^&\s#]+/i',
                // credencial solta em texto
                '/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/]+=*/i',
                // usuario:senha@host
                '#(://[^/\s:@]+):[^/\s@]+@#',
            ],
            [
                '$1' . self::MASK,
                '$1 ' . self::MASK,
                '$1:' . self::MASK . '@',
            ],
            $data
        );

        return $masked ?? self::MASK;
    }
}
