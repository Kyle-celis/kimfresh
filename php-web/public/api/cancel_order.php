<?php
// public/api/cancel_order.php — cancel the authenticated retailer's own order.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
$auth = ApiAuth::require($conn, 'retailer');
$retailerId = (int)$auth['id'];

$data = kimfresh_json_body();
$order_id = (int)($data['order_id'] ?? 0);
if ($order_id <= 0) {
    api_fail('Missing order_id.');
}

$stmt = $conn->prepare("SELECT order_status FROM `order` WHERE order_id = ? AND retailer_id = ? LIMIT 1");
$stmt->bind_param('ii', $order_id, $retailerId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    api_fail('Order not found.', 404);
}

$status = $row['order_status'];
if ($status !== 'pending' && $status !== 'approved') {
    api_fail('Cannot cancel an order that is already ' . $status . '.', 409);
}

$conn->begin_transaction();
try {
    if ($status === 'approved') {
        $items = $conn->prepare("SELECT product_id, quantity FROM order_item WHERE order_id = ?");
        $items->bind_param('i', $order_id);
        $items->execute();
        $itemRes = $items->get_result();

        $restore = $conn->prepare("UPDATE product SET stock_quantity = stock_quantity + ? WHERE product_id = ?");
        while ($item = $itemRes->fetch_assoc()) {
            $qty = (int)$item['quantity'];
            $pid = (int)$item['product_id'];
            $restore->bind_param('ii', $qty, $pid);
            $restore->execute();
        }
        $restore->close();
        $items->close();

        $delivery = $conn->prepare("SELECT delivery_id, driver_id FROM delivery WHERE order_id = ? LIMIT 1");
        $delivery->bind_param('i', $order_id);
        $delivery->execute();
        $del = $delivery->get_result()->fetch_assoc();
        $delivery->close();

        if ($del) {
            $cancelled = $conn->prepare("UPDATE delivery SET delivery_status = 'cancelled' WHERE delivery_id = ?");
            $cancelled->bind_param('i', $del['delivery_id']);
            $cancelled->execute();
            $cancelled->close();

            if (!empty($del['driver_id'])) {
                $driverId = (int)$del['driver_id'];
                $active = $conn->prepare("
                    SELECT COUNT(*) AS c FROM delivery
                    WHERE driver_id = ? AND delivery_status IN ('assigned', 'picked_up', 'in_transit')
                ");
                $active->bind_param('i', $driverId);
                $active->execute();
                $remaining = (int)($active->get_result()->fetch_assoc()['c'] ?? 0);
                $active->close();

                if ($remaining === 0) {
                    $free = $conn->prepare("UPDATE driver SET status = 'available', online_since = NOW()
                                            WHERE driver_id = ? AND status IN ('assigned', 'on_delivery')");
                    $free->bind_param('i', $driverId);
                    $free->execute();
                    $free->close();
                }
            }
        }
    }

    $update = $conn->prepare("UPDATE `order` SET order_status = 'cancelled' WHERE order_id = ? AND retailer_id = ?");
    $update->bind_param('ii', $order_id, $retailerId);
    $update->execute();
    $update->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[KimFresh cancel] ' . $e->getMessage());
    api_fail('Could not cancel the order. Please try again.', 500);
}

api_json(['success' => true, 'message' => 'Order cancelled successfully']);
