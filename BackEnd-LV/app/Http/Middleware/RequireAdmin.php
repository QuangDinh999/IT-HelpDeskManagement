<?php

namespace App\Http\Middleware;

use App\Models\RoleName;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()->hasRole(RoleName::Admin), 403);

        return $next($request);
    }
}
