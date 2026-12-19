<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Rutas web de RecetAPP
|--------------------------------------------------------------------------
| Frontend Angular y API Laravel comparten dominio y carpeta:
|  - /api/* y el health check /up los resuelve Laravel.
|  - Las imágenes subidas se sirven desde storage/app/private/images a través
|    de /storage/{path} (sin public/storage ni enlace simbólico).
|  - El resto de GET (la raíz, /login, /home, /reset-password, etc.) sirve el
|    build de Angular (public/index.html), generado por scripts/build.sh.
|  - Si todavía no hay build (trabajo local sin compilar o tests), la raíz
|    devuelve el JSON informativo.
*/

$serveFrontend = function () {
    $index = public_path('index.html');

    if (is_file($index)) {
        return response()->file($index, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    return response()->json([
        'name' => 'RecetAPP',
        'environment' => env('APP_ENV'),
        'description' => 'API y SPA de RecetAPP en un único dominio.',
        'author' => 'Carlos Manuel de la Cruz Romero',
        'app' => config('app.url'),
        'debug' => env('APP_DEBUG'),
    ], 200);
};

// Imágenes subidas (perfiles y recetas), fuera de public/.
Route::get('/storage/{path}', function (string $path) {
    if (
        $path === ''
        || str_contains($path, '..')
        || str_contains($path, '\\')
        || str_starts_with($path, '/')
    ) {
        abort(404);
    }

    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], true)) {
        abort(404);
    }

    $disk = Storage::disk('images');
    if (!$disk->exists($path)) {
        abort(404);
    }

    return response()->file($disk->path($path), [
        'Cache-Control' => 'public, max-age=86400',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->where('path', '.*');

Route::get('/', $serveFrontend);

// Cualquier ruta GET del SPA (path location de Angular). Se excluyen:
//  - rutas de Laravel: /api, /sanctum, /up, /storage, script y limpiar-todo;
//  - rutas con extensión de fichero (p. ej. /composer.json, /vendor/...,
//    /storage/logs/laravel.log o un asset que falte): 404, nunca index.html.
Route::get('/{any}', $serveFrontend)
    ->where('any', '^(?!api(?:/|$)|sanctum(?:/|$)|up$|storage(?:/|$)|script(?:/|$)|limpiar-todo$)(?!.*\.[A-Za-z0-9]+$).*$');
