<?php
/**
 * Test harness for rendering views without a web server.
 * Run: php kimfresh/test_render.php
 *
 * Uses the .env file for database credentials.
 */

// Only enable error display when running from CLI for debugging
if (PHP_SAPI === 'cli') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}

$projectRoot = dirname(__DIR__);
require $projectRoot . '/php-web/config/env.php';
kimfresh_env_load($projectRoot . '/.env');

$dbHost = kimfresh_env('DB_HOST', 'localhost');
$dbUser = kimfresh_env('DB_USERNAME', 'root');
$dbPass = kimfresh_env('DB_PASSWORD', '');
$dbName = kimfresh_env('DB_DATABASE', 'kimfresh');

$conn = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
$conn->set_charset('utf8mb4');

require $projectRoot . '/php-web/config/bootstrap.php';

// Reset exception/error handlers so test output is visible
set_exception_handler(null);
set_error_handler(null);

session_name('KIMFRESHSESSID');
session_start();

// Simulate an authenticated admin session
$_SESSION['admin_id'] = 1;
$_SESSION['admin_ua'] = hash('sha256', 'TestHarness');
$_SESSION['last_activity'] = time();
$_SESSION['admin_login_time'] = time();
$_SESSION['is_superadmin'] = 1;
$_SESSION['admin_name'] = 'Test Admin';
$_SESSION['admin_email'] = 'admin@kimfresh.test';

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/php-web/public/drivers';
$_SERVER['HTTP_USER_AGENT'] = 'TestHarness';
$_GET = [];
$_POST = [];

require $projectRoot . '/php-web/core/Controller.php';
require $projectRoot . '/php-web/core/Auth.php';
require $projectRoot . '/php-web/app/Controllers/DriverController.php';

$controller = new DriverController($conn);
echo "BEFORE index()\n";
$controller->index();
echo "AFTER index()\n";
