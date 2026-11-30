<?php
// public/api/order_sensor_history.php — sensor log for the retailer's own order.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['GET']);
$auth = ApiAuth::require($conn, 'retailer');
$retailerId = (int)$auth['id'];

$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
if ($orderId <= 0) {
    api_fail('Order ID is required.');
}

// Make sure this retailer owns the order before exposing its sensor log.
$check = $conn->prepare("SELECT order_id FROM `order` WHERE order_id = ? AND retailer_id = ?");
$check->bind_param('ii', $orderId, $retailerId);
$check->execute();
if (!$check->get_result()->fetch_assoc()) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Order not found']);
    exit;
}

$stmt = $conn->prepare("
    SELECT * FROM (
        SELECT
            sd.sensor_id,
            sd.delivery_id,
            sd.temperature,
            sd.humidity,
            sd.is_alert,
            sd.reading_timestamp
        FROM sensor_data sd
        INNER JOIN delivery d ON sd.delivery_id = d.delivery_id
        WHERE d.order_id = ?
        ORDER BY sd.reading_timestamp DESC
        LIMIT 500
    ) recent
    ORDER BY reading_timestamp ASC
");
$stmt->bind_param('i', $orderId);
$stmt->execute();
$result = $stmt->get_result();

$readings = [];
while ($row = $result->fetch_assoc()) {
    $row['temperature'] = $row['temperature'] !== null ? (float)$row['temperature'] : null;
    $row['humidity'] = $row['humidity'] !== null ? (float)$row['humidity'] : null;
    $row['is_alert'] = (int)$row['is_alert'];
    $readings[] = $row;
}

$stmt->close();
$conn->close();

echo json_encode($readings);
