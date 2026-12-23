<?php

namespace Tests\Helpers;

use Logcomex\PhpUtils\Helpers\CloudflareIpRanges;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Class TrustedProxyResolverUnitTest
 */
class TrustedProxyResolverUnitTest extends TestCase
{
    /**
     * @return void
     */
    public function testDisabledReturnsEmptyList(): void
    {
        $this->assertSame([], TrustedProxyResolver::resolve(false, '10.0.1.0/24', '1.2.3.0/24'));
    }

    /**
     * @return void
     */
    public function testEnabledUsesPackagedRangesPlusExtra(): void
    {
        $proxies = TrustedProxyResolver::resolve(true, '10.0.1.0/24;10.0.2.0/24');

        foreach (CloudflareIpRanges::all() as $range) {
            $this->assertContains($range, $proxies);
        }
        $this->assertContains('10.0.1.0/24', $proxies);
        $this->assertContains('10.0.2.0/24', $proxies);
        $this->assertCount(count(CloudflareIpRanges::all()) + 2, $proxies);
    }

    /**
     * @return void
     */
    public function testOverrideReplacesPackagedRanges(): void
    {
        $proxies = TrustedProxyResolver::resolve(true, '10.0.1.0/24', '1.2.3.0/24,2606:4700::/32');

        $this->assertSame(['1.2.3.0/24', '2606:4700::/32', '10.0.1.0/24'], $proxies);
        $this->assertTrue(TrustedProxyResolver::usingOverride('1.2.3.0/24,2606:4700::/32'));
    }

    /**
     * @return array
     */
    public static function ignoredOverrideProvider(): array
    {
        return [
            'empty' => [''],
            'null' => [null],
            'wildcard' => ['*'],
            'double wildcard' => ['**'],
            'ipv4 /0' => ['0.0.0.0/0'],
            'ipv6 /0' => ['::/0'],
            'too broad' => ['1.0.0.0/8;2a06::/16'],
            'invalid' => ['abc;10.0.0.0/33;10.0.0.0/abc'],
        ];
    }

    /**
     * @param mixed $override
     * @return void
     */
    #[DataProvider('ignoredOverrideProvider')]
    public function testInvalidOverrideFallsBackToPackagedRanges($override): void
    {
        $proxies = TrustedProxyResolver::resolve(true, '', $override);

        $this->assertSame(CloudflareIpRanges::all(), $proxies);
        $this->assertFalse(TrustedProxyResolver::usingOverride($override));
    }

    /**
     * @return void
     */
    public function testOverrideDiscardsOnlyTooBroadItems(): void
    {
        $this->assertSame(
            ['1.2.3.0/24'],
            TrustedProxyResolver::parse('1.0.0.0/8;1.2.3.0/24', true)
        );
    }

    /**
     * @return void
     */
    public function testExtraKeepsInternalNetworksAndDiscardsInvalidItems(): void
    {
        $this->assertSame(
            ['10.0.0.0/8', '10.0.1.5', 'fd00::/8'],
            TrustedProxyResolver::parse(' 10.0.0.0/8 , *;**;0.0.0.0/0;::/0;10.0.0.0/33;abc;10.0.1.5;fd00::/8;10.0.0.0/8')
        );
    }

    /**
     * @return void
     */
    public function testParseAcceptsArrays(): void
    {
        $this->assertSame(['10.0.1.0/24'], TrustedProxyResolver::parse(['10.0.1.0/24', 123, null, '*']));
        $this->assertSame([], TrustedProxyResolver::parse(123));
    }

    /**
     * @return void
     */
    public function testFromConfig(): void
    {
        $this->assertFalse(TrustedProxyResolver::isEnabled());
        $this->assertSame([], TrustedProxyResolver::fromConfig());

        config([
            'cloudflareProxies.enabled' => 'true',
            'cloudflareProxies.extra' => '10.0.1.0/24',
            'cloudflareProxies.override' => '',
        ]);

        $this->assertTrue(TrustedProxyResolver::isEnabled());
        $this->assertSame(
            array_merge(CloudflareIpRanges::all(), ['10.0.1.0/24']),
            TrustedProxyResolver::fromConfig()
        );
    }
}
