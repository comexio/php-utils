<?php

use Illuminate\Container\Container;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Logcomex\PhpUtils\Helpers\CloudflareIpRanges;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use Logcomex\PhpUtils\Providers\CloudflareProxiesProvider;

/**
 * Class CloudflareProxiesProviderUnitTest
 */
class CloudflareProxiesProviderUnitTest extends TestCase
{
    /**
     * IP dentro de 173.245.48.0/20 (ranges oficiais da Cloudflare).
     */
    private const CLOUDFLARE_EDGE_IP = '173.245.48.10';
    private const CLOUDFLARE_EDGE_IPV6 = '2400:cb00::10';
    private const ALB_IP = '10.0.1.20';
    private const CLIENT_IP = '203.0.113.10';
    private const CLIENT_IPV6 = '2001:db8::10';
    private const FORGED_IP = '198.51.100.66';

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
     * @param array $headers
     * @return Request
     */
    private function makeRequest(string $peer, array $headers = []): Request
    {
        return Request::create('/', 'GET', [], [], [], array_merge(['REMOTE_ADDR' => $peer], $headers));
    }

    /**
     * @param string $extra
     * @param string $override
     * @return void
     */
    private function enable(string $extra = '', string $override = ''): void
    {
        config([
            'cloudflareProxies.enabled' => true,
            'cloudflareProxies.extra' => $extra,
            'cloudflareProxies.override' => $override,
        ]);
    }

    /**
     * @return void
     */
    public function testRegisterMergesDisabledDefaults(): void
    {
        $this->assertFalse(config('cloudflareProxies.enabled'));
        $this->assertSame('', config('cloudflareProxies.extra'));
        $this->assertSame('', config('cloudflareProxies.override'));
    }

    /**
     * @return void
     */
    public function testRegisterKeepsValuesDefinedByApp(): void
    {
        config(['cloudflareProxies.extra' => '10.0.9.0/24']);

        (new CloudflareProxiesProvider(app()))->register();

        $this->assertSame('10.0.9.0/24', config('cloudflareProxies.extra'));
        $this->assertFalse(config('cloudflareProxies.enabled'));
    }

    /**
     * @return void
     */
    public function testDisabledDoesNotChangeBehavior(): void
    {
        (new CloudflareProxiesProvider(app()))->boot();

        $request = $this->makeRequest(self::CLOUDFLARE_EDGE_IP, [
            'HTTP_X_FORWARDED_FOR' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $this->assertSame(self::CLOUDFLARE_EDGE_IP, $request->ip());
        $this->assertFalse($request->isSecure());
        $this->assertSame([], Request::getTrustedProxies());
    }

    /**
     * @return void
     */
    public function testLumenTrustsCloudflarePeer(): void
    {
        $this->enable();
        (new CloudflareProxiesProvider(app()))->boot();

        $request = $this->makeRequest(self::CLOUDFLARE_EDGE_IP, [
            'HTTP_X_FORWARDED_FOR' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $this->assertSame(self::CLIENT_IP, $request->ip());
        $this->assertTrue($request->isSecure());
        $this->assertSame('https', $request->getScheme());
    }

    /**
     * @return void
     */
    public function testLumenIgnoresForwardedHostAndPort(): void
    {
        $this->enable();
        (new CloudflareProxiesProvider(app()))->boot();

        $request = $this->makeRequest(self::CLOUDFLARE_EDGE_IP, [
            'HTTP_HOST' => 'app.example.com',
            'HTTP_X_FORWARDED_FOR' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'attacker.example.net',
            'HTTP_X_FORWARDED_PORT' => '8443',
        ]);

        $this->assertSame(self::CLIENT_IP, $request->ip());
        $this->assertSame('app.example.com', $request->getHost());
        $this->assertSame(443, (int) $request->getPort());
        $this->assertSame('https://app.example.com', $request->getSchemeAndHttpHost());
    }

    /**
     * @return void
     */
    public function testLumenTrustsLoadBalancerFromExtra(): void
    {
        $this->enable('10.0.1.0/24');
        (new CloudflareProxiesProvider(app()))->boot();

        $request = $this->makeRequest(self::ALB_IP, [
            'HTTP_X_FORWARDED_FOR' => self::CLIENT_IP . ', ' . self::CLOUDFLARE_EDGE_IP,
        ]);

        $this->assertSame(self::CLIENT_IP, $request->ip());
    }

    /**
     * @return void
     */
    public function testForgedValueBeforeCloudflareIsNotReturned(): void
    {
        $this->enable('10.0.1.0/24');
        (new CloudflareProxiesProvider(app()))->boot();

        $request = $this->makeRequest(self::ALB_IP, [
            'HTTP_X_FORWARDED_FOR' => self::FORGED_IP . ', ' . self::CLIENT_IP . ', ' . self::CLOUDFLARE_EDGE_IP,
        ]);

        $this->assertSame(self::CLIENT_IP, $request->ip());
    }

    /**
     * @return void
     */
    public function testUntrustedPeerHeadersAreIgnored(): void
    {
        $this->enable('10.0.1.0/24');
        (new CloudflareProxiesProvider(app()))->boot();

        $request = $this->makeRequest(self::FORGED_IP, [
            'HTTP_X_FORWARDED_FOR' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $this->assertSame(self::FORGED_IP, $request->ip());
        $this->assertFalse($request->isSecure());
    }

    /**
     * @return void
     */
    public function testIpv6PeerAndClient(): void
    {
        $this->enable();
        (new CloudflareProxiesProvider(app()))->boot();

        $request = $this->makeRequest(self::CLOUDFLARE_EDGE_IPV6, [
            'HTTP_X_FORWARDED_FOR' => self::CLIENT_IPV6,
        ]);

        $this->assertSame(self::CLIENT_IPV6, $request->ip());
    }

    /**
     * @return void
     */
    public function testOverrideReplacesPackagedRanges(): void
    {
        $this->enable('', '192.0.2.0/24');
        (new CloudflareProxiesProvider(app()))->boot();

        $fromOverride = $this->makeRequest('192.0.2.10', ['HTTP_X_FORWARDED_FOR' => self::CLIENT_IP]);
        $fromCloudflare = $this->makeRequest(self::CLOUDFLARE_EDGE_IP, ['HTTP_X_FORWARDED_FOR' => self::CLIENT_IP]);

        $this->assertSame(self::CLIENT_IP, $fromOverride->ip());
        $this->assertSame(self::CLOUDFLARE_EDGE_IP, $fromCloudflare->ip());
    }

    /**
     * @return Container
     */
    private function makeLaravelLikeContainer(): Container
    {
        $container = new Container();
        $container->instance('config', app('config'));

        return $container;
    }

    /**
     * @return void
     */
    public function testLaravelFillsTrustedProxyConfig(): void
    {
        $this->enable('10.0.1.0/24');
        (new CloudflareProxiesProvider($this->makeLaravelLikeContainer()))->boot();

        $this->assertSame(
            array_merge(CloudflareIpRanges::all(), ['10.0.1.0/24']),
            config('trustedproxy.proxies')
        );
        $this->assertSame([], Request::getTrustedProxies(), 'Laravel deve usar o middleware TrustProxies.');
    }

    /**
     * @return void
     */
    public function testLaravelKeepsProxiesDefinedByApp(): void
    {
        $this->enable();
        config(['trustedproxy.proxies' => ['10.9.9.9']]);

        (new CloudflareProxiesProvider($this->makeLaravelLikeContainer()))->boot();

        $this->assertSame(['10.9.9.9'], config('trustedproxy.proxies'));
    }

    /**
     * @return void
     */
    public function testLaravelKeepsExplicitEmptyListDefinedByApp(): void
    {
        $this->enable();
        config(['trustedproxy.proxies' => []]);

        (new CloudflareProxiesProvider($this->makeLaravelLikeContainer()))->boot();

        $this->assertSame([], config('trustedproxy.proxies'));
    }

    /**
     * @return void
     */
    public function testLaravelFillsWhenAppValueIsEmptyString(): void
    {
        $this->enable();
        config(['trustedproxy.proxies' => '']);

        (new CloudflareProxiesProvider($this->makeLaravelLikeContainer()))->boot();

        $this->assertSame(CloudflareIpRanges::all(), config('trustedproxy.proxies'));
    }

    /**
     * @return void
     */
    public function testLaravelDisabledDoesNotTouchConfig(): void
    {
        (new CloudflareProxiesProvider($this->makeLaravelLikeContainer()))->boot();

        $this->assertNull(config('trustedproxy.proxies'));
    }

    /**
     * @return void
     */
    public function testLaravelNativeTrustProxiesUsesFilledConfig(): void
    {
        if (!class_exists(TrustProxies::class)) {
            $this->markTestSkipped('Illuminate\\Http\\Middleware\\TrustProxies indisponível nesta versão do framework (Laravel < 8 usa fideloper/proxy).');
        }

        $this->enable('10.0.1.0/24');
        (new CloudflareProxiesProvider($this->makeLaravelLikeContainer()))->boot();

        $trusted = $this->makeRequest(self::ALB_IP, [
            'HTTP_X_FORWARDED_FOR' => self::FORGED_IP . ', ' . self::CLIENT_IP . ', ' . self::CLOUDFLARE_EDGE_IP,
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
        $resolved = (new TrustProxies())->handle($trusted, function (Request $request) {
            return [$request->ip(), $request->isSecure()];
        });
        $this->assertSame([self::CLIENT_IP, true], $resolved);

        $untrusted = $this->makeRequest(self::FORGED_IP, ['HTTP_X_FORWARDED_FOR' => self::CLIENT_IP]);
        $resolved = (new TrustProxies())->handle($untrusted, function (Request $request) {
            return $request->ip();
        });
        $this->assertSame(self::FORGED_IP, $resolved);
    }
}
