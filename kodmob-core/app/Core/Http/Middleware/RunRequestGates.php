<?php

namespace App\Core\Http\Middleware;

use App\Core\Http\RequestGates;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Her API isteğinde paketlerin istek kapıları, projenin geneli için (Core\Http\RequestGates; ör. lisans kilidi).
 * Modülün uçları için kapılar RequireModule'de.
 */
final class RunRequestGates
{
    public function handle(Request $request, Closure $next): Response
    {
        RequestGates::run($request);

        return $next($request);
    }
}
