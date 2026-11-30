<?php
// public/api/forgot_password.php — send a password-reset OTP without leaking
// whether an email address is registered.
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../app/helpers/mailer.php';

api_require_method(['POST']);
kimfresh_rate_limit_or_fail($conn, 'api_forgot_ip', 10, 3600);

$data = kimfresh_json_body();
$email = kimfresh_email($data['email'] ?? '');
$role = strtolower(kimfresh_text($data['role'] ?? '', 20));

if ($email === '') {
    api_fail('Email is required.');
}

kimfresh_rate_limit_or_fail($conn, 'api_forgot_email', 5, 900, $email);

$account = null;

if ($role === '' || $role === 'driver') {
    $stmt = $conn->prepare("SELECT driver_id, name FROM driver WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $account = [
            'table' => 'driver',
            'id_column' => 'driver_id',
            'id' => (int)$row['driver_id'],
            'name' => $row['name'] ?: 'Driver',
            'role' => 'Driver',
        ];
    }
    $stmt->close();
}

if (!$account && ($role === '' || $role === 'retailer')) {
    $stmt = $conn->prepare("SELECT retailer_id, name, store_name FROM retailer WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $account = [
            'table' => 'retailer',
            'id_column' => 'retailer_id',
            'id' => (int)$row['retailer_id'],
            'name' => $row['store_name'] ?: ($row['name'] ?: 'Retailer'),
            'role' => 'Retailer',
        ];
    }
    $stmt->close();
}

// Same response for known and unknown addresses.
$genericResponse = [
    'success' => true,
    'message' => 'If that email is registered, an OTP has been sent.',
];

if (!$account) {
    api_json($genericResponse);
}

$otp = (string)random_int(100000, 999999);
$sql = "UPDATE {$account['table']}
        SET reset_otp = ?, reset_otp_expires = DATE_ADD(NOW(), INTERVAL 10 MINUTE)
        WHERE {$account['id_column']} = ?";
$update = $conn->prepare($sql);
$otpHash = kimfresh_otp_hash($otp);
$update->bind_param('si', $otpHash, $account['id']);
$update->execute();
$update->close();

$sent = sendOTPEmail($email, $account['name'], $otp, $account['role']);
if (!$sent) {
    error_log('[KimFresh forgot-password] OTP email failed for ' . $email . ': ' . kimfresh_last_mail_error());
}

api_json($genericResponse);
