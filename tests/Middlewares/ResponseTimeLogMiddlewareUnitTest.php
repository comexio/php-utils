<?php

namespace Tests\Middlewares;

use Illuminate\Http\Request;
use Logcomex\PhpUtils\Dto\ResponseTimePayloadDto;
use Logcomex\PhpUtils\Enumerators\ErrorEnum;
use Logcomex\PhpUtils\Exceptions\BadImplementationException;
use Logcomex\PhpUtils\Helpers\LogSanitizer;
use Logcomex\PhpUtils\Middlewares\ResponseTimeLogMiddleware;
use Tests\TestCase;

/**
 * Class ResponseTimeLogMiddlewareUnitTest
 */
class ResponseTimeLogMiddlewareUnitTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        config([
            'app.api-name' => 'fakeApi',
        ]);

        app()->bind('ResponseTimeLog', function (): ResponseTimeLogFake {
            return new ResponseTimeLogFake();
        });
    }

    public function testRequestWithoutApiName(): void
    {
        if (!defined('GLOBAL_FRAMEWORK_START')) {
            define('GLOBAL_FRAMEWORK_START', microtime(true));
        }

        config([
            'app.api-name' => null,
        ]);

        $response = $this->get('/response-time-log-middleware');
        $this->assertResponseStatus(500);
        $this->assertInstanceOf(BadImplementationException::class, $response->response->exception);
        $this->expectExceptionToken($response->response->exception, ErrorEnum::PHU007);
    }

    public function testRequestUsingMiddleware_ShouldReturnJsonWithSpecificContent(): void
    {
        $this->get('/response-time-log-middleware');
        $this->assertJsonStringEqualsJsonString(
            '["Request should spend more than 2 seconds."]',
            $this->response->getContent()
        );
    }

    public function testRequestUsingMiddlewareWithoutGlobalFrameworkStart(): void
    {
        $this->get('/response-time-log-middleware');
        $this->shouldReturnJson();

        if (!defined('GLOBAL_FRAMEWORK_START')) {
            $this->assertNull($this->response->headers->get('response-time-log'));
        }
    }

    public function testRequestUsingMiddlewareWithGlobalFrameworkStart(): void
    {
        if (!defined('GLOBAL_FRAMEWORK_START')) {
            define('GLOBAL_FRAMEWORK_START', microtime(true));
        }

        $this->get('/response-time-log-middleware');
        $this->shouldReturnJson();
        $this->assertGreaterThan(2, $this->response->headers->get('response-time-log'));
    }

    public function testShouldNotLeakSensitiveDataInResponseTimeLog(): void
    {
        if (!defined('GLOBAL_FRAMEWORK_START')) {
            define('GLOBAL_FRAMEWORK_START', microtime(true));
        }

        $request = Request::create(
            '/response-time-log-middleware?api_key=secret-query&product=bi-importacao',
            'POST',
            [
                'api_key' => 'secret-api-key',
                'password' => 'secret-password',
                'type' => 'CONTAINER',
            ]
        );

        $middleware = new ResponseTimeLogMiddleware();
        $middleware->handle($request, function () {
            return response()->json(['status' => 'ok']);
        });

        $savedDto = ResponseTimeLogFake::$lastSaved;

        $this->assertInstanceOf(ResponseTimePayloadDto::class, $savedDto);
        $this->assertStringNotContainsString('secret-query', $savedDto->endpoint);
        $this->assertStringContainsString('product=bi-importacao', $savedDto->endpoint);
        $this->assertSame(LogSanitizer::REDACTED, $savedDto->payload['api_key']);
        $this->assertSame(LogSanitizer::REDACTED, $savedDto->payload['password']);
        $this->assertSame('CONTAINER', $savedDto->payload['type']);
        $this->assertSame('secret-api-key', $request->input('api_key'));
        $this->assertSame('secret-query', $request->query->get('api_key'));
    }

    public function testShouldRedactConfiguredKeyNormalizedInResponseTimeLogPayload(): void
    {
        if (!defined('GLOBAL_FRAMEWORK_START')) {
            define('GLOBAL_FRAMEWORK_START', microtime(true));
        }

        putenv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS=client.secret');
        $_ENV['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS'] = 'client.secret';
        $_SERVER['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS'] = 'client.secret';

        try {
            $request = Request::create('/response-time-log-middleware?client.secret=secret-value&product=bi-importacao');

            $middleware = new ResponseTimeLogMiddleware();
            $middleware->handle($request, function () {
                return response()->json(['status' => 'ok']);
            });

            $savedDto = ResponseTimeLogFake::$lastSaved;

            $this->assertSame(LogSanitizer::REDACTED, $savedDto->payload['client_secret']);
            $this->assertSame('bi-importacao', $savedDto->payload['product']);
            $this->assertStringNotContainsString('secret-value', $savedDto->endpoint);
            $this->assertSame('secret-value', $request->input('client_secret'));
        } finally {
            putenv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS');
            unset($_ENV['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS'], $_SERVER['PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS']);
        }
    }
}

/**
 * Class ResponseTimeLogFake
 */
class ResponseTimeLogFake
{
    /**
     * @var ResponseTimePayloadDto|null
     */
    public static $lastSaved;

    public function save(ResponseTimePayloadDto $responseTimePayloadDto): void
    {
        self::$lastSaved = $responseTimePayloadDto;
    }
}
