<?php
// public/api/get_deliveries.php — active deliveries for the authenticated driver.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['GET']);
$auth = ApiAuth::require($conn, 'driver');
$driver_id = (int)$auth['id'];

$sql = "
    SELECT d.delivery_id, d.order_id, d.delivery_status,
           COALESCE(r.store_name, r.name) AS retailer_name,
           r.address AS retailer_address, r.phone AS retailer_phone
    FROM delivery d
    JOIN `order` o ON d.order_id = o.order_id
    JOIN retailer r ON o.retailer_id = r.retailer_id
    WHERE d.driver_id = ? AND o.order_status != 'delivered'
      AND d.delivery_status <> 'cancelled'
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $driver_id);
$stmt->execute();
$result = $stmt->get_result();

$deliveries = [];
$itemStmt = $conn->prepare("SELECT p.name AS product_name, oi.quantity
                            FROM order_item oi
                            JOIN product p ON oi.product_id = p.product_id
                            WHERE oi.order_id = ?");
while ($row = $result->fetch_assoc()) {
    $orderId = (int)$row['order_id'];
    $itemStmt->bind_param('i', $orderId);
    $itemStmt->execute();
    $itemsRes = $itemStmt->get_result();
    $items = [];
    while ($item = $itemsRes->fetch_assoc()) {
        $items[] = $item;
    }
    $row['items'] = $items;
    $deliveries[] = $row;
}
$itemStmt->close();
$stmt->close();

api_json($deliveries);
