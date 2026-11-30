<?php
// public/api/route.php — authenticated proxy for OpenRouteService directions.
// Keeps the provider API key on the server instead of inside the mobile app.
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../core/Auth.php';

api_require_method(['GET']);

// Allow the mobile bearer token or a logged-in admin dashboard session.
$identity = ApiAuth::optional($conn);
if ($identity !== null) {
    kimfresh_rate_limit_or_fail($conn, 'api_route', 60, 60, 'token:' . $identity['token_id']);
} else {
    kimfresh_start_session();
    $admin = kimfresh_admin_session($conn);
    if (!$admin) {
        api_fail('Authentication required.', 401);
    }
    kimfresh_rate_limit_or_fail($conn, 'api_route_admin', 60, 60, 'admin:' . $admin['admin_id']);
}

$startLat = isset($_GET['start_lat']) && is_numeric($_GET['start_lat']) ? (float)$_GET['start_lat'] : null;
$startLng = isset($_GET['start_lng']) && is_numeric($_GET['start_lng']) ? (float)$_GET['start_lng'] : null;
$endLat = isset($_GET['end_lat']) && is_numeric($_GET['end_lat']) ? (float)$_GET['end_lat'] : null;
$endLng = isset($_GET['end_lng']) && is_numeric($_GET['end_lng']) ? (float)$_GET['end_lng'] : null;

if ($startLat === null || $startLng === null || $endLat === null || $endLng === null) {
    api_fail('Start and end coordinates are required.');
}
foreach ([$startLat, $endLat] as $lat) {
    if ($lat < -90 || $lat > 90) {
        api_fail('Invalid latitude.');
    }
}
foreach ([$startLng, $endLng] as $lng) {
    if ($lng < -180 || $lng > 180) {
        api_fail('Invalid longitude.');
    }
}

$apiKey = (string)kimfresh_env('ORS_API_KEY', '');
if ($apiKey === '') {
    api_fail('Route service is not configured.', 503);
}

$url = 'https://api.heigit.org/openrouteservice/v2/directions/driving-car'
    . '?api_key=' . rawurlencode($apiKey)
    . '&start=' . rawurlencode($startLng . ',' . $startLat)
    . '&end=' . rawurlencode($endLng . ',' . $endLat);

$context = stream_context_create([
    'http' => [
        'method' => 'GET',
        'timeout' => 10,
        'ignore_errors' => true,
    ],
]);

$response = @file_get_contents($url, false, $context);
if ($response === false) {
    api_fail('Route service is unavailable.', 502);
}

$data = json_decode($response, true);
if (!is_array($data) || empty($data['features'][0]['geometry']['coordinates'])) {
    api_fail('No route found.', 404);
}

$summary = $data['features'][0]['properties']['summary'] ?? [];
$coordinates = [];
foreach ($data['features'][0]['geometry']['coordinates'] as $pair) {
    if (is_array($pair) && count($pair) >= 2 && is_numeric($pair[0]) && is_numeric($pair[1])) {
        $coordinates[] = [(float)$pair[0], (float)$pair[1]];
    }
}

if (count($coordinates) === 0) {
    api_fail('No route found.', 404);
}

api_json([
    'success' => true,
    'coordinates' => $coordinates,
    'distance' => isset($summary['distance']) ? (float)$summary['distance'] : null,
    'duration' => isset($summary['duration']) ? (float)$summary['duration'] : null,
]);
