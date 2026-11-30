<?php
// public/api/update_delivery_status.php — driver updates their own delivery.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['PUT', 'POST']);
$auth = ApiAuth::require($conn, 'driver');
$driverId = (int)$auth['id'];

$delivery_id = isset($_GET['delivery_id']) ? (int)$_GET['delivery_id'] : 0;
$data = kimfresh_json_body();
$new_status = (string)($data['delivery_status'] ?? '');

$allowed = ['picked_up', 'in_transit', 'delivered', 'rejected'];
if ($delivery_id <= 0 || !in_array($new_status, $allowed, true)) {
    api_fail('Invalid delivery_id or delivery_status.');
}

// A driver may only change a delivery assigned to them.
$infoStmt = $conn->prepare("
    SELECT d.order_id, d.delivery_status, d.driver_id, dr.name AS driver_name
    FROM delivery d
    JOIN driver dr ON d.driver_id = dr.driver_id
    WHERE d.delivery_id = ? AND d.driver_id = ?
    LIMIT 1
");
$infoStmt->bind_param('ii', $delivery_id, $driverId);
$infoStmt->execute();
$info = $infoStmt->get_result()->fetch_assoc();
$infoStmt->close();

if (!$info) {
    api_fail('Delivery not found.', 404);
}
if (in_array($info['delivery_status'], ['delivered', 'cancelled'], true)) {
    api_fail('This delivery is already closed.', 409);
}

$rawTimestamp = $data['timestamp'] ?? null;
$timestamp = date('Y-m-d H:i:s');
if (is_string($rawTimestamp) && trim($rawTimestamp) !== '') {
    $parsed = strtotime($rawTimestamp);
    if ($parsed !== false && $parsed <= time() + 300 && $parsed >= time() - 7 * 86400) {
        $timestamp = date('Y-m-d H:i:s', $parsed);
    }
}

if ($new_status === 'delivered') {
    $proofStmt = $conn->prepare("SELECT proof_photo FROM delivery WHERE delivery_id = ? AND driver_id = ?");
    $proofStmt->bind_param('ii', $delivery_id, $driverId);
    $proofStmt->execute();
    $proofRow = $proofStmt->get_result()->fetch_assoc();
    $proofStmt->close();
    if (!$proofRow || empty($proofRow['proof_photo'])) {
        api_fail('A proof-of-delivery photo is required. Upload it first.');
    }
}

if ($new_status === 'picked_up') {
    $stmt = $conn->prepare("UPDATE delivery SET delivery_status = ?, picked_up_at = ? WHERE delivery_id = ? AND driver_id = ?");
    $stmt->bind_param('ssii', $new_status, $timestamp, $delivery_id, $driverId);
} elseif ($new_status === 'delivered') {
    $stmt = $conn->prepare("UPDATE delivery SET delivery_status = ?, delivered_at = ? WHERE delivery_id = ? AND driver_id = ?");
    $stmt->bind_param('ssii', $new_status, $timestamp, $delivery_id, $driverId);
} else {
    $stmt = $conn->prepare("UPDATE delivery SET delivery_status = ? WHERE delivery_id = ? AND driver_id = ?");
    $stmt->bind_param('sii', $new_status, $delivery_id, $driverId);
}
$stmt->execute();
$stmt->close();

$order_id = (int)$info['order_id'];

if ($new_status === 'picked_up') {
    // Picking up is how the driver accepts the assigned order, so this is the
    // moment they leave 'assigned' and become 'on_delivery'.
    $updDriver = $conn->prepare("UPDATE driver SET status = 'on_delivery' WHERE driver_id = ? AND status = 'assigned'");
    $updDriver->bind_param('i', $driverId);
    $updDriver->execute();
    $updDriver->close();

    $upd = $conn->prepare("UPDATE `order` SET order_status = 'waiting_for_pickup' WHERE order_id = ?");
    $upd->bind_param('i', $order_id);
    $upd->execute();
    $upd->close();
} elseif ($new_status === 'in_transit') {
    $upd1 = $conn->prepare("UPDATE driver SET status = 'on_delivery' WHERE driver_id = ?");
    $upd1->bind_param('i', $driverId);
    $upd1->execute();
    $upd1->close();

    $upd2 = $conn->prepare("UPDATE `order` SET order_status = 'in_transit' WHERE order_id = ?");
    $upd2->bind_param('i', $order_id);
    $upd2->execute();
    $upd2->close();
} elseif ($new_status === 'delivered' || $new_status === 'rejected') {
    $upd1 = $conn->prepare("UPDATE `order` SET order_status = ? WHERE order_id = ?");
    $upd1->bind_param('si', $new_status, $order_id);
    $upd1->execute();
    $upd1->close();

    // Grouped deliveries: only free the driver after their last active order.
    $active = $conn->prepare("
        SELECT COUNT(*) AS c FROM delivery
        WHERE driver_id = ? AND delivery_id <> ?
          AND delivery_status IN ('assigned', 'picked_up', 'in_transit')
    ");
    $active->bind_param('ii', $driverId, $delivery_id);
    $active->execute();
    $remaining = (int)($active->get_result()->fetch_assoc()['c'] ?? 0);
    $active->close();

    if ($remaining === 0) {
        $upd2 = $conn->prepare("UPDATE driver SET status = 'available', online_since = NOW() WHERE driver_id = ?");
        $upd2->bind_param('i', $driverId);
        $upd2->execute();
        $upd2->close();
    }
}

api_json(['success' => true, 'message' => 'Delivery updated']);
