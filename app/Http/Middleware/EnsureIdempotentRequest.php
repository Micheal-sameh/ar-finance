<?php

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyException;
use App\Services\IdempotencyService;
use App\Support\Idempotency\IdempotentRequest;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `idempotent`: goes last in every signed-in route group, after `auth`,
 * `active` and `tenant`, so a replay is only given to someone still allowed in.
 */
class EnsureIdempotentRequest
{
    public function __construct(private readonly IdempotencyService $idempotency) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $idempotent = IdempotentRequest::fromRequest($request);

            return $idempotent === null ? $next($request) : $this->idempotency->run($idempotent, $request, $next);
        } catch (IdempotencyException $e) {
            if ($request->header('X-Inertia') || ! $request->expectsJson()) {
                return back(303)->with('error', $e->getMessage());
            }

            return response()->json(['message' => $e->getMessage()], $e->getCode());
        }
    }
}
