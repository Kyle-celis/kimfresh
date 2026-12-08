<?php
// public/index.php — strict MVC, no framework

// Skip HTML header if this is a file download (PDF or CSV)
if (!isset($_GET['export_pdf']) && !isset($_GET['export_csv']) && strpos($_SERVER['REQUEST_URI'] ?? '', 'export-csv') === false) {
    header('Content-Type: text/html; charset=utf-8');
}
require_once __DIR__ . '/../config/db.php';
kimfresh_start_session();
require_once __DIR__ . '/../core/Auth.php';
require_once __DIR__ . '/../core/ApiAuth.php';
require_once __DIR__ . '/../core/Csrf.php';
require_once __DIR__ . '/../app/helpers/log_helper.php';
require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../core/Model.php';

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base = '/php-web/public';
if (strpos($uri, $base) === 0) {
    $uri = substr($uri, strlen($base));
}
$uri = '/' . trim($uri, '/');
$method = $_SERVER['REQUEST_METHOD'];

$routes = [
    'GET'  => [
        '/welcome'                => ['WelcomeController', 'index',         ['auth' => false]],
        '/download'               => ['WelcomeController', 'download',      ['auth' => false]],

        '/'                       => ['DashboardController', 'index'],
        '/dashboard'              => ['DashboardController', 'index'],
        '/login'                  => ['AuthController', 'showLogin',         ['auth' => false]],
        '/logout'                 => ['LogoutController', 'index'],
        '/orders'                 => ['OrderController', 'index'],        '/orders/view/export_pdf' => ['ViewOrderController', 'exportPdf'],
        '/orders/view/export_csv' => ['ViewOrderController', 'exportCsv'],
        '/orders/view'            => ['ViewOrderController', 'show'],
        '/products'               => ['ProductController', 'index'],
        '/drivers'                => ['DriverController', 'index'],
        '/drivers/batch'          => ['DriverController', 'batch'],
        '/guide'                  => ['GuideController', 'index'],
        '/analytics'              => ['AnalyticsController', 'index'],
        '/settings'               => ['SettingsController', 'index'],
        '/logs'                   => ['LogsController', 'index'],
        '/track'                  => ['TrackingController', 'index', ['auth' => false]],        '/analytics/export_pdf'   => ['AnalyticsController', 'exportPdf'],
        '/analytics/export_csv'   => ['AnalyticsController', 'exportCsv'],
        '/orders/export_pdf'      => ['OrderController', 'exportPdf'],
        '/orders/export_csv'      => ['OrderController', 'exportCsv'],
        '/drivers/export_pdf'     => ['DriverController', 'exportPdf'],
        '/drivers/export_csv'     => ['DriverController', 'exportCsv'],
        '/analytics/view'         => ['AnalyticsController', 'viewDelivery'],
        '/analytics/driver'       => ['AnalyticsController', 'viewDriver'], 
        '/products/export-csv'    => ['CsvController', 'exportProducts'],
        '/superadmin'             => ['SuperAdminController', 'index',       ['auth' => true, 'role' => 'superadmin']],
        '/notifications'          => ['NotificationController', 'index'],
    ],
    'POST' => [
        '/superadmin'             => ['SuperAdminController', 'index',       ['auth' => true, 'role' => 'superadmin']],
        '/login'                  => ['AuthController', 'login',             ['auth' => false]],
        '/products'               => ['ProductController', 'index'],
        '/drivers'                => ['DriverController', 'index'],
        '/drivers/batch'          => ['DriverController', 'batch'],
        '/orders/view/export_pdf' => ['ViewOrderController', 'exportPdf'],
        '/orders/view/export_csv' => ['ViewOrderController', 'exportCsv'],
        '/orders/view'            => ['ViewOrderController', 'show'],
        '/orders'                 => ['OrderController', 'index'],
        '/settings'               => ['SettingsController', 'index'],
        '/products/import-csv'    => ['CsvController', 'importProducts'],
        '/logout'                 => ['LogoutController', 'index'],
    ],
];

if (!isset($routes[$method][$uri])) {
    http_response_code(404);
    echo '<h1>404 — page not found.</h1>';
    echo '<p><a href="/php-web/public/dashboard">Back to dashboard</a></p>';
    exit();
}

list($controllerName, $action) = $routes[$method][$uri];
$meta = $routes[$method][$uri][2] ?? [];

// ---- AUTH GUARD (Patch 2) ----
$needsAuth = $meta['auth'] ?? true;
if ($needsAuth && !isset($_SESSION['admin_id'])) {
    header('Location: /php-web/public/welcome');
    exit;
}

$needsRole = $meta['role'] ?? null;
if ($needsRole === 'superadmin' && empty($_SESSION['is_superadmin'])) {
    http_response_code(403);
    die('403 — Superadmin access required.');
}
// ---- END AUTH GUARD ----

$file = __DIR__ . '/../app/Controllers/' . $controllerName . '.php';

if (!file_exists($file)) {
    http_response_code(500);
    die("Missing controller file: {$file}");
}

require_once $file;

if (!class_exists($controllerName)) {
    http_response_code(500);
    die("Class {$controllerName} not found in {$file}");
}

$controller = new $controllerName($conn);

if (!method_exists($controller, $action)) {
    http_response_code(500);
    die("Missing action {$action} on {$controllerName}");
}

$controller->$action();





