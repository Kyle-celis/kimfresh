<?php
// public/api/update_retailer_location.php — save the authenticated retailer's store pin.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
$auth = ApiAuth::require($conn, 'retailer');
$retailer_id = (int)$auth['id'];

$data = kimfresh_json_body();
$lat = isset($data['lat']) && is_numeric($data['lat']) ? (float)$data['lat'] : null;
$lng = isset($data['lng']) && is_numeric($data['lng']) ? (float)$data['lng'] : null;

if ($lat === null || $lng === null) {
    api_fail('Missing data.');
}
if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    api_fail('Invalid coordinates.');
}

$stmt = $conn->prepare("UPDATE retailer SET lat = ?, lng = ? WHERE retailer_id = ?");
$stmt->bind_param('ddi', $lat, $lng, $retailer_id);
$stmt->execute();
$stmt->close();

api_json(['success' => true, 'message' => 'Store location saved!']);
