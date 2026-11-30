<?php
// public/api/save_driver_location.php — store a GPS ping for the driver's order.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
$auth = ApiAuth::require($conn, 'driver');
$driverId = (int)$auth['id'];

$data = kimfresh_json_body();
$order_id = (int)($data['order_id'] ?? 0);
$lat = isset($data['lat']) && is_numeric($data['lat']) ? (float)$data['lat'] : null;
$lng = isset($data['lng']) && is_numeric($data['lng']) ? (float)$data['lng'] : null;

if ($lat === null || $lng === null) {
    api_fail('Missing required fields.');
}
if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    api_fail('Invalid coordinates.');
}

// Keep the driver's latest known position on the driver row so automatic
// assignment can rank available drivers by proximity even when they have no
// active delivery. Off-duty drivers are ignored.
$ping = $conn->prepare("
    UPDATE driver
    SET last_lat = ?, last_lng = ?, last_seen_at = NOW()
    WHERE driver_id = ? AND status IN ('available', 'on_delivery')
");
$ping->bind_param('ddi', $lat, $lng, $driverId);
$ping->execute();
$ping->close();

// order_id 0 means a position heartbeat rather than a delivery ping.
if ($order_id <= 0) {
    api_json(['success' => true, 'message' => 'Location saved']);
}

$check = $conn->prepare("SELECT delivery_id FROM delivery WHERE order_id = ? AND driver_id = ? LIMIT 1");
$check->bind_param('ii', $order_id, $driverId);
$check->execute();
if (!$check->get_result()->fetch_assoc()) {
    $check->close();
    api_fail('Order is not assigned to this driver.', 403);
}
$check->close();

$stmt = $conn->prepare("INSERT INTO driver_locations (order_id, driver_id, lat, lng) VALUES (?, ?, ?, ?)");
$stmt->bind_param('iidd', $order_id, $driverId, $lat, $lng);
$stmt->execute();
$stmt->close();

$upd = $conn->prepare("UPDATE `order` SET driver_lat = ?, driver_lng = ? WHERE order_id = ?");
$upd->bind_param('ddi', $lat, $lng, $order_id);
$upd->execute();
$upd->close();

api_json(['success' => true, 'message' => 'Location saved']);
