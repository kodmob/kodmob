<?php

namespace App\Core\Http\Middleware;

use App\Core\Http\CursorQuery;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kronolojik akış (`cursor`, `cursor:30`: varsayılan dilim boyu): sayfa numarası yerine imleç. Sorgu (`cursor`,
 * `limit`) bir kez okunur ve doğrulanır (CursorQuery::strict; hatalı değer 422); uç onu CursorQuery::fromRequest ile
 * alır, yanıtı CursorResult kurar: `{ items, next }` (`next` null ise son dilim; istemci "Daha fazla" ile
 * `?cursor=<next>` ister). Bildirimler, duyurular, mesajlar, sosyal akış, siparişlerim. Testlerde ListContract denetler.
 */
final class Cursor
{
    public function handle(Request $request, Closure $next, string $limit = '20'): Response
    {
        $request->attributes->set(CursorQuery::class, CursorQuery::strict($request, max(1, (int) $limit)));

        return $next($request);
    }
}
