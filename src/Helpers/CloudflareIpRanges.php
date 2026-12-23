<?php

namespace Logcomex\PhpUtils\Helpers;

use RuntimeException;

/**
 * Class CloudflareIpRanges
 *
 * Carrega os ranges oficiais da Cloudflare a partir de resources/cloudflare-ips.json.
 * Esta classe nao contem dados: alteracoes de ranges acontecem apenas no JSON.
 * Compativel com PHP >= 7.2.
 *
 * @package Logcomex\PhpUtils\Helpers
 */
final class CloudflareIpRanges
{
    /**
     * @var array|null
     */
    private static $data;

    /**
     * @return array Todos os CIDRs (IPv4 + IPv6)
     */
    public static function all()
    {
        $data = self::load();

        return array_merge($data['ipv4_cidrs'], $data['ipv6_cidrs']);
    }

    /**
     * @return string|null
     */
    public static function verifiedAt()
    {
        $data = self::load();

        return isset($data['verified_at']) ? $data['verified_at'] : null;
    }

    /**
     * @return string
     */
    public static function path()
    {
        return dirname(__DIR__, 2) . '/resources/cloudflare-ips.json';
    }

    /**
     * Le e valida um arquivo de ranges, sem memoizacao.
     *
     * @param string $path
     * @return array
     * @throws RuntimeException Arquivo ausente, JSON invalido ou range invalido/amplo demais
     */
    public static function loadFile($path)
    {
        $content = is_file($path) ? file_get_contents($path) : false;
        $data = $content === false ? null : json_decode($content, true);

        if (!is_array($data) || empty($data['ipv4_cidrs']) || !is_array($data['ipv4_cidrs'])) {
            // Defeito de empacotamento: falhar alto em vez de operar com lista vazia
            throw new RuntimeException("Lista de ranges da Cloudflare ausente ou inválida: {$path}");
        }

        $data['ipv6_cidrs'] = isset($data['ipv6_cidrs']) && is_array($data['ipv6_cidrs'])
            ? $data['ipv6_cidrs']
            : [];

        self::assertValidRanges($data, $path);

        return $data;
    }

    /**
     * @return array
     */
    private static function load()
    {
        if (self::$data === null) {
            self::$data = self::loadFile(self::path());
        }

        return self::$data;
    }

    /**
     * Barreira contra alteracao indevida do JSON (ex.: 0.0.0.0/0 ou range amplo).
     *
     * @param array $data
     * @param string $path
     * @return void
     * @throws RuntimeException
     */
    private static function assertValidRanges(array $data, $path)
    {
        foreach (['ipv4_cidrs' => 4, 'ipv6_cidrs' => 6] as $key => $family) {
            foreach ($data[$key] as $cidr) {
                $info = Cidr::parse($cidr);

                if ($info === null
                    || $info['family'] !== $family
                    || $info['prefix'] === null
                    || Cidr::isTooBroad($info)) {
                    throw new RuntimeException(sprintf(
                        'Range da Cloudflare inválido ou amplo demais em %s (%s): %s',
                        $key,
                        $path,
                        is_scalar($cidr) ? (string) $cidr : gettype($cidr)
                    ));
                }
            }
        }
    }
}
