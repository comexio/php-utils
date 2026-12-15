<?php

namespace Logcomex\PhpUtils\Helpers;

use Throwable;

/**
 * Class ExceptionHelper
 * @package Logcomex\PhpUtils\Helpers
 */
class ExceptionHelper
{
    /**
     * @param Throwable $exception
     * @return array
     */
    public static function exportExceptionToArray(Throwable $exception): array
    {
        if (method_exists($exception, 'toArray')) {
            return $exception->toArray();
        }

        return [
            'exception-class' => class_basename($exception),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'code' => $exception->getCode(),
        ];
    }

    /**
     * Restaura o codigo de erro (chave "token", ex.: PHU007) exportado pela exception apos o LogSanitizer,
     * pois ele nao e uma credencial. So restaura quando o valor e o proprio getToken() da exception.
     *
     * @param array $sanitized
     * @param array $original
     * @param Throwable|null $exception
     * @return array
     */
    public static function preserveErrorToken(array $sanitized, array $original, ?Throwable $exception = null): array
    {
        if (is_null($exception)
            || !method_exists($exception, 'getToken')
            || !array_key_exists('token', $original)
            || $original['token'] !== $exception->getToken()
        ) {
            return $sanitized;
        }

        $sanitized['token'] = $original['token'];

        return $sanitized;
    }
}
