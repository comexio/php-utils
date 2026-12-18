<?php

namespace Tests\Middlewares;

use Exception;
use Illuminate\Http\Request;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use Logcomex\PhpUtils\Middlewares\RequestLogMiddleware;
use Logcomex\PhpUtils\Providers\CloudflareProxiesProvider;
use Tests\TestCase;

/**
 * Class RequestLogUnitTest
 */
class RequestLogMiddlewareUnitTest extends TestCase
{
    /**
     * @return void
     */
    public function testHandlerWithOutMicrotime(): void
    {
        try {
            $this->call('get', '/request-log-middleware');

            $this->assertTrue(true, 'Middleware is working!');
        } catch (Exception $exception) {
            $this->fail('Middleware is not working!');
        }
    }

    /**
     * @return void
     */
    public function testHandlerWithMicrotime(): void
    {
        config([
            'requestLog.enable-response-content' => true,
            'requestLog.allowed-data-request-server' => ['test'],
        ]);
        if (!defined('GLOBAL_FRAMEWORK_START')) {
            define('GLOBAL_FRAMEWORK_START', microtime(true));
        }
        try {
            $this->call('get', '/request-log-middleware');

            $this->assertTrue(true, 'Middleware is working!');
        } catch (Exception $exception) {
            $this->fail('Middleware is not working!');
        }
    }

    /**
     * @return void
     */
    public function testGetSetting(): void
    {
        $middleware = new RequestLogMiddleware();

        $response = $middleware->getSetting('test', true);
        $this->assertIsBool($response);
        $this->assertTrue($response);

        config([
            'requestLog.test' => false
        ]);
        $middleware->__construct();

        $response = $middleware->getSetting('test', true);
        $this->assertIsBool($response);
        $this->assertFalse($response);
    }

    /**
     * @return void
     */
    public function testShouldNotLeakSensitiveDataInRequestLog(): void
    {
        $request = Request::create(
            '/request-log-middleware?token=secret-query&product=bi-importacao',
            'POST',
            [
                'cert_key' => 'secret-cert-key',
                'senha' => 'secret-senha',
                'certificate_password' => 'secret-certificate-password',
                'product' => 'bi-importacao-payload',
            ],
            [],
            [],
            [
                'HTTP_X_API_KEY' => 'secret-api-key',
                'HTTP_AUTHORIZATION' => 'Bearer secret-authorization',
            ]
        );

        $middleware = new RequestLogMiddleware();
        $middleware->handle($request, function () {
            return response()->json(['status' => 'ok']);
        });

        $logContent = file_get_contents(storage_path('logs/lumen.log'));

        $this->assertStringContainsString('[[REQUEST_INFO]]', $logContent);
        $this->assertStringNotContainsString('secret-api-key', $logContent);
        $this->assertStringNotContainsString('secret-authorization', $logContent);
        $this->assertStringNotContainsString('secret-query', $logContent);
        $this->assertStringNotContainsString('secret-cert-key', $logContent);
        $this->assertStringNotContainsString('secret-senha', $logContent);
        $this->assertStringNotContainsString('secret-certificate-password', $logContent);
        $this->assertStringContainsString('bi-importacao-payload', $logContent);
    }

    /**
     * @return void
     */
    public function testShouldNotMutateRequestDataWhenLogging(): void
    {
        $request = Request::create(
            '/request-log-middleware?token=secret-query',
            'POST',
            ['cert_key' => 'secret-cert-key', 'senha' => 'secret-senha'],
            [],
            [],
            [
                'HTTP_X_API_KEY' => 'secret-api-key',
                'HTTP_AUTHORIZATION' => 'Bearer secret-authorization',
            ]
        );

        $middleware = new RequestLogMiddleware();
        $middleware->handle($request, function () {
            return response()->json(['status' => 'ok']);
        });

        $this->assertSame('secret-api-key', $request->headers->get('x-api-key'));
        $this->assertSame('Bearer secret-authorization', $request->headers->get('authorization'));
        $this->assertSame('secret-cert-key', $request->input('cert_key'));
        $this->assertSame('secret-senha', $request->input('senha'));
        $this->assertSame('secret-query', $request->query->get('token'));
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], TrustedProxyResolver::TRUSTED_HEADERS);

        parent::tearDown();
    }

    /**
     * @param string $peer
     * @param array $server
     * @return array Contexto do log [[REQUEST_INFO]]
     */
    private function handleAndGetLogContext(string $peer, array $server = []): array
    {
        $request = Request::create(
            '/request-log-middleware',
            'GET',
            [],
            [],
            [],
            array_merge(['REMOTE_ADDR' => $peer], $server)
        );

        $middleware = new RequestLogMiddleware();
        $middleware->handle($request, function () {
            return response()->json(['status' => 'ok']);
        });

        $logContent = file_get_contents(storage_path('logs/lumen.log'));
        preg_match('/\[\[REQUEST_INFO\]\][^{]*(\{.*\})/', $logContent, $matches);

        return json_decode($matches[1], true);
    }

    /**
     * @param string $extra
     * @return void
     */
    private function enableCloudflareProxies(string $extra = ''): void
    {
        config([
            'cloudflareProxies.enabled' => true,
            'cloudflareProxies.extra' => $extra,
        ]);
        (new CloudflareProxiesProvider(app()))->boot();
    }

    /**
     * @return void
     */
    public function testShouldLogClientIpWhenCloudflareProxiesAreDisabled(): void
    {
        config(['requestLog.allowed-data-request-server' => ['']]);

        $context = $this->handleAndGetLogContext('173.245.48.10', [
            'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
            'HTTP_CF_RAY' => 'ray-id',
        ]);

        $this->assertSame('173.245.48.10', $context['request']['client-ip']);
        $this->assertSame([], $context['request']['server']);

        $logContent = file_get_contents(storage_path('logs/lumen.log'));
        $this->assertStringNotContainsString('[[CLOUDFLARE_PROXIES]]', $logContent);
    }

    /**
     * @return void
     */
    public function testShouldLogRealClientIpAndCloudflareKeysWhenEnabled(): void
    {
        config(['requestLog.allowed-data-request-server' => ['']]);
        $this->enableCloudflareProxies();

        $context = $this->handleAndGetLogContext('173.245.48.10', [
            'HTTP_X_FORWARDED_FOR' => '198.51.100.66, 203.0.113.10',
            'HTTP_CF_RAY' => 'ray-id',
            'HTTP_CF_IPCOUNTRY' => 'BR',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.10',
        ]);

        $this->assertSame('203.0.113.10', $context['request']['client-ip']);
        $this->assertSame([
            'HTTP_CF_RAY' => 'ray-id',
            'HTTP_CF_IPCOUNTRY' => 'BR',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.10',
        ], $context['request']['server']);

        $logContent = file_get_contents(storage_path('logs/lumen.log'));
        $this->assertStringNotContainsString('[[CLOUDFLARE_PROXIES]]', $logContent);
    }

    /**
     * @return void
     */
    public function testShouldNotLogCloudflareKeysWhenServerBlockIsDisabled(): void
    {
        config(['requestLog.enable-request-server' => false]);
        $this->enableCloudflareProxies();

        $context = $this->handleAndGetLogContext('173.245.48.10', ['HTTP_CF_RAY' => 'ray-id']);

        $this->assertNull($context['request']['server']);
    }

    /**
     * @return void
     */
    public function testShouldWarnWhenCfRayComesFromUntrustedPeer(): void
    {
        $this->enableCloudflareProxies('10.0.1.0/24');

        $this->handleAndGetLogContext('198.51.100.66', ['HTTP_CF_RAY' => 'ray-id']);

        $logContent = file_get_contents(storage_path('logs/lumen.log'));
        $this->assertStringContainsString('WARNING: [[CLOUDFLARE_PROXIES]]', $logContent);
        $this->assertStringContainsString('"peer":"198.51.100.66"', $logContent);
    }

    /**
     * @return void
     */
    public function testShouldNotWarnWhenCfRayComesFromTrustedPeer(): void
    {
        $this->enableCloudflareProxies('10.0.1.0/24');

        $this->handleAndGetLogContext('10.0.1.20', [
            'HTTP_X_FORWARDED_FOR' => '203.0.113.10, 173.245.48.10',
            'HTTP_CF_RAY' => 'ray-id',
        ]);

        $logContent = file_get_contents(storage_path('logs/lumen.log'));
        $this->assertStringNotContainsString('[[CLOUDFLARE_PROXIES]]', $logContent);
    }

    /**
     * @return void
     */
    public function testShouldRedactConfiguredKeyNormalizedInRequestLogPayload(): void
    {
        putenv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS=client.secret');
        $_ENV['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS'] = 'client.secret';
        $_SERVER['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS'] = 'client.secret';

        try {
            $request = Request::create('/request-log-middleware?client.secret=secret-value&product=bi-importacao');

            $middleware = new RequestLogMiddleware();
            $middleware->handle($request, function () {
                return response()->json(['status' => 'ok']);
            });

            $logContent = file_get_contents(storage_path('logs/lumen.log'));

            $this->assertStringContainsString('[[REQUEST_INFO]]', $logContent);
            $this->assertStringContainsString('bi-importacao', $logContent);
            $this->assertStringNotContainsString('secret-value', $logContent);
            $this->assertSame('secret-value', $request->input('client_secret'));
        } finally {
            putenv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS');
            unset($_ENV['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS'], $_SERVER['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS']);
        }
    }
}
