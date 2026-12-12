<?php

namespace App\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sınırlı küme listesi (`bounded`): sayfasız, bütün satırlar `{ items }` ile döner. Yalnızca büyüyemeyen kümeler
 * (roller, diller, menüler, ayar tanımları, modüller, alt siteler…); rota tanımının yanında gerekçesi yazılır.
 * Büyüyebilen liste `paged`'dir. Testlerde ListContract denetler (sınırlı küme de en çok MAX satır).
 */
final class Bounded
{
    public const MAX = 500;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
