<?php

namespace App\Core\Http\Middleware;

use App\Core\Http\CursorQuery;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Liste sözleşmesinin bekçisi (yalnızca testlerde; canlıda hiçbir şey yapmaz). `items` dizisi döndüren her başarılı
 * GET yanıtı:
 *
 * - `paged` ucundan geliyorsa ListResult biçiminde olmalı (`total`, `page`, `per_page`);
 * - `cursor` (kronolojik akış) ucundan geliyorsa CursorResult biçiminde (`next`), en çok CursorQuery::MAX_LIMIT satır;
 * - `bounded` (sınırlı küme) ucundan geliyorsa en çok Bounded::MAX satır;
 * - üçü de değilse test düşer: uç sayfalanmalı ya da gerekçesiyle sınırlı küme / akış sayılmalı.
 *
 * Böylece yeni bir liste ucu (çatıda ya da pakette) sayfasız kalamaz; test takımı her ucu zaten çağırıyor. Projenin
 * kendi uçları (`App\Project`) denetlenmez: işaretlemek projenin kararı.
 */
final class ListContract
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethod('GET') || ! $response instanceof JsonResponse || ! $response->isSuccessful() || ! app()->runningUnitTests()) {
            return $response;
        }
        $data = $response->getData(true);
        if (! is_array($data) || ! array_key_exists('items', $data) || ! is_array($data['items']) || ! array_is_list($data['items'])) {
            return $response;
        }
        $route = $request->route();
        if ($route === null || str_starts_with((string) $route->getActionName(), 'App\\Project\\')) {
            return $response;
        }
        $middleware = array_map(static fn ($m) => is_string($m) ? $m : '', $route->gatherMiddleware());
        $has = static fn (string $alias, string $class) => (bool) array_filter($middleware, static fn (string $m) => $m === $alias || str_starts_with($m, $alias.':') || $m === $class || str_starts_with($m, $class.':'));
        $where = 'GET /'.ltrim($route->uri(), '/');
        if ($has('paged', Paged::class)) {
            $missing = array_diff(['total', 'page', 'per_page'], array_keys($data));
            if ($missing !== []) {
                throw new \LogicException("{$where}: sayfalı liste yanıtında ".implode(', ', $missing).' yok (ListResult döndürün).');
            }
        } elseif ($has('cursor', Cursor::class)) {
            if (! array_key_exists('next', $data)) {
                throw new \LogicException("{$where}: akış yanıtında next yok (CursorResult döndürün).");
            }
            if (count($data['items']) > CursorQuery::MAX_LIMIT) {
                throw new \LogicException("{$where}: ".count($data['items']).' satır döndürdü (akış dilimi en çok '.CursorQuery::MAX_LIMIT.').');
            }
        } elseif ($has('bounded', Bounded::class)) {
            if (count($data['items']) > Bounded::MAX) {
                throw new \LogicException("{$where}: ".count($data['items']).' satır döndürdü (sınırlı küme ve akış en çok '.Bounded::MAX.'); uç sayfalanmalı.');
            }
        } else {
            throw new \LogicException("{$where}: liste ucu sayfasız. Büyüyebilen liste `paged` (ListQuery + ListResult), büyüyemeyen küme gerekçesiyle `bounded`, kronolojik akış `cursor`.");
        }

        return $response;
    }
}
