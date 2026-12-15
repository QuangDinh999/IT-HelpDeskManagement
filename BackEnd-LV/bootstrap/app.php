<?php

use App\Http\Middleware\AuthenticateJwt;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\ValidateJson;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            if (app()->environment('local', 'testing')) {
                require __DIR__.'/../routes/docs.php';
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [ValidateJson::class]);
        $middleware->alias(['jwt' => AuthenticateJwt::class, 'admin' => RequireAdmin::class]);
        $middleware->trimStrings(except: ['newPassword', 'newPasswordConfirmation', 'currentPassword']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(ApiException::class);
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/v1', 'api/v1/*')) {
                return null;
            }

            return match (true) {
                $exception instanceof UniqueConstraintViolationException => ApiResponse::error(422, 'VALIDATION_ERROR', 'Giá trị phải là duy nhất.'),
                $exception instanceof QueryException && in_array(substr((string) $exception->getCode(), 0, 2), ['22', '23'], true) => ApiResponse::error(422, 'INVALID_DATA', 'Cơ sở dữ liệu không chấp nhận dữ liệu này.'),
                $exception instanceof InvalidFormatException => ApiResponse::error(422, 'INVALID_DATE', 'Không đọc được ngày giờ.'),
                $exception instanceof AuthorizationException => ApiResponse::error(403, 'ACCESS_DENIED', 'Bạn không có quyền thực hiện thao tác này.'),
                $exception instanceof HttpExceptionInterface => ApiResponse::httpError($exception),
                default => ApiResponse::error(500, 'INTERNAL_SERVER_ERROR', 'Đã xảy ra lỗi nội bộ.'),
            };
        });
    })->create();
