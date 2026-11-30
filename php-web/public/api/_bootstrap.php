<?php
// public/api/_bootstrap.php — shared API security bootstrap.
// Every endpoint includes this file; it must not be requested directly.

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === '_bootstrap.php') {
    http_response_code(404);
    exit;
}

// Lets config/bootstrap.php answer uncaught errors with JSON instead of HTML.
define('KIMFRESH_API', true);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../core/ApiAuth.php';
require_once __DIR__ . '/../../core/RateLimiter.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$allowedOrigin = (string)kimfresh_env('CORS_ALLOW_ORIGIN', 'https://kimfresh.shop');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && hash_equals($allowedOrigin, $origin)) {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');
    header('Access-Control-Max-Age: 600');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!function_exists('api_require_method')) {
    function api_require_method(array $allowed): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, $allowed, true)) {
            header('Allow: ' . implode(', ', $allowed));
            api_fail('Method not allowed.', 405);
        }
    }
}
