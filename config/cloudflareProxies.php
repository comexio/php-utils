<?php

/**
 * Configuracao de proxies confiaveis (Cloudflare + proxies do ambiente).
 * Mesclada pelo CloudflareProxiesProvider via mergeConfigFrom: o app so declara as envs.
 * Desativada por padrao: nada muda ate PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_ENABLED=true.
 */
return [
    'enabled' => filter_var(env('PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'extra' => env('PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_EXTRA', ''),
    'override' => env('PHP_UTILS_CLOUDFLARE_TRUSTED_PROXIES_OVERRIDE', ''),
];
