<?php

namespace Tests\Middlewares;

use Exception;
use Illuminate\Http\Request;
use Logcomex\PhpUtils\Middlewares\RequestLogMiddleware;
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
