<?php

namespace App\Core\Http\Middleware;

use App\Core\License\LicenseGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lisans kilidi, projenin kapsamı (Core\License; docs/lisans-kilidi-raporu.md): her API isteğinde, kilit açıkken
 * (`KODMOB_LICENSE=enforce`) panel isteğini projenin lisans durumuna göre geçirir, salt okunur yapar ya da durdurur
 * (423). Modülün kapsamı RequireModule'de.
 */
final class RequireLicense
{
    public function handle(Request $request, Closure $next): Response
    {
        LicenseGate::project($request);

        return $next($request);
    }
}
