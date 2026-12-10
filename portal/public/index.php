<?php
/**
 * portal/public/index.php — the central portal's only entry point
 * (Apache: FallbackResource /index.php). See docs/PORTAL.md.
 */

$path = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'HEAD') {
    $method = 'GET'; // uptime checks; the web server sends no body for HEAD
}

// The mobile app's JSON API: no session, no cookies, no CSRF (Bearer tokens). portal/src/api.php
if ($path === '/api/v1' || str_starts_with($path, '/api/v1/')) {
    require_once __DIR__ . '/../src/api.php';
    api_dispatch($path, $method);
}

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/data.php';
require_once __DIR__ . '/../src/pages.php';

if (preg_match('#^/lang/(sw|en)$#', $path, $m)) {
    $_SESSION['lang'] = $m[1];
    // Back to the screen they were on (only our own GET screens).
    $to = (string) ($_GET['to'] ?? '/');
    redirect(in_array($to, ['/', '/password', '/code', '/set-password', '/groups'], true) ? $to : '/');
}

$routes = [
    '/'             => ['page_phone', ['GET', 'POST']],
    '/password'     => ['page_password', ['GET', 'POST']],
    '/forgot'       => ['page_forgot', ['POST']],
    '/code'         => ['page_code', ['GET', 'POST']],
    '/set-password' => ['page_set_password', ['GET', 'POST']],
    '/groups'       => ['page_groups', ['GET']],
    '/open'         => ['page_open', ['POST']],
    '/logout'       => ['page_logout', ['POST']],
];
if (!isset($routes[$path]) || !in_array($method, $routes[$path][1], true)) {
    http_response_code(404);
    layout('404', static function (): void {
        echo '<p class="mb-3">' . e(t('Ukurasa haupatikani.', 'Page not found.')) . '</p><a class="btn btn-primary" href="/">' . e(t('Mwanzo', 'Home')) . '</a>';
    });
    exit;
}
if ($method === 'POST') {
    csrf_check();
}
$routes[$path][0]();
