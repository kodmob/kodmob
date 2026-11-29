<?php

namespace App\Core\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bütün API yanıtları: JSON Türkçe karakterleri kaçırmadan yazılır, yanıtlar
 * önbelleğe alınmaz (panel verisi kullanıcıya özeldir), tarayıcı türü tahmin etmez.
 */
final class ApiResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $response->setEncodingOptions($response->getEncodingOptions() | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (! $response->headers->has('Cache-Control') || $response->headers->get('Cache-Control') === 'no-cache, private') {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        // Sunucu süresi (açılış dahil; public/index.php LARAVEL_START): canlı sunucunun hızını ölçmek için.
        $start = defined('LARAVEL_START') ? (float) LARAVEL_START : (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));
        $response->headers->set('Server-Timing', 'app;dur='.number_format(max(0, microtime(true) - $start) * 1000, 1, '.', ''));

        return $response;
    }
}
