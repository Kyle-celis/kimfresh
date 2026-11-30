<?php
// public/api/sensor.php — record a temperature/humidity reading for the driver's delivery.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
$auth = ApiAuth::require($conn, 'driver');
$driverId = (int)$auth['id'];

$body = kimfresh_json_body();

$deliveryId  = isset($body['delivery_id']) ? (int)$body['delivery_id'] : 0;
$temperature = isset($body['temperature']) && is_numeric($body['temperature']) ? (float)$body['temperature'] : null;
$humidity    = isset($body['humidity']) && is_numeric($body['humidity']) ? (float)$body['humidity'] : null;
$isAlert     = !empty($body['is_alert']) ? 1 : 0;
$dedupKey    = isset($body['dedup_key']) ? kimfresh_text($body['dedup_key'], 100) : null;
$readingTimestamp = isset($body['reading_timestamp']) ? kimfresh_text($body['reading_timestamp'], 40) : null;

if ($dedupKey === '') {
    $dedupKey = null;
}

if ($readingTimestamp !== null && $readingTimestamp !== '') {
    $parsed = DateTime::createFromFormat('Y-m-d H:i:s', $readingTimestamp);
    if ($parsed === false) {
        $parsed = date_create($readingTimestamp);
    }
    if ($parsed === false) {
        api_fail('Invalid reading_timestamp.');
    }
    $timestamp = $parsed->getTimestamp();
    if ($timestamp < time() - 30 * 86400 || $timestamp > time() + 86400) {
        api_fail('reading_timestamp is outside the accepted range.');
    }
    $readingTimestamp = $parsed->format('Y-m-d H:i:s');
} else {
    $readingTimestamp = null;
}

if ($deliveryId <= 0 || $temperature === null || $humidity === null) {
    api_fail('Missing required fields.');
}
if ($temperature < -100 || $temperature > 100 || $humidity < 0 || $humidity > 100) {
    api_fail('Sensor values are outside the valid range.');
}

// The authenticated driver must own the delivery.
$check = $conn->prepare("SELECT delivery_id FROM delivery WHERE delivery_id = ? AND driver_id = ? LIMIT 1");
$check->bind_param('ii', $deliveryId, $driverId);
$check->execute();
$ownsDelivery = (bool)$check->get_result()->fetch_assoc();
$check->close();
if (!$ownsDelivery) {
    api_fail('Delivery not found.', 404);
}

$stmt = $conn->prepare(
    "INSERT INTO sensor_data (delivery_id, temperature, humidity, is_alert, reading_timestamp, client_dedup_key)
     VALUES (?, ?, ?, ?, COALESCE(?, NOW()), ?)
     ON DUPLICATE KEY UPDATE sensor_id = sensor_id"
);
$stmt->bind_param('iddiss', $deliveryId, $temperature, $humidity, $isAlert, $readingTimestamp, $dedupKey);

try {
    $stmt->execute();
} catch (Throwable $e) {
    error_log('[KimFresh sensor] insert failed: ' . $e->getMessage());
    api_fail('Could not save the reading.', 500);
}

$insertId = $conn->insert_id;
$affected = $stmt->affected_rows;
$stmt->close();

api_json([
    'success' => true,
    'sensor_data_id' => $affected > 0 ? $insertId : null,
    'duplicate' => $affected === 0,
]);
