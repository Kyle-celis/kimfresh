<?php
// public/api/reset_password.php — complete a password reset with a valid OTP.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
kimfresh_rate_limit_or_fail($conn, 'api_reset', 15, 900);

$data = kimfresh_json_body();
$email = kimfresh_email($data['email'] ?? '');
$otp = preg_replace('/\D/', '', (string)($data['otp'] ?? '')) ?? '';
$newPassword = is_string($data['new_password'] ?? null) ? $data['new_password'] : '';
$role = strtolower(kimfresh_text($data['role'] ?? '', 20));

if ($email === '' || $otp === '' || $newPassword === '') {
    api_fail('Email, OTP and new password are required.');
}
if (!kimfresh_valid_password($newPassword)) {
    api_fail('Password must be 8-72 characters and include at least one letter and one number.');
}

$account = null;

if ($role === '' || $role === 'driver') {
    $stmt = $conn->prepare("SELECT driver_id, reset_otp, reset_otp_expires FROM driver WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $account = ['table' => 'driver', 'id_column' => 'driver_id', 'id' => (int)$row['driver_id'], 'row' => $row];
    }
    $stmt->close();
}

if (!$account && ($role === '' || $role === 'retailer')) {
    $stmt = $conn->prepare("SELECT retailer_id, reset_otp, reset_otp_expires FROM retailer WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $account = ['table' => 'retailer', 'id_column' => 'retailer_id', 'id' => (int)$row['retailer_id'], 'row' => $row];
    }
    $stmt->close();
}

if (!$account) {
    api_fail('Invalid or expired OTP.', 400);
}

$row = $account['row'];
$expired = empty($row['reset_otp_expires']) || strtotime($row['reset_otp_expires']) < time();
if ($expired || !kimfresh_otp_matches($row['reset_otp'] ?? null, $otp)) {
    api_fail('Invalid or expired OTP.', 400);
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);
$sql = "UPDATE {$account['table']}
        SET password_hash = ?, reset_otp = NULL, reset_otp_expires = NULL, otp_code = NULL, otp_expires_at = NULL
        WHERE {$account['id_column']} = ?";
$update = $conn->prepare($sql);
$update->bind_param('si', $newHash, $account['id']);
$update->execute();
$ok = $update->affected_rows > 0;
$update->close();

if (!$ok) {
    api_fail('Failed to update password.', 500);
}

// Password changes invalidate every existing mobile session for that account.
ApiAuth::revokeAllFor($conn, $account['table'] === 'driver' ? 'driver' : 'retailer', $account['id']);

api_json(['success' => true, 'message' => 'Password reset successfully. Please log in again.']);
