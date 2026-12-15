<?php

namespace Tests\Middlewares;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Logcomex\PhpUtils\Exceptions\SecurityException;
use Logcomex\PhpUtils\Helpers\TrustedProxyResolver;
use Logcomex\PhpUtils\Middlewares\AllowedHostsMiddleware;
use Logcomex\PhpUtils\Providers\CloudflareProxiesProvider;
use Tests\Middlewares\Fakes\FakeDnsAllowedHostsMiddleware;
use Tests\TestCase;

/**
 * Class AllowedHostsMiddlewareUnitTest
 */
class AllowedHostsMiddlewareUnitTest extends TestCase
{
    /**
     * @return void
     */
    public function testHandlerSuccess(): void
    {
        config([
            'app.allowed-hosts' => '',
        ]);
        $response = $this->call('get', '/allowed-hosts-middleware');
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode(), "Middleware is not working!");

        config([
            'app.allowed-hosts' => 'http://localhost',
        ]);
        $response = $this->call('get', '/allowed-hosts-middleware');
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode(), "Middleware is not working!");
    }

    /**
     * @return void
     */
    public function testHandlerFailure(): void
    {
        config([
            'app.allowed-hosts' => 'myfakehost.com',
        ]);
        $response = $this->call('get', '/allowed-hosts-middleware');
        $this->assertEquals(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode(), "Middleware is not working!");
    }

    /**
     * @return void
     */
    public function testCheckByHostname(): void
    {
        $middleware = new AllowedHostsMiddleware();

        $requestFake = new Request();
        $requestFake->server->set('REMOTE_ADDR', '127.0.0.1');
        $response = $middleware->checkByHostname($requestFake, ['http://localhost']);

        $this->assertNotNull($response);
        $this->assertIsBool($response);
        $this->assertTrue($response);

        $requestFake = new Request();
        $requestFake->server->set('REMOTE_ADDR', '0.0.0.0');
        $response = $middleware->checkByHostname($requestFake, ['http://localhost']);

        $this->assertNotNull($response);
        $this->assertIsBool($response);
        $this->assertFalse($response);
    }

    /**
     * @return void
     */
    public function testCheckByIp(): void
    {
        $middleware = new AllowedHostsMiddleware();

        $requestFake = new Request();
        $requestFake->server->set('REMOTE_ADDR', '127.0.0.1');
        $response = $middleware->checkByIp($requestFake, ['127.0.0.1']);

        $this->assertIsBool($response);
        $this->assertNotNull($response);
        $this->assertTrue($response);

        $requestFake = new Request();
        $requestFake->server->set('REMOTE_ADDR', '0.0.0.0');
        $response = $middleware->checkByHostname($requestFake, ['187.0.0.5']);

        $this->assertIsBool($response);
        $this->assertNotNull($response);
        $this->assertFalse($response);
    }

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
     * @param array $server
     * @return Request
     */
    private function makeRequest(string $peer, array $server = []): Request
    {
        return Request::create('/', 'GET', [], [], [], array_merge(['REMOTE_ADDR' => $peer], $server));
    }

    /**
     * @return void
     */
    public function testCheckByHostnameDeniesUnconfirmedPtr(): void
    {
        $middleware = new FakeDnsAllowedHostsMiddleware();
        $middleware->ptr = ['198.51.100.66' => 'partner.example.com'];
        $middleware->forward = ['partner.example.com' => ['192.0.2.10']];

        $this->assertFalse(
            $middleware->checkByHostname($this->makeRequest('198.51.100.66'), ['http://partner.example.com'])
        );
    }

    /**
     * @return void
     */
    public function testCheckByHostnameAllowsConfirmedPtr(): void
    {
        $middleware = new FakeDnsAllowedHostsMiddleware();
        $middleware->ptr = ['192.0.2.10' => 'partner.example.com'];
        $middleware->forward = ['partner.example.com' => ['192.0.2.9', '192.0.2.10']];

        $this->assertTrue(
            $middleware->checkByHostname($this->makeRequest('192.0.2.10'), ['http://partner.example.com'])
        );
    }

    /**
     * @return void
     */
    public function testCheckByHostnameAllowsConfirmedIpv6Ptr(): void
    {
        $middleware = new FakeDnsAllowedHostsMiddleware();
        $middleware->ptr = ['2001:db8::10' => 'partner.example.com'];
        $middleware->forward = ['partner.example.com' => ['2001:0db8:0000:0000:0000:0000:0000:0010']];

        $this->assertTrue(
            $middleware->checkByHostname($this->makeRequest('2001:db8::10'), ['http://partner.example.com'])
        );
    }

    /**
     * @return void
     */
    public function testCheckByHostnameDeniesWhenThereIsNoPtr(): void
    {
        $middleware = new FakeDnsAllowedHostsMiddleware();

        $this->assertFalse($middleware->checkByHostname($this->makeRequest('192.0.2.10'), ['http://192.0.2.10']));
    }

    /**
     * @return void
     */
    public function testHandleChecksIpBeforeReverseDns(): void
    {
        config(['app.allowed-hosts' => 'http://partner.example.com;192.0.2.10']);
        $middleware = new FakeDnsAllowedHostsMiddleware();

        $response = $middleware->handle($this->makeRequest('192.0.2.10'), function () {
            return 'OK';
        });

        $this->assertSame('OK', $response);
        $this->assertSame([], $middleware->reverseLookups);
    }

    /**
     * @return void
     */
    public function testHandleDeniesUnconfirmedPtr(): void
    {
        config(['app.allowed-hosts' => 'http://partner.example.com']);
        $middleware = new FakeDnsAllowedHostsMiddleware();
        $middleware->ptr = ['198.51.100.66' => 'partner.example.com'];

        $this->expectException(SecurityException::class);

        $middleware->handle($this->makeRequest('198.51.100.66'), function () {
            return 'OK';
        });
    }

    /**
     * @return void
     */
    public function testCheckByHostnameUsesForwardedSchemeWhenCloudflareProxiesAreEnabled(): void
    {
        config(['cloudflareProxies.enabled' => true]);
        (new CloudflareProxiesProvider(app()))->boot();

        $middleware = new FakeDnsAllowedHostsMiddleware();
        $middleware->ptr = ['192.0.2.10' => 'partner.example.com'];
        $middleware->forward = ['partner.example.com' => ['192.0.2.10']];

        $request = $this->makeRequest('173.245.48.10', [
            'HTTP_X_FORWARDED_FOR' => '192.0.2.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $this->assertFalse($middleware->checkByHostname($request, ['http://partner.example.com']));
        $this->assertTrue($middleware->checkByHostname($request, ['https://partner.example.com']));
        $this->assertSame(['192.0.2.10', '192.0.2.10'], $middleware->reverseLookups);
    }
}
