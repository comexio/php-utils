<?php

namespace Tests\Helpers;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\RequestOptions;
use Logcomex\PhpUtils\Helpers\CredentialMaskerHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Class CredentialMaskerHelperUnitTest
 */
class CredentialMaskerHelperUnitTest extends TestCase
{
    private const SECRET = 's3cr3t-value';

    /**
     * @return array
     */
    public static function sensitiveKeysProvider(): array
    {
        return [
            ['x-infra-key'],
            ['X-Infra-Key'],
            ['x-api-key'],
            ['X-API-KEY'],
            ['apiKey'],
            ['api_key'],
            ['authorization'],
            ['Authorization'],
            ['Proxy-Authorization'],
            ['token'],
            ['access_token'],
            ['refreshToken'],
            ['password'],
            ['password_confirmation'],
            ['client_secret'],
            ['auth'],
            ['Cookie'],
        ];
    }

    /**
     * @param string $key
     * @return void
     */
    #[DataProvider('sensitiveKeysProvider')]
    public function testMaskMasksSensitiveKey(string $key): void
    {
        $response = CredentialMaskerHelper::mask([$key => self::SECRET, 'name' => 'visible']);

        $this->assertSame(CredentialMaskerHelper::MASK, $response[$key]);
        $this->assertSame('visible', $response['name']);
    }

    /**
     * @return void
     */
    public function testMaskKeepsNonSensitiveData(): void
    {
        $data = [
            'api/endpoint',
            [
                RequestOptions::HEADERS => ['x-tracer-id' => 'abc', 'Content-Type' => 'application/json'],
                RequestOptions::JSON => ['author' => 'someone', 'key' => 'value', 'total' => 10, 'active' => true],
                RequestOptions::TIMEOUT => 5,
            ],
        ];

        $this->assertSame($data, CredentialMaskerHelper::mask($data));
    }

    /**
     * @return void
     */
    public function testMaskGuzzleArguments(): void
    {
        $response = CredentialMaskerHelper::mask([
            'https://api.test/login?api_key=' . self::SECRET . '&page=2',
            [
                RequestOptions::HEADERS => [
                    'x-infra-key' => self::SECRET,
                    'Authorization' => ['Bearer ' . self::SECRET],
                    'x-tracer-id' => 'trace',
                ],
                RequestOptions::JSON => [
                    'user' => ['email' => 'a@b.c', 'password' => self::SECRET],
                ],
                RequestOptions::FORM_PARAMS => ['token' => self::SECRET, 'page' => 1],
                RequestOptions::QUERY => ['apiKey' => self::SECRET],
                RequestOptions::AUTH => ['user', self::SECRET],
                RequestOptions::MULTIPART => [
                    ['name' => 'password', 'contents' => self::SECRET],
                    ['name' => 'file', 'contents' => 'content'],
                ],
            ],
        ]);

        $this->assertStringNotContainsString(self::SECRET, json_encode($response));
        $this->assertSame('https://api.test/login?api_key=' . CredentialMaskerHelper::MASK . '&page=2', $response[0]);
        $this->assertSame('trace', $response[1][RequestOptions::HEADERS]['x-tracer-id']);
        $this->assertSame('a@b.c', $response[1][RequestOptions::JSON]['user']['email']);
        $this->assertSame(1, $response[1][RequestOptions::FORM_PARAMS]['page']);
        $this->assertSame(CredentialMaskerHelper::MASK, $response[1][RequestOptions::AUTH]);
        $this->assertSame('password', $response[1][RequestOptions::MULTIPART][0]['name']);
        $this->assertSame('content', $response[1][RequestOptions::MULTIPART][1]['contents']);
    }

    /**
     * @return array
     */
    public static function sensitiveStringsProvider(): array
    {
        $secret = self::SECRET;
        $mask = CredentialMaskerHelper::MASK;

        return [
            'json body' => [
                '{"email":"a@b.c","password":"' . $secret . '","nested":{"x-api-key":"' . $secret . '"}}',
                '{"email":"a@b.c","password":"' . $mask . '","nested":{"x-api-key":"' . $mask . '"}}',
            ],
            'form body' => [
                "grant_type=password&password={$secret}&client_secret={$secret}&scope=all",
                "grant_type=password&password={$mask}&client_secret={$mask}&scope=all",
            ],
            'query string' => [
                "/v1/items?access_token={$secret}&x-infra-key={$secret}#top",
                "/v1/items?access_token={$mask}&x-infra-key={$mask}#top",
            ],
            'encoded nested key' => [
                "user%5Bpassword%5D={$secret}&user%5Bname%5D=joe",
                "user%5Bpassword%5D={$mask}&user%5Bname%5D=joe",
            ],
            'bearer' => ["Bearer {$secret}", "Bearer {$mask}"],
            'basic' => ['Basic dXNlcjpwYXNz==', "Basic {$mask}"],
            'url userinfo' => ["https://user:{$secret}@api.test/path", "https://user:{$mask}@api.test/path"],
            'plain text' => ['api/mocked', 'api/mocked'],
            'invalid json' => ['{not json', '{not json'],
        ];
    }

    /**
     * @param string $value
     * @param string $expected
     * @return void
     */
    #[DataProvider('sensitiveStringsProvider')]
    public function testMaskString(string $value, string $expected): void
    {
        $this->assertSame($expected, CredentialMaskerHelper::mask($value));
    }

    /**
     * @return void
     */
    public function testMaskObjects(): void
    {
        $uri = new Uri('https://api.test/path?token=' . self::SECRET);
        $jsonSerializable = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['password' => 's3cr3t-value', 'name' => 'visible'];
            }
        };
        $arrayable = collect(['api_key' => self::SECRET, 'name' => 'visible']);
        $other = new \stdClass();

        $this->assertSame(
            'https://api.test/path?token=' . CredentialMaskerHelper::MASK,
            CredentialMaskerHelper::mask($uri)
        );
        $this->assertSame(
            ['password' => CredentialMaskerHelper::MASK, 'name' => 'visible'],
            CredentialMaskerHelper::mask($jsonSerializable)
        );
        $this->assertSame(
            ['api_key' => CredentialMaskerHelper::MASK, 'name' => 'visible'],
            CredentialMaskerHelper::mask($arrayable)
        );
        $this->assertSame($other, CredentialMaskerHelper::mask($other));
        $this->assertNull(CredentialMaskerHelper::mask(null));
        $this->assertSame(10, CredentialMaskerHelper::mask(10));
    }

    /**
     * @return void
     */
    public function testIsSensitiveKeyIgnoresNumericKeys(): void
    {
        $this->assertFalse(CredentialMaskerHelper::isSensitiveKey(0));
        $this->assertFalse(CredentialMaskerHelper::isSensitiveKey('author'));
        $this->assertTrue(CredentialMaskerHelper::isSensitiveKey('x-infra-key'));
    }
}
