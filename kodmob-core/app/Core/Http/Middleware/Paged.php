<?php

namespace App\Core\Http\Middleware;

use App\Core\Http\ListQuery;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sayfalı liste ucu (`paged`, `paged:50`: varsayılan sayfa boyu). Sorgu (`page`, `per_page`, `sort`, `order`, `q`,
 * süzgeçler) bir kez okunur ve doğrulanır (ListQuery::strict; hatalı değer 422); uç onu ListQuery::fromRequest ile
 * alır. Yanıt liste sözleşmesine uymalıdır (ListResult: `items`, `total`, `page`, `per_page`; testlerde ListContract
 * denetler).
 *
 * Sınırlı küme listesi (roller, diller, menüler…: kimsenin elle yüzlercesini eklemeyeceği) `bounded` ile işaretlenir.
 * `items` döndüren GET ucu bu ikisinden biri olmadan testlerde geçmez.
 */
final class Paged
{
    public function handle(Request $request, Closure $next, string $perPage = '20'): Response
    {
        $request->attributes->set(ListQuery::class, ListQuery::strict($request, max(1, (int) $perPage)));

        return $next($request);
    }
}
