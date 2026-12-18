<?php

namespace Tests\Helpers;

use Logcomex\PhpUtils\Helpers\CloudflareIpRanges;
use RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Class CloudflareIpRangesUnitTest
 */
class CloudflareIpRangesUnitTest extends TestCase
{
    /**
     * @var array
     */
    private $tempFiles = [];

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    /**
     * @return void
     */
    public function testPackagedFileExistsInsidePackageRoot(): void
    {
        $this->assertFileExists(CloudflareIpRanges::path());
        $this->assertStringEndsWith('/resources/cloudflare-ips.json', CloudflareIpRanges::path());
    }

    /**
     * @return void
     */
    public function testPackagedFileIsValid(): void
    {
        $data = CloudflareIpRanges::loadFile(CloudflareIpRanges::path());

        $this->assertNotEmpty($data['ipv4_cidrs']);
        $this->assertNotEmpty($data['ipv6_cidrs']);
        $this->assertNotEmpty($data['source']);
    }

    /**
     * @return void
     */
    public function testAllReturnsIpv4AndIpv6Ranges(): void
    {
        $ranges = CloudflareIpRanges::all();

        $this->assertContains('173.245.48.0/20', $ranges);
        $this->assertContains('2400:cb00::/32', $ranges);
        $this->assertNotNull(CloudflareIpRanges::verifiedAt());
    }

    /**
     * @return void
     */
    public function testMissingFileThrowsException(): void
    {
        $this->expectException(RuntimeException::class);

        CloudflareIpRanges::loadFile(__DIR__ . '/not-found.json');
    }

    /**
     * @return array
     */
    public static function invalidContentProvider(): array
    {
        return [
            'invalid json' => ['{invalid'],
            'empty object' => ['{}'],
            'empty ipv4' => ['{"ipv4_cidrs": [], "ipv6_cidrs": ["2400:cb00::/32"]}'],
            'ipv4 /0' => ['{"ipv4_cidrs": ["0.0.0.0/0"]}'],
            'ipv6 /0' => ['{"ipv4_cidrs": ["173.245.48.0/20"], "ipv6_cidrs": ["::/0"]}'],
            'ipv4 too broad' => ['{"ipv4_cidrs": ["1.0.0.0/8"]}'],
            'ipv6 too broad' => ['{"ipv4_cidrs": ["173.245.48.0/20"], "ipv6_cidrs": ["2a06::/27"]}'],
            'item without prefix' => ['{"ipv4_cidrs": ["173.245.48.1"]}'],
            'prefix out of range' => ['{"ipv4_cidrs": ["173.245.48.0/33"]}'],
            'wrong family' => ['{"ipv4_cidrs": ["2400:cb00::/32"]}'],
            'wildcard' => ['{"ipv4_cidrs": ["*"]}'],
            'non string item' => ['{"ipv4_cidrs": [123]}'],
        ];
    }

    /**
     * @param string $content
     * @return void
     */
    #[DataProvider('invalidContentProvider')]
    public function testInvalidContentThrowsException(string $content): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cf-ips-');
        $this->tempFiles[] = $path;
        file_put_contents($path, $content);

        $this->expectException(RuntimeException::class);

        CloudflareIpRanges::loadFile($path);
    }
}
