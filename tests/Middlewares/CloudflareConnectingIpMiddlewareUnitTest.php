<?php

namespace Tests\Middlewares;

use Illuminate\Http\Request;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use Logcomex\PhpUtils\Middlewares\CloudflareConnectingIpMiddleware;
use Logcomex\PhpUtils\Providers\CloudflareProxiesProvider;
use Tests\TestCase;

/**
 * Class CloudflareConnectingIpMiddlewareUnitTest
 */
class CloudflareConnectingIpMiddlewareUnitTest extends TestCase
{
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
     * @param string $cloudflareIp
     * @return string IP resolvido pela Request apos o middleware
     */
    private function resolveIp(string $peer, string $cloudflareIp): string
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => $peer,
            'HTTP_CF_CONNECTING_IP' => $cloudflareIp,
        ]);

        return (new CloudflareConnectingIpMiddleware())->handle($request, function (Request $request) {
            return $request->ip();
        });
    }

    /**
     * @return void
     */
    private function enable(): void
    {
        config([
            'cloudflareProxies.enabled' => true,
            'cloudflareProxies.extra' => '10.0.1.0/24',
        ]);
        (new CloudflareProxiesProvider(app()))->boot();
    }

    /**
     * @return void
     */
    public function testDisabledKeepsPeer(): void
    {
        $this->assertSame('173.245.48.10', $this->resolveIp('173.245.48.10', '203.0.113.10'));
    }

    /**
     * @return void
     */
    public function testTrustedPeerUsesCfConnectingIp(): void
    {
        $this->enable();

        $this->assertSame('203.0.113.10', $this->resolveIp('173.245.48.10', '203.0.113.10'));
        $this->assertSame('2001:db8::10', $this->resolveIp('10.0.1.20', '2001:db8::10'));
    }

    /**
     * @return void
     */
    public function testUntrustedPeerIgnoresCfConnectingIp(): void
    {
        $this->enable();

        $this->assertSame('198.51.100.66', $this->resolveIp('198.51.100.66', '203.0.113.10'));
    }

    /**
     * @return void
     */
    public function testInvalidCfConnectingIpIsIgnored(): void
    {
        $this->enable();

        $this->assertSame('173.245.48.10', $this->resolveIp('173.245.48.10', 'not-an-ip'));
    }
}
