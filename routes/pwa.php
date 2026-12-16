<?php

use Illuminate\Support\Facades\Route;

// Rute statis PWA tanpa middleware `web` agar request latar `/sw.js`, `/workbox-*.js`,
// dan `/manifest.webmanifest` tidak menjalankan StartSession atau menimpa `session('_previous.url')`.
Route::get('/manifest.webmanifest', function () {
    $path = public_path('manifest.webmanifest');
    if (! file_exists($path)) {
        $path = public_path('build/manifest.webmanifest');
    }
    if (! file_exists($path)) {
        return response()->json([], 404);
    }

    return response()->file($path, [
        'Content-Type' => 'application/manifest+json',
        'Cache-Control' => 'public, max-age=3600',
    ]);
});

Route::get('/sw.js', function () {
    $path = public_path('sw.js');
    if (! file_exists($path)) {
        $path = public_path('build/sw.js');
    }
    if (! file_exists($path)) {
        return response('// SW not found', 404, [
            'Content-Type' => 'application/javascript',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
});

Route::get('/workbox-{hash}.js', function (string $hash) {
    $filename = "workbox-{$hash}.js";
    $path = public_path($filename);
    if (! file_exists($path)) {
        $path = public_path("build/{$filename}");
    }
    if (! file_exists($path)) {
        return response('// Workbox not found', 404, [
            'Content-Type' => 'application/javascript',
        ]);
    }

    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        'Cache-Control' => 'public, max-age=31536000, immutable',
    ]);
})->where('hash', '[a-zA-Z0-9_-]+');
