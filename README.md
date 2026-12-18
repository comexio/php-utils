# php-utils

PHP Utilities for Laravel/Lumen

## Installation 

```sh
cd /path/to/your/project
composer require logcomex/php-utils
```

## Utilities Packages

 - Contracts
 - Exceptions
 - Functionalities
 - Handlers
 - Helpers
 - Loggers
 - Logs
 - Middlewares
 - Providers
 - Singletons

## Contracts

> Have all the contracts (interfaces) used by the php-utils classes and other that you can use in your project.
  
## Exceptions  

> Have all the exceptions used by the php-utils classes. 
> And others that you can use in your project to segregate your errors types .

#### ApiException

> You can use for all exceptions in 400 range http code

``` php
ApiException(string $token,
			string $message, 
			int $httpCode = Response::HTTP_BAD_REQUEST, 
			Exception $previous = null)  
```
| Visibility | Function		  | Return Type |
| ---------- | -------------- | ----------- |
| public 	 | getHttpCode    | int 		|
| public 	 | getToken		  | string 		|
| public 	 | __toString     | string 		|
| public 	 | toArray 		  | array 		|
| public 	 | toJson 		  | string 		|

#### BadImplementationException

> This exception means that a situation has been overlooked or incorrectly done by the developer.

``` php
BadImplementationException(string $token,
            string $message,
			int $httpCode = Response::HTTP_INTERNAL_SERVER_ERROR, 
			Exception $previous = null)  
```
| Visibility | Function		  | Return Type |
| ---------- | -------------- | ----------- |
| public 	 | getHttpCode    | int 		|
| public 	 | getToken		  | string 		|
| public 	 | __toString     | string 		|
| public 	 | toArray 		  | array 		|
| public 	 | toJson 		  | string 		|

#### SecurityException

> This exception serves to point out some security problem in your application.

``` php
SecurityException(string $token,
			string $message, 
			int $httpCode = Response::HTTP_FORBIDDEN, 
			Exception $previous = null)  
```
| Visibility | Function		  | Return Type |
| ---------- | -------------- | ----------- |
| public 	 | getHttpCode    | int 		|
| public 	 | getToken		  | string 		|
| public 	 | __toString     | string 		|
| public 	 | toArray 		  | array 		|
| public 	 | toJson 		  | string 		|

#### UnavailableServiceException

> This exception serves to point out that your or other application is unavailable.

``` php
UnavailableServiceException(string $token,
			string $message, 
			int $httpCode = Response::HTTP_FORBIDDEN, 
			Exception $previous = null)  
```
| Visibility | Function		  | Return Type |
| ---------- | -------------- | ----------- |
| public 	 | getHttpCode    | int 		|
| public 	 | getToken		  | string 		|
| public 	 | getService	  | string 		|
| public 	 | __toString     | string 		|
| public 	 | toArray 		  | array 		|
| public 	 | toJson 		  | string 		|

## Functionalities  

> They're a pack of traits that can be useful in your code  

#### PropertiesExporterFunctionality

> You can use this functionality to export an array with you class properties

``` php
public static function properties(): array  
```

#### PropertiesAttacherFunctionality

> You can use this functionality to attach in your class properties the values passed in the parameter.
> >   **Note:** To uses this functionality, you need use the PropertiesExporterFunctionality in the class.

``` php
public function attachValues(array $values): void
```
| Exception  | Reason |
| ---------- | ----------- |
| BadImplementationException | When you don't use PropertiesExporterFunctionality |

#### ValuesExporterToArrayFunctionality

> You can use this functionality to easily get all the properties of class in an array.
> >   **Note:** To uses this functionality, you need to do two things:
> >  1. The class must implement Illuminate\Contracts\Support\Arrayable.
> >  2. The class must use PropertiesExporterFunctionality.

``` php
public function toArray()  
```
| Exception  | Reason |
| ---------- | ----------- |
| BadImplementationException | When yout don't implement the the Arrayable contract |
| BadImplementationException | When you don't use PropertiesExporterFunctionality |

#### ValuesExporterToJsonFunctionality

> You can use this functionality to easily get all the properties of class in a Json.
> >   **Note:** To uses this functionality, you need to do two things:
> >  1. The class must implement Illuminate\Contracts\Support\Jsonable.
> >  2. The class must use PropertiesExporterFunctionality.

``` php
public function toJson()  
```
| Exception  | Reason |
| ---------- | ----------- |
| BadImplementationException | When yout don't implement the the Jsonable contract |
| BadImplementationException | When you don't use PropertiesExporterFunctionality |

## Helpers  

> They're a pack of Helpers classes and traits.

#### EnumHelper

> It's a trait that provide some utilities to your Enumerators classes.

| Visibility | Function | Return Type | Purpose |
| :--- | :--- | :--- |:--- |
| public 	 | all | array | Get all the constants of your Enumerator |

``` php
use Logcomex\PhpUtils\Helpers\EnumHelper;

class ProductEnum
{
	user EnumHelper;
	public const EXAMPLE = 'example';
	public const EXAMPLE2 = 'example2';
}

$allProducts = ProductEnum::all();
```

#### LogSanitizer

> It's a helper that recursively redacts sensitive keys (e.g. `authorization`, `token`, `password`) from data before it is logged.

> Besides the built-in keys, you can add application-specific sensitive keys through the env variable below (comma separated).
> They are merged with the built-in list, so the default behaviour is preserved.
> Keys containing `.` or spaces are also matched in encoded query/body strings and URL query strings, where PHP's `parse_str` normalizes them to `_` (e.g. a key configured as `client.secret` redacts `client_secret`).
> For input already parsed by PHP (e.g. `$request->all()`), use `LogSanitizer::sanitizeParsedInput()`, which applies the same normalized matching. `RequestLogMiddleware` and `ResponseTimeLogMiddleware` already do it.
> Private and protected properties of objects cast to array are also matched by their property name.

| Env Variable | Type | Description |
| ---------- | -------------- | ----------- |
| PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS | string | Extra sensitive keys to redact, separated by comma (e.g. `jwt_token,senhaRede`) |

``` php
use Logcomex\PhpUtils\Helpers\LogSanitizer;

// With PHP_UTILS_LOG_SANITIZER_SENSITIVE_KEYS="jwt_token,senhaRede"
LogSanitizer::sanitize([
    'jwt_token' => 'secret', // becomes [REDACTED]
    'product' => 'bi-importacao',
]);
```

## Loggers

> The idea of this package is provide all the Loggers classes.

### LogcomexLogger

> Using this class you can easily provide a log template, that is very important to integrate with Datadog.
> The context of every level (`info`, `error`, `debug` and `severe`) is sanitized by `LogSanitizer`, so sensitive keys (e.g. `api_key`, `x-api-key`, `token`) are redacted before being written, including inside DTOs and nested payloads. The error code exported by the package exceptions (`token`, e.g. `PHU007`) is kept, since it is not a credential.
``` php
// bootstrap/app.php

$app->register(Logcomex\PhpUtils\Providers\LogcomexLoggerProvider::class);

$app->withFacades(true, [
    Logcomex\PhpUtils\Facades\Logger::class => 'Logger',
]);

Logger::info('TOKEN-001', ['reason' => 'test',]);
```

## Middlewares  

> They're a pack of Middleware classes.

#### AuthenticateMiddleware

> It is a class that provides authentication verification. 
> You'll need a AuthProvider configured in your application to use this Middleware.

``` php
// bootstrap/app.php
$app->register(Your\Provider\AuthServiceProvider::class);

// Using in global mode
$app->middleware([
    Logcomex\PhpUtils\Middlewares\AuthenticateMiddleware::class,
]);

// Or, by specific route
$app->routeMiddleware([
    'auth' => Logcomex\PhpUtils\Middlewares\AuthenticateMiddleware::class,
]);
```

#### RequestLogMiddleware

> It is a class that provides a log for each request in your api.
> You can choose what you gonna print in the log, such as: request-header, request-server, request-payload,
> response-header, response-content, response-time, and trace-id.
> All logged data is sanitized by `LogSanitizer`, so sensitive values are redacted before being written (e.g. `authorization`/`HTTP_AUTHORIZATION`, `x-api-key`/`HTTP_X_API_KEY`, `QUERY_STRING`, and payload keys such as `token`, `senha`, `certificate_password` and `cert_key`). The original request data is not modified.
> The log always includes `request.client-ip`, the client IP resolved by the request (`$request->ip()`). Behind trusted proxies (see [CloudflareProxiesProvider](#cloudflareproxiesprovider)) it is the real client IP, while `REMOTE_ADDR` keeps the immediate peer.
> When `CloudflareProxiesProvider` is enabled, the `HTTP_CF_RAY`, `HTTP_CF_IPCOUNTRY` and `HTTP_CF_CONNECTING_IP` server keys are also logged (even if they are not in `REQUEST_LOGGER_ALLOWED_DATA_REQUEST_SERVER`), and a warning is logged when a request with a `CF-Ray` header comes from a peer outside the trusted proxies list.
> <br><br> The .env configuration:

| Env Variable | Type		  | Description |
| ---------- | -------------- | ----------- |
| REQUEST_LOGGER_ENABLE_REQUEST_HEADER | boolean | Print in the log, the request header information |
| REQUEST_LOGGER_ENABLE_REQUEST_SERVER | boolean | Print in the log, the request server information |
| REQUEST_LOGGER_ENABLE_REQUEST_PAYLOAD | boolean | Print in the log, the request payload information |
| REQUEST_LOGGER_ENABLE_RESPONSE_HEADER | boolean | Print in the log, the response header information |
| REQUEST_LOGGER_ENABLE_RESPONSE_CONTENT | boolean | Print in the log, the response content information |
| REQUEST_LOGGER_ENABLE_RESPONSE_TIME | boolean | Print in the log, the response execution time information |
| REQUEST_LOGGER_ALLOWED_DATA_REQUEST_SERVER | string | If has data in this variable, the middleware gonna print just the infos requested in this setting |

``` php
// config/requestLog.php
return [
    'enable-request-header' => env('REQUEST_LOGGER_ENABLE_REQUEST_HEADER', true),
    'enable-request-server' => env('REQUEST_LOGGER_ENABLE_REQUEST_SERVER', true),
    'enable-request-payload' => env('REQUEST_LOGGER_ENABLE_REQUEST_PAYLOAD', true),
    'enable-response-header' => env('REQUEST_LOGGER_ENABLE_RESPONSE_HEADER', true),
    'enable-response-content' => env('REQUEST_LOGGER_ENABLE_RESPONSE_CONTENT', true),
    'enable-response-time' => env('REQUEST_LOGGER_ENABLE_RESPONSE_TIME', true),
    'allowed-data-request-server' => explode(';', env('REQUEST_LOGGER_ALLOWED_DATA_REQUEST_SERVER', '')),
];


// bootstrap/app.php
$app->configure('requestLog');

// Using in global mode
$app->middleware([
    Logcomex\PhpUtils\Middlewares\TracerMiddleware::class, // If you gonna use tracer, it must be above the requestlog
    Logcomex\PhpUtils\Middlewares\RequestLogMiddleware::class, // And after trace, you need the request log
]);
```

#### ResponseTimeLogMiddleware

> It is a class that registers the response time of each request in your api.
> You can choose what request will be measured through calling the middleware by route.
> The `endpoint` and `payload` sent to `ResponseTimeLog` are sanitized by `LogSanitizer` (query string and payload sensitive keys are redacted). The original request data is not modified.

First of all, you have to define the framework start time globally before requiring anything in your bootstrap:

``` php
// bootstrap/app.php
if (!defined('GLOBAL_FRAMEWORK_START')) {
    define('GLOBAL_FRAMEWORK_START', microtime(true));
}
```

Configuration:

> Your app config has to contain the key 'api-name', which will be used by this middleware for identifying what API the response time belongs to.

``` php
// bootstrap/app.php
$app->configure('app');
```

Usage:

> It is IMPORTANT that you call this middleware as the first one, so the response time calc can be the most accurate as possible.

``` php
// Using in global mode
$app->middleware([
    Logcomex\PhpUtils\Middlewares\ResponseTimeLogMiddleware::class,
]);

// Using in specific routes
$app->routeMiddleware([
    'response-time-log' => Logcomex\PhpUtils\Middlewares\ResponseTimeLogMiddleware::class,
]);
Route::group(
    [
        'prefix' => 'example',
        'middleware' => ['response-time-log'],
    ],
    function () {
        Route::get('responseTimeLog', 'ExampleClassName@exampleMethodName');
    });
```

#### TracerMiddleware

> It is a class that provides tracer functionality for your api.
> So your log can use this value and the HttpHelper.
> You must create a tracer config file in config folder. 
> We recommend uses this middleware as global, and the first one in middlewares chain.

``` php
// config/tracer.php
return [
    'headersToPropagate' => explode(';', env('TRACER_HEADERS_TO_PROPAGATE')),
];


// bootstrap/app.php
$app->configure('tracer');

// Using in global mode
$app->middleware([
    Logcomex\PhpUtils\Middlewares\TracerMiddleware::class,
    // the other middlewares
]);

// Or, by specific route
$app->routeMiddleware([
    'tracer' => Logcomex\PhpUtils\Middlewares\TracerMiddleware::class,
]);
```

#### AccreditedApiKeysMiddleware

> It is a class that provides a first level of security for your api. The best analogy is that middleware
> is your "API guest list". <br> <br>
> You need to register a configuration file called accreditedApiKeys, with all 
> the api-keys that can request your api. <br> <br>
> Therefore, if the request does not contain the x-infra-key header or a allowed value, the API denies the request 
> with the security exception. <br> <br>
> It is recommended to use as a global middleware, and if you need to avoid this middleware for some routes, just 
> insert into the public route group.

``` php
// config/accreditedApiKeys.php
return [
    'api-1' => env('API_1_X_API_KEY'),
    'api-2' => env('API_2_X_API_KEY'),
    'api-3' => env('API_3_X_API_KEY'),
];


// bootstrap/app.php
$app->configure('accreditedApiKeys');

// Using in global mode
$app->middleware([
    Logcomex\PhpUtils\Middlewares\AccreditedApiKeysMiddleware::class,
]);


// routes/api.php
$router->group(['prefix' => 'public',], function () use ($router) {
    $router->get('test', 'Controller@test');// this route does not need x-infra-key validation
});
```

#### AllowedHostsMiddleware

> It is a class that allows only the hosts listed in the `allowed-hosts` key of `config/app.php` (separated by `;`). An empty list allows every request.
> Each entry can be an IP (compared with `$request->getClientIp()`) or `scheme://hostname`. The hostname is obtained by reverse DNS and is accepted only if it resolves back to the same IP (forward-confirmed reverse DNS), so a PTR record alone is not enough.
> The IP check runs first; the reverse DNS lookup only happens when the IP is not in the list.
> Behind trusted proxies (see [CloudflareProxiesProvider](#cloudflareproxiesprovider)) the IP is the real client IP and the scheme follows `X-Forwarded-Proto`, so requests through the proxy usually arrive as `https`: list the `https://` variant of the hostnames as well.

``` php
// config/app.php
return [
    'allowed-hosts' => env('ALLOWED_HOSTS', ''), // e.g. "192.0.2.10;https://partner.example.com"
];

// bootstrap/app.php
$app->routeMiddleware([
    'allowed-hosts' => Logcomex\PhpUtils\Middlewares\AllowedHostsMiddleware::class,
]);
```

#### CloudflareConnectingIpMiddleware

> Optional. Use it only if a proxy between Cloudflare and the application overwrites the `X-Forwarded-For` header instead of appending to it.
> When `CloudflareProxiesProvider` is enabled and the immediate peer is a trusted proxy, it uses the `CF-Connecting-IP` header as the client IP: the `X-Forwarded-For` header of the `Request` is replaced by it.
> `REMOTE_ADDR` is kept, so the peer stays trusted and `X-Forwarded-Proto` is still honored by `isSecure()` and `getScheme()`. `$_SERVER` is not changed.
> It must be the first global middleware (before `TrustProxies` on Laravel), and it must not be combined with `'*'` as trusted proxies in the application (any peer would be able to set the client IP).
> Requirement: the application and every proxy listed in `PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA` must accept traffic only from Cloudflare (e.g. security groups restricted to the Cloudflare ranges, authenticated origin pulls or a tunnel). Unlike `X-Forwarded-For`, `CF-Connecting-IP` does not carry the chain of hops, so anyone who reaches a trusted proxy directly can set the client IP.

``` php
// bootstrap/app.php
$app->middleware([
    Logcomex\PhpUtils\Middlewares\CloudflareConnectingIpMiddleware::class, // first one
    // ...
]);
```

## Providers

> The idea of this package is provide some providers.
> For a better understanding: [Lumen Providers](https://lumen.laravel.com/docs/6.x/providers)

### LogcomexLoggerProvider

> You have to use this provider when you're using the Logger Facade.

``` php
// bootstrap/app.php

$app->register(Logcomex\PhpUtils\Providers\LogcomexLoggerProvider::class);
```

### CloudflareProxiesProvider

> It configures the trusted proxies of the application, so that `$request->ip()`, `isSecure()` and `getScheme()` reflect the real client when the application is behind Cloudflare (and, optionally, a load balancer or tunnel).
> The trusted list is made of the official Cloudflare ranges, shipped with the package in `resources/cloudflare-ips.json`, plus the proxies of your environment (`PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA`).
> Only `X-Forwarded-For` and `X-Forwarded-Proto` are trusted, and only when the immediate peer is in that list; otherwise they are ignored and `$request->ip()` returns the peer itself.
> `X-Forwarded-Host` and `X-Forwarded-Port` are never trusted: Cloudflare forwards them as sent by the client, so trusting them would let anyone change the host and port seen by the application (URLs, redirects). The original `Host` header is preserved by Cloudflare, and the port follows the scheme.

> It is **disabled by default**: nothing changes until `PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_ENABLED=true`, so each application can enable it per environment.

| Env Variable | Type | Description |
| ---------- | -------------- | ----------- |
| PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_ENABLED | boolean | Enables the trusted proxies configuration (default `false`) |
| PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA | string | IPs/CIDRs of the proxies between Cloudflare and the application (e.g. load balancer subnets or tunnel), separated by `;` or `,`. Added to the list |
| PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_OVERRIDE | string | Emergency only. If filled, replaces the packaged Cloudflare ranges. Ignored if empty or invalid |

> Validation rules:
> - `*`, `**`, `0.0.0.0/0`, `::/0` and invalid items are always discarded.
> - `PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_OVERRIDE` items broader than `/12` (IPv4) or `/28` (IPv6) are discarded.
> - Only list in `PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA` the hops between Cloudflare and the application. Never the whole private network: any host inside a trusted range can set the client IP through `X-Forwarded-For`.
> - Trusting Cloudflare ranges assumes that the origin only accepts traffic coming from your own Cloudflare zone (e.g. authenticated origin pulls or a tunnel).

``` dotenv
PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_ENABLED=true
PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA=192.0.2.0/24;198.51.100.0/24
```

**Lumen** (no package auto-discovery):

``` php
// bootstrap/app.php
$app->register(Logcomex\PhpUtils\Providers\CloudflareProxiesProvider::class);
```

**Laravel**: the provider is registered by package auto-discovery, and the package config (`cloudflareProxies`) is merged automatically, so only the env variables are needed.
> The provider fills `config('trustedproxy.proxies')`, which is read by the `TrustProxies` middleware (`fideloper/proxy` or the native one), only when the application does not define its own value (`null` or empty string). An explicit `[]` set by the application is kept. To let the package manage it:
> - Laravel 10 and older: keep `$proxies` empty in `App\Http\Middleware\TrustProxies`, and keep the middleware registered in the global stack (before `RequestLogMiddleware`, if it is global).
> - Laravel 11+: do not call `$middleware->trustProxies(at: ...)` in `bootstrap/app.php`.
>
> On Laravel the trusted headers come from the application's `TrustProxies` middleware, not from the package, which cannot enforce them. Before enabling, restrict them to `X-Forwarded-For` and `X-Forwarded-Proto`, for the reason above (the framework defaults include `X-Forwarded-Host` and `X-Forwarded-Port`):

``` php
use Illuminate\Http\Request;

// Laravel 10 and older: App\Http\Middleware\TrustProxies
protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

// Laravel 11+: bootstrap/app.php (headers only, no "at", so the package list is kept)
->withMiddleware(function (Middleware $middleware) {
    $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
})
```

> Notes:
> - Changing the env variables (including disabling) requires a deploy/restart: run `config:cache` again on Laravel, or restart the PHP workers.
> - `$_SERVER['REMOTE_ADDR']` is not changed: read the client IP with `$request->ip()`, never from `$_SERVER` or raw headers (`X-Forwarded-For`, `Client-IP`).
> - `TrustedProxyResolver::usingOverride(config('cloudflareProxies.override'))` tells whether the override is in use. Expose it only in internal checks, never in a public endpoint.

## Singletons  

> They're a pack of Singleton classes.

#### TracerSingleton

> It is a class that provides the tracer value.

## Unit Tests Coverage

Master <br>
[![codecov](https://codecov.io/gh/comexio/php-utils/branch/master/graph/badge.svg)](https://codecov.io/gh/comexio/php-utils)

## TODO

 - [ ] HttpHelper Doc
 - [ ] TokenHelper Doc
 - [ ] Handlers Package Doc
	 - [ ] ExceptionHandler Doc
 - [ ] Logs Package Doc
	 - [ ] RequestLog Doc
 - [ ] Middlewares Package Doc
	 - [ ] AllowedHostsMiddleware Doc
	 - [ ] CorsMiddleware Doc

## Contributing  
  
- Open an issue first to discuss potential changes/additions.
- Open a pull request, you need two approvals and tests need to pass Travis CI.
