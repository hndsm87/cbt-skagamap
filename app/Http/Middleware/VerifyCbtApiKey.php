<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyCbtApiKey
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKey = (string) config('cbt.api_key');
        $providedKey = (string) ($request->header('X-CBT-API-KEY') ?: $request->bearerToken() ?: '');

        if ($configuredKey === '' || $providedKey === '' || ! hash_equals($configuredKey, $providedKey)) {
            return response()->json([
                'ok' => false,
                'message' => 'API Key tidak valid.',
            ], 401);
        }

        return $next($request);
    }
}
