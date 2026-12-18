<?php

namespace Logcomex\PhpUtils\Providers;

use Illuminate\Support\ServiceProvider;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use Symfony\Component\HttpFoundation\Request;

/**
 * Class CloudflareProxiesProvider
 *
 * Configura os proxies confiaveis (Cloudflare + proxies do ambiente) para que
 * $request->ip(), isSecure() e getScheme() reflitam o cliente real.
 * X-Forwarded-Host/Port nao sao confiados (ver TrustedProxyResolver::TRUSTED_HEADERS).
 *
 * - Lumen: chama Request::setTrustedProxies() no boot (nao ha middleware TrustProxies).
 * - Laravel: preenche config('trustedproxy.proxies'), lida pelo middleware TrustProxies
 *   (fideloper/proxy ou nativo), apenas se o app nao definiu valor proprio (null ou '').
 *   Um [] explicito do app ("nenhum proxy confiavel") e preservado.
 *
 * Inativo enquanto PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_ENABLED nao for true.
 *
 * @package Logcomex\PhpUtils\Providers
 */
class CloudflareProxiesProvider extends ServiceProvider
{
    /**
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/cloudflareProxies.php',
            TrustedProxyResolver::CONFIG_KEY
        );
    }

    /**
     * @return void
     */
    public function boot(): void
    {
        $proxies = TrustedProxyResolver::fromConfig();

        if (empty($proxies)) {
            return;
        }

        if ($this->isLumen()) {
            Request::setTrustedProxies($proxies, TrustedProxyResolver::TRUSTED_HEADERS);

            return;
        }

        // No Laravel o middleware TrustProxies reseta os proxies a cada requisicao,
        // entao a lista precisa chegar pelo config que ele le. O valor do app prevalece.
        $config = $this->app['config'];
        $appProxies = $config->get('trustedproxy.proxies');
        if ($appProxies === null || $appProxies === '') {
            $config->set('trustedproxy.proxies', $proxies);
        }
    }

    /**
     * @return bool
     */
    protected function isLumen(): bool
    {
        return $this->app instanceof \Laravel\Lumen\Application;
    }
}
