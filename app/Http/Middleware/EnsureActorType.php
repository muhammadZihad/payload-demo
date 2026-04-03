<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActorType
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $actorType): Response
    {
        if ($request->user()?->actor_type !== $actorType) {
            abort(Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
