<?php

namespace Tests\Helpers;

use Logcomex\PhpUtils\Helpers\LogSanitizer;
use Tests\TestCase;

/**
 * Class LogSanitizerUnitTest
 */
class LogSanitizerUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->unsetEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS');
    }

    protected function tearDown(): void
    {
        $this->unsetEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS');
        parent::tearDown();
    }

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

    public function testShouldRedactSensitiveQueryParametersFromRelativeUri(): void
    {
        $sanitized = LogSanitizer::sanitize([
            '/api/check-token?token=secret-token&product=bi-importacao',
        ]);

        $this->assertStringNotContainsString('secret-token', $sanitized[0]);
        $this->assertStringContainsString('product=bi-importacao', $sanitized[0]);
    }

    public function testShouldStripCredentialsFromUrl(): void
    {
        $sanitized = LogSanitizer::sanitizeUrl('https://alice:secret-password@example.test/private');

        $this->assertSame('https://example.test/private', $sanitized);
        $this->assertStringNotContainsString('secret-password', $sanitized);
    }

    public function testShouldStripCredentialsFromUrlWithQuery(): void
    {
        $sanitized = LogSanitizer::sanitizeUrl(
            'https://alice:secret-password@example.test/private?token=secret-token&product=x'
        );

        $this->assertStringNotContainsString('secret-password', $sanitized);
        $this->assertStringNotContainsString('secret-token', $sanitized);
        $this->assertStringContainsString('product=x', $sanitized);
    }

    public function testShouldRedactGuzzleAuthOption(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'auth' => ['service-user', 'secret-password'],
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['auth']);
    }

    public function testShouldRedactMultipartPartWithSensitiveName(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'multipart' => [
                ['name' => 'token', 'contents' => 'secret-token'],
                ['name' => 'product', 'contents' => 'bi-importacao'],
            ],
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['multipart'][0]['contents']);
        $this->assertSame('bi-importacao', $sanitized['multipart'][1]['contents']);
    }

    public function testShouldRedactSensitiveKeysFromEncodedQueryString(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'query' => 'token=secret-token&product=bi-importacao',
        ]);

        $this->assertStringNotContainsString('secret-token', $sanitized['query']);
        $this->assertStringContainsString('product=bi-importacao', $sanitized['query']);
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

    public function testShouldFailClosedWhenJsonLikeStringHasLeadingWhitespace(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'body' => '  {"token":"secret-token"',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['body']);
    }

    public function testShouldRedactExtraSensitiveKeysDefinedInEnv(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', 'jwt_token,senhaRede');

        $sanitized = LogSanitizer::sanitize([
            'jwt_token' => 'secret-jwt',
            'senhaRede' => 'secret-network-password',
            'product' => 'bi-importacao',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['jwt_token']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['senhaRede']);
        $this->assertSame('bi-importacao', $sanitized['product']);
    }

    public function testShouldMergeExtraSensitiveKeysRegardlessOfCaseAndSpaces(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', ' JWT_Token , senhaRede ');

        $sanitized = LogSanitizer::sanitize([
            'JWT_TOKEN' => 'secret',
            'SenhaRede' => 'secret',
            'authorization' => 'Bearer secret',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['JWT_TOKEN']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['SenhaRede']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['authorization']);
    }

    public function testShouldNotRedactExtraKeysWhenEnvIsNotDefined(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'jwt_token' => 'secret-jwt',
            'product' => 'bi-importacao',
        ]);

        $this->assertSame('secret-jwt', $sanitized['jwt_token']);
        $this->assertSame('bi-importacao', $sanitized['product']);
    }

    public function testShouldIgnoreEmptyEntriesInEnv(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', 'jwt_token,,  ,senhaRede');

        $sanitized = LogSanitizer::sanitize([
            'jwt_token' => 'secret',
            'product' => 'bi-importacao',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['jwt_token']);
        $this->assertSame('bi-importacao', $sanitized['product']);
    }

    public function testShouldRedactDotNotationKeyFromUrlQuery(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', 'client.secret');

        $sanitized = LogSanitizer::sanitize([
            'https://example.test/login?client.secret=secret123&product=bi-importacao',
        ]);

        $this->assertStringNotContainsString('secret123', $sanitized[0]);
        $this->assertStringContainsString('product=bi-importacao', $sanitized[0]);
    }

    public function testShouldRedactDotNotationKeyFromEncodedQueryAndBody(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', 'client.secret');

        $sanitized = LogSanitizer::sanitize([
            'query' => 'client.secret=secret123&product=bi-importacao',
            'body' => 'client.secret=secret123&product=bi-importacao',
        ]);

        $this->assertStringNotContainsString('secret123', $sanitized['query']);
        $this->assertStringNotContainsString('secret123', $sanitized['body']);
        $this->assertStringContainsString('product=bi-importacao', $sanitized['query']);
    }

    public function testShouldRedactSpaceNotationKeyFromEncodedQuery(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', 'client secret');

        $sanitized = LogSanitizer::sanitize([
            'query' => 'client+secret=secret123&product=bi-importacao',
        ]);

        $this->assertStringNotContainsString('secret123', $sanitized['query']);
    }

    public function testShouldKeepExactNameMatchingForArraysAndJson(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', 'client.secret');

        $sanitized = LogSanitizer::sanitize([
            'client.secret' => 'dot-secret',
            'client_secret' => 'underscore-secret',
            'payload' => '{"client.secret":"dot-secret","client_secret":"underscore-secret"}',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['client.secret']);
        $this->assertSame('underscore-secret', $sanitized['client_secret']);

        $decoded = json_decode($sanitized['payload'], true);
        $this->assertSame(LogSanitizer::REDACTED, $decoded['client.secret']);
        $this->assertSame('underscore-secret', $decoded['client_secret']);
    }

    public function testShouldRedactServerHeaderKeys(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'HTTP_X_API_KEY' => 'secret-api-key',
            'HTTP_AUTHORIZATION' => 'Bearer secret-authorization',
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['HTTP_X_API_KEY']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['HTTP_AUTHORIZATION']);
        $this->assertSame('application/json', $sanitized['HTTP_ACCEPT']);
    }

    public function testShouldSanitizeServerQueryString(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'QUERY_STRING' => 'token=secret-token&product=bi-importacao',
        ]);

        $this->assertStringNotContainsString('secret-token', $sanitized['QUERY_STRING']);
        $this->assertStringContainsString('product=bi-importacao', $sanitized['QUERY_STRING']);
    }

    public function testShouldRedactAdditionalBuiltInKeys(): void
    {
        $sanitized = LogSanitizer::sanitize([
            'senha' => 'secret-senha',
            'certificate_password' => 'secret-certificate-password',
            'cert_key' => 'secret-cert-key',
            'product' => 'bi-importacao',
        ]);

        $this->assertSame(LogSanitizer::REDACTED, $sanitized['senha']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['certificate_password']);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized['cert_key']);
        $this->assertSame('bi-importacao', $sanitized['product']);
    }

    public function testSanitizeParsedInputShouldRedactConfiguredKeyNormalizedByParseStr(): void
    {
        $this->setEnv('PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS', 'client.secret');

        // $request->all() ja recebe client.secret normalizado pelo PHP como client_secret.
        $sanitized = LogSanitizer::sanitizeParsedInput([
            'client_secret' => 'secret-value',
            'nested' => ['client_secret' => 'nested-secret-value'],
            'product' => 'bi-importacao',
        ]);

        $this->assertSame([
            'client_secret' => LogSanitizer::REDACTED,
            'nested' => ['client_secret' => LogSanitizer::REDACTED],
            'product' => 'bi-importacao',
        ], $sanitized);
    }

    public function testShouldRedactPrivateAndProtectedPropertiesFromArrayCast(): void
    {
        $sanitized = LogSanitizer::sanitize((array) new FakeObjectWithHiddenCredentials());

        $this->assertSame(LogSanitizer::REDACTED, $sanitized["\0" . FakeObjectWithHiddenCredentials::class . "\0api_key"]);
        $this->assertSame(LogSanitizer::REDACTED, $sanitized["\0*\0token"]);
        $this->assertSame('CONTAINER', $sanitized['type']);
    }

    private function setEnv(string $key, string $value): void
    {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    private function unsetEnv(string $key): void
    {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }
}

/**
 * Class FakeObjectWithHiddenCredentials
 */
class FakeObjectWithHiddenCredentials
{
    /**
     * @var string
     */
    public $type = 'CONTAINER';

    /**
     * @var string
     */
    protected $token = 'secret-protected-token';

    /**
     * @var string
     */
    private $api_key = 'secret-private-api-key';
}
