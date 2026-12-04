<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyBotToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('goreparr.bot_api_token');
        if ($expected === '') {
            return $next($request);
        }

        $provided = $request->header('X-Bot-Token') ?: $request->bearerToken() ?: $request->query('token');

        if (!is_string($provided) || !hash_equals($expected, $provided)) {
            return response()->json([
                'error' => 'Unauthorized bot token.',
            ], 401);
        }

        return $next($request);
    }
}
