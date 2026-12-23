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
 * Deve ser o primeiro middleware global. Substitui o header X-Forwarded-For da Request pelo
 * CF-Connecting-IP e mantem o REMOTE_ADDR (peer confiavel), para que o X-Forwarded-Proto
 * continue valendo em isSecure()/getScheme(). Nao altera o $_SERVER.
 * Nao pode coexistir com '*' nos proxies confiaveis do app (qualquer peer definiria o IP).
 *
 * Pre-requisito: a aplicacao e todo proxy listado em PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA
 * devem aceitar trafego somente vindo da Cloudflare. Diferente do X-Forwarded-For, o
 * CF-Connecting-IP nao carrega a cadeia de hops: quem alcancar um proxy confiavel sem passar
 * pela Cloudflare consegue definir o IP do cliente.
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
            // Nao sobrescrever o REMOTE_ADDR: o peer deixaria de ser confiavel e o
            // X-Forwarded-Proto seria ignorado (https detectado como http)
            $request->headers->set('X-Forwarded-For', $cloudflareIp);
        }

        return $next($request);
    }
}
