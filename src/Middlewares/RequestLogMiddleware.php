<?php

namespace Logcomex\PhpUtils\Middlewares;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Logcomex\PhpUtils\Helpers\CloudflareIpRanges;
use Logcomex\PhpUtils\Helpers\LogSanitizer;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use Logcomex\PhpUtils\Logs\RequestInfoLog;
use Logcomex\PhpUtils\Singletons\TracerSingleton;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Class RequestLogMiddleware
 * @package Logcomex\PhpUtils\Middlewares
 */
class RequestLogMiddleware
{
    /**
     * Chaves da Cloudflare incluidas no bloco server quando os proxies confiaveis estao ativos,
     * mesmo fora da allowlist (allowed-data-request-server).
     *
     * @var array
     */
    public const CLOUDFLARE_SERVER_KEYS = [
        'HTTP_CF_RAY',
        'HTTP_CF_IPCOUNTRY',
        'HTTP_CF_CONNECTING_IP',
    ];

    /**
     * @var mixed
     */
    private $settings;

    /**
     * RequestLogMiddleware constructor.
     */
    public function __construct()
    {
        $this->settings = config('requestLog');
    }

    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $requestLog = new RequestInfoLog();
        $trustedProxies = TrustedProxyResolver::fromConfig();

        $requestLog->setClientIp($request->ip());

        if ($this->getSetting('enable-request-header', true)) {
            $requestLog->setRequestHeaders(LogSanitizer::sanitize($request->headers->all()));
        }

        if ($this->getSetting('enable-request-server', true)) {
            $allowedDataSetting = $this->getSetting('allowed-data-request-server');
            $requestServerContent = $request->server->all();

            if (isset($allowedDataSetting)) {
                $requestServerContent = collect($requestServerContent)
                    ->only($allowedDataSetting)
                    ->toArray();
            }

            if (!empty($trustedProxies)) {
                foreach (self::CLOUDFLARE_SERVER_KEYS as $key) {
                    if ($request->server->has($key)) {
                        $requestServerContent[$key] = $request->server->get($key);
                    }
                }
            }

            $requestLog->setRequestServer(LogSanitizer::sanitize($requestServerContent));
        }

        if ($this->getSetting('enable-request-payload', true)) {
            $requestLog->setRequestPayload(LogSanitizer::sanitizeParsedInput($request->all()));
        }

        $response = $next($request);

        if ($this->getSetting('enable-response-header', true)) {
            $requestLog->setResponseHeaders(LogSanitizer::sanitize($response->headers->all()));
        }

        if ($this->getSetting('enable-response-content', false)) {
            $requestLog->setResponseContent(LogSanitizer::sanitize($response->original));
        }

        if ($this->getSetting('enable-response-time', true)) {
            $responseTime = defined('GLOBAL_FRAMEWORK_START')
                ? microtime(true) - GLOBAL_FRAMEWORK_START
                : 'GLOBAL_FRAMEWORK_START is not setted';
            $requestLog->setResponseTime($responseTime);
        }

        $traceId = TracerSingleton::getTraceValue();
        $requestLog->setTraceId($traceId);

        $this->warnUntrustedCloudflarePeer($request, $trustedProxies, $traceId);

        Log::info("[[REQUEST_INFO]] | {$traceId} |", $requestLog->toArray());

        return $response;
    }

    /**
     * Sinal de lista desatualizada: requisicao com CF-Ray vinda de peer fora da lista confiavel
     * (range novo da Cloudflare ou proxy do ambiente ausente em PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA).
     *
     * @param Request $request
     * @param array $trustedProxies
     * @param string $traceId
     * @return void
     */
    private function warnUntrustedCloudflarePeer(Request $request, array $trustedProxies, string $traceId): void
    {
        $peer = $request->server->get('REMOTE_ADDR');

        if (empty($trustedProxies) || !$peer || !$request->headers->has('CF-Ray')) {
            return;
        }

        if (IpUtils::checkIp($peer, $trustedProxies)) {
            return;
        }

        Log::warning('[[CLOUDFLARE_PROXIES]] CF-Ray recebido de peer fora da lista confiável', [
            'peer' => $peer,
            'lib-verified-at' => CloudflareIpRanges::verifiedAt(),
            'trace-id' => $traceId,
        ]);
    }

    /**
     * @param string $settingKey
     * @param null $defaultValue
     * @return mixed
     */
    public function getSetting(string $settingKey, $defaultValue = null)
    {
        return $this->settings[$settingKey] ?? $defaultValue;
    }
}
