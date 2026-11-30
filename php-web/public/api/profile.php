<?php
// public/api/profile.php — read/update the authenticated retailer profile.
require_once __DIR__ . '/_bootstrap.php';

$auth = ApiAuth::require($conn, 'retailer');
$id = (int)$auth['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $stmt = $conn->prepare("SELECT retailer_id, name, store_name, email, phone, address, customer_code, lat, lng
                            FROM retailer WHERE retailer_id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        api_fail('Retailer not found.', 404);
    }
    api_json($row);
}

api_require_method(['POST', 'PUT']);

$data = kimfresh_json_body();
if (!$data) {
    $data = $_POST;
}

$name = kimfresh_text($data['name'] ?? '', 150);
$storeName = kimfresh_text($data['store_name'] ?? '', 150);
$phone = kimfresh_phone($data['phone'] ?? '');
$address = kimfresh_text($data['address'] ?? '', 255);

if ($name === '' && $storeName === '') {
    api_fail('Store name is required.');
}

$current = $conn->prepare("SELECT name, store_name, phone, address FROM retailer WHERE retailer_id = ? LIMIT 1");
$current->bind_param('i', $id);
$current->execute();
$existing = $current->get_result()->fetch_assoc();
$current->close();

if (!$existing) {
    api_fail('Retailer not found.', 404);
}

if ($name === '') {
    $name = $existing['name'];
}
if ($storeName === '') {
    $storeName = $existing['store_name'];
}
if ($phone === '') {
    $phone = $existing['phone'];
}
if ($address === '') {
    $address = $existing['address'];
}

$stmt = $conn->prepare("UPDATE retailer SET name = ?, store_name = ?, phone = ?, address = ? WHERE retailer_id = ?");
$stmt->bind_param('ssssi', $name, $storeName, $phone, $address, $id);
$stmt->execute();
$stmt->close();

api_json(['success' => true, 'message' => 'Profile updated']);
