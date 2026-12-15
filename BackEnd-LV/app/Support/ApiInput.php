<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class ApiInput
{
    public static function body(Request $request): array
    {
        return $request->isJson() ? $request->json()->all() : $request->request->all();
    }

    public static function attributes(array $body, array $fields): array
    {
        return collect(Arr::only($body, $fields))
            ->mapWithKeys(fn ($value, $field) => [Str::snake($field) => $value])->all();
    }
}
