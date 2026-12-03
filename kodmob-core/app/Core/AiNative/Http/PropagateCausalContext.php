<?php

namespace App\Core\AiNative\Http;

use App\Core\AiNative\CausalContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Her API isteğinde nedensellik iz kimliğini (`trace_id` ve `causal_parent_id`)
 * başlatır, yanıta `X-Kodmob-Trace-Id` başlığıyla yansıtır ve istek sonunda temizler.
 */
final class PropagateCausalContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $actorId = $user ? 'usr_'.$user->getAuthIdentifier() : null;
        $traceId = $request->header('X-Kodmob-Trace-Id');
        $parentId = $request->header('X-Kodmob-Causal-Parent');

        CausalContext::begin(
            traceId: is_string($traceId) ? $traceId : null,
            causalParentId: is_string($parentId) ? $parentId : null,
            actorType: $user ? 'human' : 'system',
            actorId: $actorId,
            userId: $user ? (int) $user->getAuthIdentifier() : null,
        );

        try {
            $response = $next($request);
            $response->headers->set('X-Kodmob-Trace-Id', CausalContext::traceId());

            return $response;
        } finally {
            CausalContext::reset();
        }
    }
}
