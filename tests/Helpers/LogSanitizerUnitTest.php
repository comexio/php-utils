<?php

namespace Tests\Helpers;

use Logcomex\PhpUtils\Helpers\LogSanitizer;
use Tests\TestCase;

/**
 * Class LogSanitizerUnitTest
 */
class LogSanitizerUnitTest extends TestCase
{
    public function testShouldRedactSensitiveKeysRecursively(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'base_url' => 'api-auth.homol.logcomex.io',
            'payload' => [
                'http://api-auth.homol.logcomex.io/api/check-token',
                [
                    'headers' => [
                        'x-infra-key' => 'da945b22-0000-0000-0000-000000000000',
                        'authorization' => 'Bearer secret',
                        'use-old-response' => 0,
                    ],
                    'json' => [
                        'email' => 'user-email@logcomex.com',
                        'token' => 'secret-token',
                        'product' => 'bi-importacao',
                    ],
                ],
            ],
        ]);

        $this->assertSame('api-auth.homol.logcomex.io', $sanitized['base_url']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['payload'][1]['headers']['x-infra-key']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['payload'][1]['headers']['authorization']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['payload'][1]['json']['email']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['payload'][1]['json']['token']);
        $this->assertSame('bi-importacao', $sanitized['payload'][1]['json']['product']);
        $this->assertEquals(0, $sanitized['payload'][1]['headers']['use-old-response']);
    }

    public function testShouldRedactRegardlessOfCase(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'X-Infra-Key' => 'secret',
            'Authorization' => 'Bearer secret',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['X-Infra-Key']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['Authorization']);
    }

    public function testShouldRedactSensitiveKeysInsideObject(): void
    {
        $payload = new \stdClass();
        $payload->token = 'secret-token';
        $payload->product = 'bi-importacao';

        $sanitized = LogSanitizer::sanitize(['json' => $payload]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['json']['token']);
        $this->assertSame('bi-importacao', $sanitized['json']['product']);
    }

    public function testShouldNotChangeNonSensitiveContext(): void
    {
        $context = [
            'base_url' => 'api-auth.homol.logcomex.io',
            'http_url_request_out' => '/api/check-token',
            'request_time' => 0.374,
        ];

        $this->assertSame($context, LogSanitizer::sanitize($context));
    }

    public function testShouldRedactSensitiveQueryParametersFromUrl(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'https://api-auth.homol.logcomex.io/api/check-token?token=secret-token&product=bi-importacao',
        ]);

        $this->assertStringNotContainsString('secret-token', $sanitized[0]);
        $this->assertStringContainsString('token=', $sanitized[0]);
        $this->assertStringContainsString('product=bi-importacao', $sanitized[0]);
    }

    public function testShouldRedactGuzzleAuthOption(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'auth' => ['service-user', 'secret-password'],
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['auth']);
    }

    public function testShouldRedactSecretsInsideJsonStringBody(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'body' => '{"token":"secret-token","product":"bi-importacao"}',
        ]);

        $decoded = json_decode($sanitized['body'], true);

        $this->assertSame(LogSanitizer::REDACTED, $decoded['token']);
        $this->assertSame('bi-importacao', $decoded['product']);
    }

    public function testShouldFailClosedWhenJsonLikeStringCannotBeDecoded(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'body' => '{"token":"secret-token"',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['body']);
    }
}
