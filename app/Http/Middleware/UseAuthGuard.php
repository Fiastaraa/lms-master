<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menetapkan guard default request ini. Panel /super memakai super,
 * rute tenant memakai web, supaya auth()->user() tidak tertukar.
 */
class UseAuthGuard
{
    public function handle(Request $request, Closure $next, string $guard = 'web'): Response
    {
        Auth::shouldUse($guard);

        return $next($request);
    }
}
