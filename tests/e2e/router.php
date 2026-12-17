<?php

$publicPath = getcwd();
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

header('Connection: close');

if ($uri !== '/' && is_file($publicPath.$uri)) {
    $ext = strtolower(pathinfo($uri, PATHINFO_EXTENSION));
    $mimeTypes = [
        'js' => 'application/javascript; charset=utf-8',
        'mjs' => 'application/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'webmanifest' => 'application/manifest+json; charset=utf-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
    ];
    $mime = $mimeTypes[$ext] ?? (@mime_content_type($publicPath.$uri) ?: 'application/octet-stream');
    header('Content-Type: '.$mime);
    header('Content-Length: '.filesize($publicPath.$uri));
    readfile($publicPath.$uri);
    exit;
}

require_once $publicPath.'/index.php';
