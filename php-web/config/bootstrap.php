<?php
// config/bootstrap.php

if (defined('KIMFRESH_BOOTSTRAPPED')) {
    return;
}
define('KIMFRESH_BOOTSTRAPPED', true);

require_once __DIR__ . '/env.php';

$projectRoot = dirname(__DIR__, 2);
kimfresh_env_load($projectRoot . '/.env');
kimfresh_env_load(dirname(__DIR__) . '/.env');

if (!defined('KIMFRESH_DEBUG')) {
    define('KIMFRESH_DEBUG', kimfresh_env_bool('APP_DEBUG', false));
}
if (!defined('KIMFRESH_ENV')) {
    define('KIMFRESH_ENV', (string)kimfresh_env('APP_ENV', 'production'));
}

if (!defined('KIMFRESH_APP_URL')) {
    $raw = (string)kimfresh_env('APP_URL', 'https://kimfresh.shop');
    $raw = trim($raw, " \t\n\r\/\0");
    if (!preg_match('#^https?://[^/]+#i', $raw)) {
        $raw = 'https://kimfresh.shop';
    }
    define('KIMFRESH_APP_URL', $raw);
}

date_default_timezone_set((string)kimfresh_env('APP_TIMEZONE', 'Asia/Manila'));

error_reporting(E_ALL);
ini_set('display_errors', KIMFRESH_DEBUG ? '1' : '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set('expose_php', '0');

$logDir = dirname(__DIR__) . '/storage/logs';
if (is_dir($logDir) && is_writable($logDir)) {
    ini_set('error_log', $logDir . '/php-error.log');
}

if (!function_exists('kimfresh_is_https')) {
    function kimfresh_is_https(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }
}

if (!function_exists('kimfresh_send_security_headers')) {
    function kimfresh_send_security_headers(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(self), camera=(self), microphone=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: blob: https:; connect-src 'self' https://api.heigit.org; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    }
}

if (!function_exists('kimfresh_start_session')) {
    function kimfresh_start_session(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = kimfresh_is_https();
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        if ($secure) {
            ini_set('session.cookie_secure', '1');
        }

        session_name('KIMFRESHSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}

// Log details for operators, show a generic message to visitors.
set_exception_handler(function (Throwable $e): void {
    error_log(sprintf(
        '[KimFresh] Uncaught %s: %s in %s:%d',
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));

    // API endpoints must never answer with an HTML error page: the client
    // called us expecting JSON and would fail to parse the body. Never leak
    // the trace here, regardless of APP_DEBUG.
    $isApi = defined('KIMFRESH_API') || strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false;
    if ($isApi && PHP_SAPI !== 'cli') {
        http_response_code(500);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(
            ['success' => false, 'message' => 'Something went wrong. Please try again.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        return;
    }

    if (KIMFRESH_DEBUG) {
        http_response_code(500);
        echo '<h1>500 — Something went wrong.</h1><pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>';
        return;
    }

    http_response_code(500);
    if (php_sapi_name() === 'cli') {
        echo 'KimFresh service error.' . PHP_EOL;
        return;
    }

    http_response_code(500);
    readfile(__DIR__ . '/../public/500.html');
});

kimfresh_send_security_headers();
