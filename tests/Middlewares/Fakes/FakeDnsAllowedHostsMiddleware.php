<?php

namespace Tests\Middlewares\Fakes;

use Logcomex\PhpUtils\Middlewares\AllowedHostsMiddleware;

/**
 * Class FakeDnsAllowedHostsMiddleware
 *
 * AllowedHostsMiddleware com DNS simulado, para testar o DNS reverso confirmado sem rede.
 */
class FakeDnsAllowedHostsMiddleware extends AllowedHostsMiddleware
{
    /**
     * @var array IP => hostname (PTR)
     */
    public $ptr = [];
    /**
     * @var array hostname => [IPs]
     */
    public $forward = [];
    /**
     * @var array
     */
    public $reverseLookups = [];

    /**
     * @param string $ip
     * @return string|false
     */
    protected function reverseLookup(string $ip)
    {
        $this->reverseLookups[] = $ip;

        return $this->ptr[$ip] ?? $ip;
    }

    /**
     * @param string $host
     * @param string $ip
     * @return array
     */
    protected function forwardLookup(string $host, string $ip): array
    {
        return $this->forward[$host] ?? [];
    }
}
