<?php
// public/api/driver_profile.php — read/update the authenticated driver profile.
require_once __DIR__ . '/_bootstrap.php';

$auth = ApiAuth::require($conn, 'driver');
$id = (int)$auth['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $conn->prepare("SELECT driver_id, name, email, phone, license_number, status, account_status, order_preference
                            FROM driver WHERE driver_id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        api_fail('Driver not found.', 404);
    }
    api_json($row);
}

api_require_method(['PUT']);

$data = kimfresh_json_body();
$name = kimfresh_text($data['name'] ?? '', 150);
$phone = kimfresh_phone($data['phone'] ?? '');
$license = kimfresh_text($data['license_number'] ?? '', 100);

if ($name === '') {
    api_fail('Name is required.');
}

$stmt = $conn->prepare("UPDATE driver SET name = ?, phone = ?, license_number = ? WHERE driver_id = ?");
$stmt->bind_param('sssi', $name, $phone, $license, $id);
$stmt->execute();
$stmt->close();

api_json(['success' => true, 'message' => 'Profile updated']);
