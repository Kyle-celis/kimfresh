<?php
// public/api/driver_status.php — update the authenticated driver's availability
// and, optionally, the order preference they set for themselves.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
$auth = ApiAuth::require($conn, 'driver');
$driverId = (int)$auth['id'];

$data = kimfresh_json_body();
$status = isset($data['status']) ? (string)$data['status'] : '';
$preference = isset($data['order_preference']) ? (string)$data['order_preference'] : '';

if ($status === '' && $preference === '') {
    api_fail('Nothing to update.');
}

if ($status !== '' && !in_array($status, ['available', 'offline'], true)) {
    api_fail('Invalid status.');
}

// 'solo' = one order per trip; 'both' = open to grouped (multi-stop) trips too.
if ($preference !== '' && !in_array($preference, ['solo', 'both'], true)) {
    api_fail('Invalid order preference.');
}

// A driver holding an order they have not accepted yet can't just flip
// themselves back to 'available' — that would let dispatch double-book them.
if ($status === 'available') {
    $pending = $conn->prepare("SELECT COUNT(*) AS c FROM delivery WHERE driver_id = ? AND delivery_status = 'assigned'");
    $pending->bind_param('i', $driverId);
    $pending->execute();
    $hasPending = (int)($pending->get_result()->fetch_assoc()['c'] ?? 0);
    $pending->close();
    if ($hasPending > 0) {
        api_fail('Accept your assigned order first.', 409);
    }
}

if ($status !== '') {
    $stmt = $conn->prepare("
        UPDATE driver
        SET online_since = CASE
                WHEN ? = 'available' THEN
                    CASE WHEN status <> 'available' THEN NOW()
                         ELSE COALESCE(online_since, NOW()) END
                ELSE NULL
            END,
            status = ?
        WHERE driver_id = ? AND account_status = 'approved'
    ");
    $stmt->bind_param('ssi', $status, $status, $driverId);
    $stmt->execute();
    $updated = $stmt->affected_rows;
    $stmt->close();

    // MySQL reports 0 affected rows when the driver is already in the requested
    // state. That is a successful no-op, not a failure.
    if ($updated < 1) {
        $verify = $conn->prepare("SELECT status FROM driver WHERE driver_id = ? AND account_status = 'approved' LIMIT 1");
        $verify->bind_param('i', $driverId);
        $verify->execute();
        $current = $verify->get_result()->fetch_assoc();
        $verify->close();
        if (!$current) {
            api_fail('Unable to update availability.', 403);
        }
    }
}

if ($preference !== '') {
    $stmt = $conn->prepare("UPDATE driver SET order_preference = ? WHERE driver_id = ? AND account_status = 'approved'");
    $stmt->bind_param('si', $preference, $driverId);
    $stmt->execute();
    $updated = $stmt->affected_rows;
    $stmt->close();

    if ($updated < 1) {
        $verify = $conn->prepare("SELECT order_preference FROM driver WHERE driver_id = ? AND account_status = 'approved' LIMIT 1");
        $verify->bind_param('i', $driverId);
        $verify->execute();
        $current = $verify->get_result()->fetch_assoc();
        $verify->close();
        if (!$current) {
            api_fail('Unable to update order preference.', 403);
        }
    }
}

if ($status === 'available') {
    assignWaitingOrders($conn);
}

$message = $preference !== '' && $status === ''
    ? 'Order preference updated'
    : 'Status updated to ' . $status;

api_json(['success' => true, 'message' => $message]);
