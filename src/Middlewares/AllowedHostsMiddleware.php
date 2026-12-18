<?php

namespace Logcomex\PhpUtils\Middlewares;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Logcomex\PhpUtils\Exceptions\SecurityException;

/**
 * Class AllowedHostsMiddleware
 * @package Logcomex\PhpUtils\Middlewares
 */
class AllowedHostsMiddleware
{
    /**
     * @param Request $request
     * @param Closure $next
     * @return JsonResponse|mixed
     * @throws SecurityException
     */
    public function handle(Request $request, Closure $next)
    {
        $allowedHosts = array_filter(explode(';', config('app.allowed-hosts', '')));

        // Checagem por IP primeiro: o DNS reverso so roda se o IP nao estiver liberado
        $isAllowedHost = empty($allowedHosts)
            || $this->checkByIp($request, $allowedHosts)
            || $this->checkByHostname($request, $allowedHosts);
        if ($isAllowedHost) {
            $response = $next($request);

            return $response;
        }

        throw new SecurityException('SEC001', "Host is not allowed to use this API.", Response::HTTP_FORBIDDEN);
    }

    /**
     * @param Request $request
     * @param array $allowedHosts
     * @return bool
     */
    public function checkByHostname(Request $request, array $allowedHosts): bool
    {
        $requestOriginIp = $request->getClientIp();
        if (!$requestOriginIp) {
            return false;
        }

        $requestOriginHost = $this->reverseLookup($requestOriginIp);

        // DNS reverso confirmado (FCrDNS): o PTR e controlado pelo dono do IP,
        // entao o hostname so vale se resolver de volta para o mesmo IP
        if (!$requestOriginHost
            || $requestOriginHost === $requestOriginIp
            || !$this->hostResolvesTo($requestOriginHost, $requestOriginIp)) {
            return false;
        }

        $requestOriginScheme = $request->getScheme();
        $requestOriginFull = "{$requestOriginScheme}://{$requestOriginHost}";

        return in_array($requestOriginFull, $allowedHosts);
    }

    /**
     * @param Request $request
     * @param array $allowedHosts
     * @return bool
     */
    public function checkByIp(Request $request, array $allowedHosts): bool
    {
        $requestOriginFull = $request->getClientIp();

        return in_array($requestOriginFull, $allowedHosts);
    }

    /**
     * @param string $host
     * @param string $ip
     * @return bool
     */
    protected function hostResolvesTo(string $host, string $ip): bool
    {
        $expected = @inet_pton($ip);
        if ($expected === false) {
            return false;
        }

        foreach ($this->forwardLookup($host, $ip) as $resolvedIp) {
            if (@inet_pton($resolvedIp) === $expected) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $ip
     * @return string|false
     */
    protected function reverseLookup(string $ip)
    {
        return @gethostbyaddr($ip);
    }

    /**
     * @param string $host
     * @param string $ip IP de origem, usado para escolher a familia (A ou AAAA)
     * @return array
     */
    protected function forwardLookup(string $host, string $ip): array
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return gethostbynamel($host) ?: [];
        }

        $records = @dns_get_record($host, DNS_AAAA) ?: [];
        $resolved = [];
        foreach ($records as $record) {
            if (isset($record['ipv6'])) {
                $resolved[] = $record['ipv6'];
            }
        }

        return $resolved;
    }
}
