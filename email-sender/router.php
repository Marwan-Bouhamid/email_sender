<?php

declare(strict_types=1);

/**
 * Router for PHP's built-in development server.
 *
 * Run with: php -S localhost:8000 router.php
 *
 * It keeps configuration, credentials, vendor code and runtime data out of
 * reach while serving the public entry points and static assets.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? rawurldecode($path) : '/';
$path = str_replace('\\', '/', $path);

$blockedDirectories = ['/config/', '/includes/', '/storage/', '/vendor/', '/tests/'];
$blockedFiles = [
    '/.env',
    '/.env.example',
    '/.gitignore',
    '/composer.json',
    '/composer.lock',
    '/README.md',
];

if ($path !== '/' && preg_match('#(^|/)\.#', $path)) {
    http_response_code(404);
    echo 'Not found';
    return true;
}

foreach ($blockedDirectories as $directory) {
    if (str_starts_with($path, $directory)) {
        http_response_code(404);
        echo 'Not found';
        return true;
    }
}

if (in_array($path, $blockedFiles, true)) {
    http_response_code(404);
    echo 'Not found';
    return true;
}

if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
    return true;
}

$file = __DIR__ . $path;

if (is_file($file)) {
    return false;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Not found';
return true;
