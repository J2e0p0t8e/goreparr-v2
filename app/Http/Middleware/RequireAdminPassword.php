<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get('goreparr_authenticated') === true) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['error' => 'Authentification requise.'], 401);
        }

        return redirect()->route('login');
    }
}
