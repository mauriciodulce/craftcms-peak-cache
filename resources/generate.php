<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

// Run by ProcessGenerator: base path, public path and URL.
[, $basePath, $publicPath, $url] = $argv;

define('LARAVEL_START', microtime(true));
require "{$basePath}/vendor/autoload.php";

$app = require "{$basePath}/bootstrap/app.php";
$app->usePublicPath($publicPath);

$request = Request::create($url, server: [
    'SCRIPT_NAME' => '/index.php',
    'SCRIPT_FILENAME' => "{$publicPath}/index.php",
    'DOCUMENT_ROOT' => $publicPath,
    'HTTP_ACCEPT' => 'text/html',
    'HTTP_X_PEAK_CACHE_REFRESH' => (string) getenv('PEAK_CACHE_TOKEN'),
]);

$kernel = $app->make(Kernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);

echo "\n", json_encode(['status' => $response->getStatusCode(), 'result' => $response->headers->get('X-Peak-Cache')]);
