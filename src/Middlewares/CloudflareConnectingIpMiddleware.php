<?php

namespace Logcomex\PhpUtils\Middlewares;

use Closure;
use Illuminate\Http\Request;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Class CloudflareConnectingIpMiddleware
 *
 * Modo opcional: usa o header CF-Connecting-IP como IP do cliente quando o peer imediato
 * esta na lista de proxies confiaveis. Indicado apenas se algum proxy intermediario
 * sobrescrever o X-Forwarded-For em vez de acrescentar.
 *
 * Deve ser o primeiro middleware global. Altera apenas a Request, nao o $_SERVER.
 * Nao pode coexistir com '*' nos proxies confiaveis do app.
 *
 * @package Logcomex\PhpUtils\Middlewares
 */
class CloudflareConnectingIpMiddleware
{
    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $trustedProxies = TrustedProxyResolver::fromConfig();
        $peer = $request->server->get('REMOTE_ADDR');
        $cloudflareIp = $request->headers->get('CF-Connecting-IP');

        if (!empty($trustedProxies)
            && $peer
            && $cloudflareIp
            && filter_var($cloudflareIp, FILTER_VALIDATE_IP) !== false
            && IpUtils::checkIp($peer, $trustedProxies)) {
            $request->server->set('REMOTE_ADDR', $cloudflareIp);
        }

        return $next($request);
    }
}
