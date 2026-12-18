<?php

namespace Logcomex\PhpUtils\Helpers;

/**
 * Class Cidr
 *
 * Validacao de IP/CIDR usada pela lista de proxies confiaveis.
 * Compativel com PHP >= 7.2.
 *
 * @package Logcomex\PhpUtils\Helpers
 */
final class Cidr
{
    /**
     * Prefixo minimo aceito para ranges de IPv4 da lista oficial e do override.
     *
     * @var int
     */
    const MIN_PREFIX_V4 = 12;

    /**
     * Prefixo minimo aceito para ranges de IPv6 da lista oficial e do override.
     *
     * @var int
     */
    const MIN_PREFIX_V6 = 28;

    /**
     * @param mixed $item IP ou CIDR
     * @return array|null ['family' => 4|6, 'prefix' => int|null]; null se invalido
     */
    public static function parse($item)
    {
        if (!is_string($item) || $item === '') {
            return null;
        }

        $parts = explode('/', $item, 2);

        if (filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $family = 4;
            $max = 32;
        } elseif (filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $family = 6;
            $max = 128;
        } else {
            return null;
        }

        if (count($parts) === 1) {
            return ['family' => $family, 'prefix' => null];
        }

        if (!preg_match('/^\d{1,3}$/', $parts[1])) {
            return null;
        }

        $prefix = (int) $parts[1];

        // /0 equivale a confiar em qualquer IP ('*'); acima do maximo e invalido
        if ($prefix < 1 || $prefix > $max) {
            return null;
        }

        return ['family' => $family, 'prefix' => $prefix];
    }

    /**
     * @param int $family 4 ou 6
     * @return int
     */
    public static function minPrefix($family)
    {
        return $family === 4 ? self::MIN_PREFIX_V4 : self::MIN_PREFIX_V6;
    }

    /**
     * @param array $info Retorno de parse()
     * @return bool true se o prefixo for mais amplo que o minimo permitido
     */
    public static function isTooBroad(array $info)
    {
        return $info['prefix'] !== null && $info['prefix'] < self::minPrefix($info['family']);
    }
}
