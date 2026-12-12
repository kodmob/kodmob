<?php

namespace App\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kronolojik akış (`cursor`): sayfa numarası yerine imleç (`since` / `before=<kimlik>`, "daha fazla"); yanıt en çok
 * Bounded::MAX satır. Değişiklik akışı (`changes`), bildirimler, mesajlar, sosyal akış, app'teki listeler. Testlerde
 * ListContract denetler.
 */
final class Cursor
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
