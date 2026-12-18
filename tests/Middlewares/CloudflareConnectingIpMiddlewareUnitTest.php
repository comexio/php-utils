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
     * @param array $server
     * @return Request Request vista pelo proximo middleware
     */
    private function runMiddleware(array $server): Request
    {
        $request = Request::create('/', 'GET', [], [], [], $server);

        return (new CloudflareConnectingIpMiddleware())->handle($request, function (Request $request) {
            return $request;
        });
    }

    /**
     * @return void
     */
    public function testTrustedPeerKeepsRemoteAddrAndSchemeFromForwardedProto(): void
    {
        $this->enable();

        $request = $this->runMiddleware([
            'REMOTE_ADDR' => '173.245.48.10',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $this->assertSame('203.0.113.10', $request->ip());
        $this->assertSame('173.245.48.10', $request->server->get('REMOTE_ADDR'));
        $this->assertTrue($request->isSecure());
        $this->assertSame('https', $request->getScheme());
    }

    /**
     * @return void
     */
    public function testTrustedPeerReplacesForwardedForChain(): void
    {
        $this->enable();

        $request = $this->runMiddleware([
            'REMOTE_ADDR' => '10.0.1.20',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.10',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.66, 10.0.1.30',
        ]);

        $this->assertSame('203.0.113.10', $request->ip());
        $this->assertSame('203.0.113.10', $request->headers->get('X-Forwarded-For'));
    }

    /**
     * @return void
     */
    public function testUntrustedPeerKeepsForwardedForHeader(): void
    {
        $this->enable();

        $request = $this->runMiddleware([
            'REMOTE_ADDR' => '198.51.100.66',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.10',
            'HTTP_X_FORWARDED_FOR' => '192.0.2.1',
        ]);

        $this->assertSame('198.51.100.66', $request->ip());
        $this->assertSame('192.0.2.1', $request->headers->get('X-Forwarded-For'));
    }

    /**
     * Fluxo Laravel: o middleware roda antes do TrustProxies, que le a lista do config.
     *
     * @return void
     */
    public function testLaravelTrustProxiesAfterMiddlewareKeepsHttps(): void
    {
        if (!class_exists(\Illuminate\Http\Middleware\TrustProxies::class)) {
            $this->markTestSkipped('TrustProxies nativo indisponivel nesta versao do illuminate/http.');
        }

        config([
            'cloudflareProxies.enabled' => true,
            'trustedproxy.proxies' => TrustedProxyResolver::resolve(true),
        ]);

        $request = $this->runMiddleware([
            'REMOTE_ADDR' => '173.245.48.10',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $resolved = (new \Illuminate\Http\Middleware\TrustProxies())->handle($request, function (Request $request) {
            return [$request->ip(), $request->isSecure()];
        });

        $this->assertSame(['203.0.113.10', true], $resolved);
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
