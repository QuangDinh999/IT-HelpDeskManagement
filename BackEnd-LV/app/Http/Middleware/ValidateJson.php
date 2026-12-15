<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateJson
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $request->isJson() && $request->getContent() !== '') {
            $data = json_decode($request->getContent());
            if (! is_object($data) && $data !== []) {
                return ApiResponse::error(400, 'BAD_REQUEST', 'Body phải là một đối tượng JSON hợp lệ.');
            }
        }

        return $next($request);
    }
}
