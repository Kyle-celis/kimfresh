<?php
// public/api/login.php — driver/retailer login with hashed passwords and bearer tokens.
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../app/helpers/mailer.php';

api_require_method(['POST']);

// Broad IP limit plus a tighter per-email limit; both reset after 15 minutes.
kimfresh_rate_limit_or_fail($conn, 'api_login_ip', 30, 900);
$data = kimfresh_json_body();

$email    = kimfresh_email($data['email'] ?? '');
$password = is_string($data['password'] ?? null) ? $data['password'] : '';
$role     = $data['role'] ?? 'driver';

if ($email === '' || $password === '') {
    api_fail('Invalid email or password.', 401);
}

kimfresh_rate_limit_or_fail($conn, 'api_login_email', 10, 900, $email);

/** Create/refresh an OTP for a pending account and email it. */
function issueOtp($conn, string $table, string $idColumn, int $id, string $email, string $name, string $roleLabel): bool
{
    $otp = (string)random_int(100000, 999999);
    $expiresAt = date('Y-m-d H:i:s', time() + 10 * 60);
    $otpHash = kimfresh_otp_hash($otp);
    $sql = "UPDATE `$table` SET otp_code = ?, otp_expires_at = ? WHERE `$idColumn` = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssi', $otpHash, $expiresAt, $id);
    $stmt->execute();
    $stmt->close();

    if (!sendOTPEmail($email, $name, $otp, $roleLabel)) {
        error_log($roleLabel . ' OTP email failed for ' . $email . ': ' . kimfresh_last_mail_error());
        return false;
    }

    return true;
}

if ($role === 'retailer') {
    $stmt = $conn->prepare("SELECT * FROM retailer WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || empty($row['password_hash']) || !password_verify($password, $row['password_hash'])) {
        api_fail('Invalid email or password.', 401);
    }

    $status = $row['account_status'] ?? 'approved';
    if ($status === 'rejected' || $status === 'hidden') {
        api_fail('This account is not active. Please contact KimFresh.', 403);
    }

    if ($status === 'pending') {
        $name = $row['store_name'] ?: $row['name'];
        if (!issueOtp($conn, 'retailer', 'retailer_id', (int)$row['retailer_id'], $email, $name, 'Retailer')) {
            api_fail('We could not send the OTP email. Please try again.', 503);
        }
        api_json([
            'success' => false,
            'require_otp' => true,
            'retailer_id' => (int)$row['retailer_id'],
            'user_id' => (int)$row['retailer_id'],
            'message' => 'Enter the OTP sent to your email to activate your store account.',
        ]);
    }

    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE retailer SET password_hash = ? WHERE retailer_id = ?");
        $upd->bind_param('si', $newHash, $row['retailer_id']);
        $upd->execute();
        $upd->close();
    }

    // Only failed attempts should count toward the per-email lockout.
    kimfresh_rate_limit_clear($conn, 'api_login_email', $email);

    $token = ApiAuth::issue($conn, 'retailer', (int)$row['retailer_id']);
    api_json([
        'success' => true,
        'role' => 'retailer',
        'retailer_id' => (int)$row['retailer_id'],
        'user_id' => (int)$row['retailer_id'],
        'name' => $row['store_name'] ?: $row['name'],
        'store_name' => $row['store_name'],
        'token' => $token,
    ]);
}

// --- DRIVER LOGIN ---
$stmt = $conn->prepare("SELECT * FROM driver WHERE email = ? LIMIT 1");
$stmt->bind_param('s', $email);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || empty($row['password_hash']) || !password_verify($password, $row['password_hash'])) {
    api_fail('Invalid email or password.', 401);
}

$status = $row['account_status'] ?? 'approved';
if ($status === 'rejected' || $status === 'hidden') {
    api_fail('This driver account is not active. Please contact KimFresh.', 403);
}

if ($status === 'pending') {
    if (!issueOtp($conn, 'driver', 'driver_id', (int)$row['driver_id'], $email, $row['name'], 'Driver')) {
        api_fail('We could not send the OTP email. Please try again.', 503);
    }
    api_json([
        'success' => false,
        'require_otp' => true,
        'driver_id' => (int)$row['driver_id'],
        'message' => 'Enter the OTP sent to your email to activate your account.',
    ]);
}

if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
    $newHash = password_hash($password, PASSWORD_DEFAULT);
    $upd = $conn->prepare("UPDATE driver SET password_hash = ? WHERE driver_id = ?");
    $upd->bind_param('si', $newHash, $row['driver_id']);
    $upd->execute();
    $upd->close();
}

// Only failed attempts should count toward the per-email lockout.
kimfresh_rate_limit_clear($conn, 'api_login_email', $email);

$token = ApiAuth::issue($conn, 'driver', (int)$row['driver_id']);
api_json([
    'success' => true,
    'role' => 'driver',
    'driver_id' => (int)$row['driver_id'],
    'user_id' => (int)$row['driver_id'],
    'name' => $row['name'],
    'token' => $token,
]);
