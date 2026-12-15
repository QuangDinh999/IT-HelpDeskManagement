<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ApiResponse
{
    public static function data(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data, 'timestamp' => now()->toIso8601String()], $status);
    }

    public static function page(LengthAwarePaginator $paginator, string $resource): JsonResponse
    {
        return response()->json([
            'data' => $resource::collection($paginator->items()),
            'page' => [
                'number' => $paginator->currentPage() - 1,
                'size' => $paginator->perPage(),
                'totalElements' => $paginator->total(),
                'totalPages' => (int) ceil($paginator->total() / $paginator->perPage()),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public static function error(int $status, string $code, string $message, array $errors = []): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'code' => $code,
            'message' => $message,
            'errors' => $errors,
            'path' => request()->getPathInfo(),
            'timestamp' => now()->toIso8601String(),
        ], $status);
    }

    public static function httpError(HttpExceptionInterface $exception): JsonResponse
    {
        [$code, $message] = match ($exception->getStatusCode()) {
            400 => ['BAD_REQUEST', 'Không đọc được request.'],
            401 => ['UNAUTHENTICATED', 'Access token không hợp lệ hoặc đã hết hạn.'],
            403 => ['ACCESS_DENIED', 'Bạn không có quyền thực hiện thao tác này.'],
            404 => ['NOT_FOUND', 'Không tìm thấy tài nguyên.'],
            405 => ['METHOD_NOT_ALLOWED', 'Phương thức HTTP không được hỗ trợ.'],
            413 => ['PAYLOAD_TOO_LARGE', 'Dung lượng tải lên vượt giới hạn máy chủ. Hãy chọn file Word tối đa 10 MB.'],
            429 => ['TOO_MANY_REQUESTS', 'Bạn đã gửi quá nhiều yêu cầu.'],
            default => ['INTERNAL_SERVER_ERROR', 'Đã xảy ra lỗi nội bộ.'],
        };

        return self::error($exception->getStatusCode(), $code, $message)->withHeaders($exception->getHeaders());
    }
}
