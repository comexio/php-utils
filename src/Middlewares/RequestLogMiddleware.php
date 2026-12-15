<?php

namespace Logcomex\PhpUtils\Middlewares;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Logcomex\PhpUtils\Helpers\LogSanitizer;
use Logcomex\PhpUtils\Logs\RequestInfoLog;
use Logcomex\PhpUtils\Singletons\TracerSingleton;

/**
 * Class RequestLogMiddleware
 * @package Logcomex\PhpUtils\Middlewares
 */
class RequestLogMiddleware
{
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

        Log::info("[[REQUEST_INFO]] | {$traceId} |", $requestLog->toArray());

        return $response;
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
