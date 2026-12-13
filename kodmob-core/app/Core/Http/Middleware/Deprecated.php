<?php

namespace App\Core\Http\Middleware;

use App\Core\Support\Deprecations;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Kullanımdan kalkan uç (`deprecated:<anahtar>`, anahtar Core\Support\Deprecations::entries()'te): istek yine
 * karşılanır, kullanıldığı Sistem Sağlığı › Eski kullanım'da görünür; sözleşmede ve OpenAPI'de `deprecated`.
 */
final class Deprecated
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        $response = $next($request);
        try {
            Deprecations::seen($key, $request->method().' /'.($request->route()?->uri() ?? $request->path()));
        } catch (Throwable) {
            // Kayıt yazılamazsa istek yine de yanıtlanır.
        }

        return $response;
    }
}
