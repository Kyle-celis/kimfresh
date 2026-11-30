<?php
// public/api/sensor_history.php — sensor history for the authenticated driver.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['GET']);
$auth = ApiAuth::require($conn, 'driver');
$driverId = (int)$auth['id'];

$query = "
    SELECT s.sensor_id, s.delivery_id, s.temperature, s.humidity, s.is_alert, s.reading_timestamp
    FROM sensor_data s
    INNER JOIN delivery d ON s.delivery_id = d.delivery_id
    WHERE d.driver_id = ?
    ORDER BY s.reading_timestamp DESC
    LIMIT 500
";

$stmt = $conn->prepare($query);
$stmt->bind_param('i', $driverId);
$stmt->execute();
$result = $stmt->get_result();

$history = [];
while ($row = $result->fetch_assoc()) {
    $row['sensor_id'] = (int)$row['sensor_id'];
    $row['delivery_id'] = (int)$row['delivery_id'];
    $row['is_alert'] = (int)$row['is_alert'];
    $row['temperature'] = $row['temperature'] !== null ? (float)$row['temperature'] : null;
    $row['humidity'] = $row['humidity'] !== null ? (float)$row['humidity'] : null;
    $history[] = $row;
}
$stmt->close();

api_json($history);
