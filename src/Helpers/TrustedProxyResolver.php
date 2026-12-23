<?php

namespace Logcomex\PhpUtils\Helpers;

use Symfony\Component\HttpFoundation\Request;

/**
 * Class TrustedProxyResolver
 *
 * Monta a lista de proxies confiaveis: ranges da Cloudflare (ou override) + extras do ambiente.
 * Compativel com PHP >= 7.2.
 *
 * @package Logcomex\PhpUtils\Helpers
 */
final class TrustedProxyResolver
{
    /**
     * Chave de config distribuida pela lib (config/cloudflareProxies.php).
     *
     * @var string
     */
    const CONFIG_KEY = 'cloudflareProxies';

    /**
     * Headers X-Forwarded-* confiados quando o peer esta na lista.
     *
     * Somente FOR e PROTO: a Cloudflare repassa X-Forwarded-Host e X-Forwarded-Port enviados
     * pelo cliente, entao confiar neles permitiria forjar host/porta (getHost(), url(), redirects).
     * O Host original e preservado pela Cloudflare e a porta e derivada do esquema.
     *
     * @var int
     */
    const TRUSTED_HEADERS = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_PROTO;

    /**
     * @param bool $enabled
     * @param string|array|null $extra
     * @param string|array|null $override
     * @return array Lista vazia = recurso inativo
     */
    public static function resolve($enabled, $extra = '', $override = '')
    {
        if (!$enabled) {
            return [];
        }

        // O override substitui a lista da Cloudflare, entao segue o mesmo limite de prefixo
        $base = self::parse($override, true);

        if (empty($base)) {
            $base = CloudflareIpRanges::all();
        }

        return array_values(array_unique(array_merge($base, self::parse($extra))));
    }

    /**
     * Resolve a lista a partir da config da lib (cloudflareProxies.*).
     *
     * @return array Lista vazia = recurso inativo
     */
    public static function fromConfig()
    {
        if (!self::isEnabled()) {
            return [];
        }

        return self::resolve(
            true,
            self::config('extra', ''),
            self::config('override', '')
        );
    }

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return filter_var(self::config('enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Indica se o override esta em uso. Para consulta fora do caminho da requisicao
     * (endpoint interno ou verificacao de deploy), nunca em endpoint publico.
     *
     * @param string|array|null $override
     * @return bool
     */
    public static function usingOverride($override)
    {
        return !empty(self::parse($override, true));
    }

    /**
     * @param string|array|null $raw Itens separados por virgula ou ponto e virgula
     * @param bool $enforceMinPrefix Descarta prefixos mais amplos que o minimo permitido
     * @return array
     */
    public static function parse($raw, $enforceMinPrefix = false)
    {
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw)) {
            $items = preg_split('/[,;]/', $raw);
        } else {
            return [];
        }

        $valid = [];
        foreach ($items as $item) {
            if (!is_string($item)) {
                continue;
            }

            $item = trim($item);

            // '*' e '**' nunca sao aceitos (/0 e descartado em Cidr::parse)
            if ($item === '' || $item === '*' || $item === '**') {
                continue;
            }

            $info = Cidr::parse($item);

            if ($info === null) {
                continue;
            }

            if ($enforceMinPrefix && Cidr::isTooBroad($info)) {
                continue;
            }

            $valid[] = $item;
        }

        return array_values(array_unique($valid));
    }

    /**
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    private static function config($key, $default = null)
    {
        if (!function_exists('config')) {
            return $default;
        }

        return config(self::CONFIG_KEY . '.' . $key, $default);
    }
}
