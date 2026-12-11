<?php
declare(strict_types=1);

$root = dirname(__DIR__);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);

// Fallback when the platform rewrites REQUEST_URI to this file.
if (str_starts_with($path, '/api/index.php') && isset($_GET['__route'])) {
    $path = '/' . ltrim((string) $_GET['__route'], '/');
}
unset($_GET['__route']);

$rawQuery = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY);
if (is_string($rawQuery) && $rawQuery !== '') {
    parse_str($rawQuery, $parsedQuery);
    unset($parsedQuery['__route']);
    foreach ($parsedQuery as $key => $value) {
        if (!array_key_exists($key, $_GET)) {
            $_GET[$key] = $value;
        }
    }
}

if (str_contains($path, "\0") || str_contains($path, '..')) {
    http_response_code(400);
    exit('Bad request');
}

if (str_ends_with($path, '/')) {
    $path .= 'index.php';
}

// Internal files that must never be opened directly from the browser.
$blocked = [
    '#^/api/#',
    '#^/backend/config/#',
    '#^/backend/middleware/#',
    '#^/(admin|user)/includes/#',
    '#^/includes/#',
    '#^/sql/#',
    '#^/scripts/#',
    '#^/node_modules/#',
    '#/\.#',
];
foreach ($blocked as $pattern) {
    if (preg_match($pattern, $path)) {
        http_response_code(404);
        exit('Not found');
    }
}

$file = realpath($root . $path);

if ($file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
    http_response_code(404);
    exit('Not found');
}

// Serve CSS, JS, images, fonts and plain HTML files directly.
$staticTypes = [
    'css'   => 'text/css; charset=utf-8',
    'js'    => 'application/javascript; charset=utf-8',
    'html'  => 'text/html; charset=utf-8',
    'json'  => 'application/json; charset=utf-8',
    'png'   => 'image/png',
    'jpg'   => 'image/jpeg',
    'jpeg'  => 'image/jpeg',
    'gif'   => 'image/gif',
    'svg'   => 'image/svg+xml',
    'webp'  => 'image/webp',
    'ico'   => 'image/x-icon',
    'woff'  => 'font/woff',
    'woff2' => 'font/woff2',
];
$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

if (isset($staticTypes[$extension])) {
    header('Content-Type: ' . $staticTypes[$extension]);
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: public, max-age=3600');
    header_remove('X-Powered-By');
    readfile($file);
    exit;
}

// Anything else that is not a PHP page is not allowed.
if ($extension !== 'php') {
    http_response_code(404);
    exit('Not found');
}

$_SERVER['SCRIPT_FILENAME'] = $file;
$_SERVER['SCRIPT_NAME'] = $path;
$_SERVER['PHP_SELF'] = $path;
$_SERVER['DOCUMENT_ROOT'] = $root;

chdir(dirname($file));
require $file;
