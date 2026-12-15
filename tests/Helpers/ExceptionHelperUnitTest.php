<?php

namespace Tests\Helpers;

use Logcomex\PhpUtils\Exceptions\ApiException;
use Logcomex\PhpUtils\Helpers\ExceptionHelper;
use Logcomex\PhpUtils\Helpers\LogSanitizer;
use Tests\TestCase;

/**
 * Class ExceptionHelperUnitTest
 * @package Tests\Unit\Helpers
 */
class ExceptionHelperUnitTest extends TestCase
{
    /**
     * @var ExceptionHelper
     */
    private $helper;

    public function setUp(): void
    {
        parent::setUp();
        $this->helper = new ExceptionHelper();
    }

    /**
     * @return void
     */
    public function testExportExceptionToArrayWithArrayableException(): void
    {
        $exception = new ApiException('T01', 'Teste', 404);

        $response = $this->helper::exportExceptionToArray($exception);

        $this->assertIsArray($response);
    }

    /**
     * @return void
     */
    public function testExportExceptionToArrayWithDefaultException(): void
    {
        $exception = new \Exception('Teste', 100);

        $exceptionArray = $this->helper::exportExceptionToArray($exception);
        $this->assertIsArray($exceptionArray);
        $this->assertEquals('Exception', $exceptionArray['exception-class']);
        $this->assertEquals('Teste', $exceptionArray['message']);
        $this->assertNotNull($exceptionArray['file']);
        $this->assertNotNull($exceptionArray['line']);
    }

    /**
     * @return void
     */
    public function testPreserveErrorTokenShouldRestoreExceptionToken(): void
    {
        $exception = new ApiException('PHU-TEST-001', 'Teste');
        $original = ['token' => 'PHU-TEST-001', 'api_key' => 'secret-api-key'];
        $sanitized = ['token' => LogSanitizer::REDACTED, 'api_key' => LogSanitizer::REDACTED];

        $response = $this->helper::preserveErrorToken($sanitized, $original, $exception);

        $this->assertSame(['token' => 'PHU-TEST-001', 'api_key' => LogSanitizer::REDACTED], $response);
    }

    /**
     * @return void
     */
    public function testPreserveErrorTokenShouldKeepRedactedWhenValueIsNotTheExceptionToken(): void
    {
        $exception = new ApiException('PHU-TEST-001', 'Teste');
        $original = ['token' => 'secret-token'];
        $sanitized = ['token' => LogSanitizer::REDACTED];

        $this->assertSame($sanitized, $this->helper::preserveErrorToken($sanitized, $original, $exception));
    }

    /**
     * @return void
     */
    public function testPreserveErrorTokenShouldKeepRedactedWithoutException(): void
    {
        $original = ['token' => 'secret-token'];
        $sanitized = ['token' => LogSanitizer::REDACTED];

        $this->assertSame($sanitized, $this->helper::preserveErrorToken($sanitized, $original));
        $this->assertSame($sanitized, $this->helper::preserveErrorToken($sanitized, $original, new \Exception('Teste')));
    }

    /**
     * @return void
     */
    public function testPreserveErrorTokenShouldKeepRedactedWhenGetTokenIsNotPublic(): void
    {
        $exception = new FakeExceptionWithProtectedGetToken('Teste');
        $original = $this->helper::exportExceptionToArray($exception);
        $sanitized = LogSanitizer::sanitize($original);

        $response = $this->helper::preserveErrorToken($sanitized, $original, $exception);

        $this->assertSame(LogSanitizer::REDACTED, $response['token']);
    }
}

/**
 * Class FakeExceptionWithProtectedGetToken
 */
class FakeExceptionWithProtectedGetToken extends \Exception
{
    /**
     * @return array
     */
    public function toArray(): array
    {
        return [
            'message' => $this->getMessage(),
            'token' => $this->getToken(),
        ];
    }

    /**
     * @return string
     */
    protected function getToken(): string
    {
        return 'PHU-TEST-001';
    }
}
