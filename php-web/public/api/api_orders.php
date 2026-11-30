<?php
// public/api/api_orders.php — place an order for the authenticated retailer.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
$auth = ApiAuth::require($conn, 'retailer');
$retailer_id = (int)$auth['id'];

$data = kimfresh_json_body();
$items = $data['items'] ?? null;

if (!is_array($items) || count($items) === 0 || count($items) > 50) {
    api_fail('Your cart is empty or contains too many items.');
}

// --- Store hours ---
$storeRes = $conn->query("SELECT manual_override, open_time, close_time FROM store_settings LIMIT 1");
$store = $storeRes ? $storeRes->fetch_assoc() : null;
if (!$store) {
    $conn->query("INSERT INTO store_settings (id, open_time, close_time, manual_override) VALUES (1, '08:00:00', '17:00:00', NULL)");
    $storeRes = $conn->query("SELECT manual_override, open_time, close_time FROM store_settings LIMIT 1");
    $store = $storeRes ? $storeRes->fetch_assoc() : null;
}
if (!$store) {
    api_fail('The store is currently closed. Orders cannot be placed right now.', 409);
}

$current_time = date('H:i:s');
$is_open = false;
if ($store['manual_override'] !== null) {
    $is_open = ((int)$store['manual_override'] === 1);
} elseif ($store['open_time'] <= $store['close_time']) {
    $is_open = ($current_time >= $store['open_time'] && $current_time <= $store['close_time']);
} else {
    $is_open = ($current_time >= $store['open_time'] || $current_time <= $store['close_time']);
}
if (!$is_open) {
    api_fail('The store is currently closed. Orders cannot be placed right now.', 409);
}

$payment_method = 'cash_on_hand';
if (isset($data['payment_method']) && $data['payment_method'] !== 'cash_on_hand') {
    api_fail('Unsupported payment method.');
}

$lat = isset($data['retailer_lat']) && is_numeric($data['retailer_lat']) ? (float)$data['retailer_lat'] : null;
$lng = isset($data['retailer_lng']) && is_numeric($data['retailer_lng']) ? (float)$data['retailer_lng'] : null;
if ($lat === null || $lng === null) {
    $r_stmt = $conn->prepare("SELECT lat, lng FROM retailer WHERE retailer_id = ?");
    $r_stmt->bind_param('i', $retailer_id);
    $r_stmt->execute();
    $r_row = $r_stmt->get_result()->fetch_assoc();
    $r_stmt->close();
    $lat = $r_row['lat'] ?? null;
    $lng = $r_row['lng'] ?? null;
}
if (($lat === null) !== ($lng === null)) {
    api_fail('Delivery latitude and longitude must be provided together.');
}
if ($lat !== null && ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) {
    api_fail('Invalid delivery location.');
}

// Normalize and validate line items before touching the database.
$normalized = [];
foreach ($items as $item) {
    if (!is_array($item)) {
        api_fail('Invalid cart item.');
    }
    $productId = (int)($item['product_id'] ?? 0);
    $qty = (int)($item['quantity'] ?? 0);
    if ($productId <= 0 || $qty <= 0 || $qty > 100) {
        api_fail('Invalid product or quantity.');
    }
    if (isset($normalized[$productId])) {
        $normalized[$productId] += $qty;
    } else {
        $normalized[$productId] = $qty;
    }
    if ($normalized[$productId] > 100) {
        api_fail('Quantity is too high.');
    }
}

$productStmt = $conn->prepare("SELECT name, status, stock_quantity, unit_price
                               FROM product WHERE product_id = ? AND status <> 'deleted' LIMIT 1");
foreach ($normalized as $productId => $qty) {
    $productStmt->bind_param('i', $productId);
    $productStmt->execute();
    $prod = $productStmt->get_result()->fetch_assoc();
    if (!$prod) {
        $productStmt->close();
        api_fail('Product not found.');
    }
    if ((int)$prod['stock_quantity'] < $qty) {
        $productStmt->close();
        api_fail('Insufficient stock for ' . $prod['name'] . '.');
    }
}
$productStmt->close();

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("INSERT INTO `order` (retailer_id, order_status, payment_method, retailer_lat, retailer_lng)
                            VALUES (?, 'pending', ?, ?, ?)");
    $stmt->bind_param('isdd', $retailer_id, $payment_method, $lat, $lng);
    $stmt->execute();
    $order_id = (int)$conn->insert_id;
    $stmt->close();

    $priceStmt = $conn->prepare("SELECT unit_price FROM product WHERE product_id = ? AND status <> 'deleted'");
    $itemStmt = $conn->prepare("INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal)
                                VALUES (?, ?, ?, ?, ?)");
    $total_amount = 0.0;

    foreach ($normalized as $productId => $qty) {
        $priceStmt->bind_param('i', $productId);
        $priceStmt->execute();
        $priceRow = $priceStmt->get_result()->fetch_assoc();
        if (!$priceRow) {
            throw new RuntimeException('Product disappeared during checkout.');
        }
        $unitPrice = (float)$priceRow['unit_price'];
        $subtotal = $unitPrice * $qty;
        $total_amount += $subtotal;

        $itemStmt->bind_param('iiidd', $order_id, $productId, $qty, $unitPrice, $subtotal);
        $itemStmt->execute();
    }
    $priceStmt->close();
    $itemStmt->close();

    $totalStmt = $conn->prepare("UPDATE `order` SET total_amount = ? WHERE order_id = ?");
    $totalStmt->bind_param('di', $total_amount, $order_id);
    $totalStmt->execute();
    $totalStmt->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[KimFresh order] ' . $e->getMessage());
    api_fail('Could not place the order. Please try again.', 500);
}

api_json([
    'success' => true,
    'message' => 'Order placed successfully',
    'order_id' => $order_id,
    'total_amount' => round($total_amount, 2),
]);
