<?php
// public/api/view_order.php — orders for the authenticated retailer.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['GET']);
$auth = ApiAuth::require($conn, 'retailer');
$retailer_id = (int)$auth['id'];

// Get the orders and join with the items to get product names
$sql = "
    SELECT 
        o.order_id, 
        o.order_date, 
        o.order_status, 
        o.total_amount,
        MAX(o.payment_method) AS payment_method,
        MAX(o.rejection_reason) AS rejection_reason,
        MAX(del.delivery_status) AS delivery_status,
        MAX(del.delivery_id) AS delivery_id,
        MAX(del.delivery_date) AS assigned_at,
        MAX(d.name) AS driver_name,
        MAX(del.proof_photo) AS proof_photo,
        MAX(del.proof_uploaded_at) AS proof_uploaded_at,
        GROUP_CONCAT(p.name SEPARATOR ', ') AS product_name
    FROM `order` o
    LEFT JOIN delivery del ON o.order_id = del.order_id
    LEFT JOIN driver d ON del.driver_id = d.driver_id
    LEFT JOIN order_item oi ON o.order_id = oi.order_id
    LEFT JOIN product p ON oi.product_id = p.product_id
    WHERE o.retailer_id = ?
    GROUP BY o.order_id
    ORDER BY o.order_date DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $retailer_id);
$stmt->execute();
$result = $stmt->get_result();

$orders = [];
while ($row = $result->fetch_assoc()) {
    // Format total to be a number so Flutter handles it easily
    $row['total_amount'] = (float)$row['total_amount'];
    $row['payment_method'] = $row['payment_method'] ?: 'cash_on_hand';

    // Line items for the receipt shown once the admin approves the order.
    $items = [];
    $itemStmt = $conn->prepare("
        SELECT p.name AS product_name, oi.quantity, oi.unit_price,
               COALESCE(oi.subtotal, oi.unit_price * oi.quantity) AS subtotal
        FROM order_item oi
        LEFT JOIN product p ON oi.product_id = p.product_id
        WHERE oi.order_id = ?
        ORDER BY oi.order_item_id ASC
    ");
    $orderId = (int)$row['order_id'];
    $itemStmt->bind_param('i', $orderId);
    $itemStmt->execute();
    $itemRes = $itemStmt->get_result();
    while ($item = $itemRes->fetch_assoc()) {
        $item['quantity'] = (int)$item['quantity'];
        $item['unit_price'] = (float)$item['unit_price'];
        $item['subtotal'] = (float)$item['subtotal'];
        $items[] = $item;
    }
    $row['items'] = $items;

    // Proof photos are private; the app sends its bearer token to this endpoint.
    $row['proof_url'] = null;
    if (!empty($row['proof_photo']) && !empty($row['delivery_id'])) {
        $row['proof_url'] = rtrim((string)KIMFRESH_APP_URL, '/') . '/php-web/public/api/delivery_proof.php?delivery_id=' . (int)$row['delivery_id'];
    }

    $orders[] = $row;
}

api_json($orders);
