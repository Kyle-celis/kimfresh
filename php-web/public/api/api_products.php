<?php
// public/api/api_products.php — product catalogue for authenticated retailers.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['GET']);
ApiAuth::require($conn, 'retailer');

// ==========================================
// 1. CHECK IF APP IS ASKING FOR STORE STATUS
// ==========================================
if (isset($_GET['action']) && $_GET['action'] === 'store_status') {
    $storeRes = $conn->query("SELECT manual_override, open_time, close_time FROM store_settings LIMIT 1");
    $store = $storeRes ? $storeRes->fetch_assoc() : null;
    if (!$store) {
        $conn->query("INSERT INTO store_settings (id, open_time, close_time, manual_override) VALUES (1, '08:00:00', '17:00:00', NULL)");
        $storeRes = $conn->query("SELECT manual_override, open_time, close_time FROM store_settings LIMIT 1");
        $store = $storeRes ? $storeRes->fetch_assoc() : null;
    }
    if ($store) {
        $store['open_time']  = $store['open_time']  ?? '08:00:00';
        $store['close_time'] = $store['close_time'] ?? '17:00:00';
    }
    
    $current_time = date('H:i:s');
    $is_open = false;
    $message = "Store is closed";
    
    if ($store) {
        if ($store['manual_override'] !== null) {
            $is_open = ($store['manual_override'] == 1); 
        } else {
            if ($store['open_time'] <= $store['close_time']) {
                $is_open = ($current_time >= $store['open_time'] && $current_time <= $store['close_time']);
            } else {
                $is_open = ($current_time >= $store['open_time'] || $current_time <= $store['close_time']);
            }
        }
        
        // FORCE JSON BOOLEAN
        echo json_encode([
            "is_open" => (bool)$is_open,
            "message" => $is_open ? "Store is Open" : "Manually Closed by Admin",
            "open_time" => date('h:i A', strtotime($store['open_time'])),
            "close_time" => date('h:i A', strtotime($store['close_time']))
        ]);
    } else {
        echo json_encode(["is_open" => false, "message" => "Store settings not found"]);
    }
    exit;
}

// ==========================================
// 2. OTHERWISE, SEND THE PRODUCTS LIST
// ==========================================
$sql = "SELECT * FROM product WHERE status <> 'deleted'";
$result = $conn->query($sql);

$products = array();

if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $row['product_id'] = (int)$row['product_id'];
        $row['unit_price'] = (float)$row['unit_price'];
        $row['stock_quantity'] = (int)$row['stock_quantity'];

        // Absolute URL so the Flutter retailer app can render the admin-uploaded photo.
        $row['image_url'] = null;
        if (!empty($row['image'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $row['image_url'] = $scheme . '://' . $host . $row['image'];
        }
        
        $products[] = $row;
    }
}

echo json_encode($products);
$conn->close();
?>