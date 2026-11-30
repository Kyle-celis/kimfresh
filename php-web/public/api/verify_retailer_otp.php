<?php
// public/api/verify_retailer_otp.php — verify a retailer account OTP.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
kimfresh_rate_limit_or_fail($conn, 'api_verify_retailer', 15, 600);

$data = kimfresh_json_body();
$retailerId = (int)($data['retailer_id'] ?? 0);
$otp = preg_replace('/\D/', '', (string)($data['otp'] ?? '')) ?? '';

if ($retailerId <= 0 || $otp === '') {
    api_fail('Missing retailer ID or OTP.');
}

$stmt = $conn->prepare("SELECT otp_code, otp_expires_at, account_status FROM retailer WHERE retailer_id = ? LIMIT 1");
$stmt->bind_param('i', $retailerId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    api_fail('Invalid or expired OTP.', 400);
}
if ($row['account_status'] === 'approved') {
    api_json(['success' => true, 'message' => 'Account already verified.']);
}
if (!kimfresh_otp_matches($row['otp_code'] ?? null, $otp)) {
    api_fail('Invalid OTP.', 400);
}
if (!empty($row['otp_expires_at']) && strtotime($row['otp_expires_at']) < time()) {
    api_fail('OTP has expired. Please log in to request a new one.', 400);
}

$update = $conn->prepare("UPDATE retailer SET account_status = 'approved', otp_code = NULL, otp_expires_at = NULL
                          WHERE retailer_id = ? AND otp_code = ?");
$update->bind_param('is', $retailerId, $row['otp_code']);
$update->execute();
$ok = $update->affected_rows > 0;
$update->close();

if (!$ok) {
    api_fail('Verification failed. Please request a new OTP.', 409);
}

api_json(['success' => true, 'message' => 'Account verified. You can now log in.']);
