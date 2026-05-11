<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authenticates requests from the OpenClaw automation agent.
 *
 * Accepts the key either as:
 *   X-OpenClaw-Key: <key>           (preferred for automation clients)
 *   Authorization: Bearer <key>     (fallback for tools that only support Bearer)
 *
 * Uses hash_equals() for timing-safe comparison to prevent timing attacks.
 */
class VerifyOpenClawApiKey
{
    public function handle(Request $request, Closure $next): mixed
    {
        $configuredKey = (string) config('services.openclaw.api_key');

        if ($configuredKey === '') {
            return new JsonResponse([
                'success' => false,
                'message' => 'OpenClaw API key is not configured.',
            ], 503);
        }

        $providedKey = (string) (
            $request->header('X-OpenClaw-Key')
            ?: preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization'))
        );

        if ($providedKey === '' || !hash_equals($configuredKey, $providedKey)) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Invalid OpenClaw API key.',
            ], 401);
        }

        return $next($request);
    }
}
