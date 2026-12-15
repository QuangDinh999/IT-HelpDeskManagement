<?php

use Illuminate\Support\Facades\Route;

Route::prefix('docs')->group(function () {
    Route::view('/', 'swagger')->name('docs.index');
    Route::get('openapi.yaml', fn () => response()->file(base_path('docs/openapi.yaml'), [
        'Content-Type' => 'application/yaml; charset=utf-8',
    ]))->name('docs.openapi');
    Route::get('swagger-ui/{asset}', function (string $asset) {
        $headers = [
            'swagger-ui.css' => 'text/css; charset=utf-8',
            'swagger-ui-bundle.js' => 'application/javascript; charset=utf-8',
        ];
        abort_unless(isset($headers[$asset]), 404);

        return response()->file(base_path('vendor/swagger-api/swagger-ui/dist/'.$asset), [
            'Content-Type' => $headers[$asset],
        ]);
    })->name('docs.asset');
});
