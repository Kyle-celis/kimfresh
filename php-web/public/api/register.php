<?php
// public/api/register.php — creates a retailer (with store details) or driver account.
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../app/helpers/mailer.php';

api_require_method(['POST']);
kimfresh_rate_limit_or_fail($conn, 'api_register', 10, 3600);

$data = kimfresh_json_body();
if (!$data) {
    api_fail('Invalid request.');
}

$name      = kimfresh_text($data['name'] ?? '', 150);
$email     = kimfresh_email($data['email'] ?? '');
$password  = is_string($data['password'] ?? null) ? $data['password'] : '';
$phone     = kimfresh_phone($data['phone'] ?? '');
$address   = kimfresh_text($data['address'] ?? '', 255);
$storeName = kimfresh_text($data['store_name'] ?? '', 150);
$license   = kimfresh_text($data['license_number'] ?? '', 100);
$role      = (string)($data['role'] ?? '');

if (!in_array($role, ['driver', 'retailer'], true)) {
    api_fail('Please choose a valid account type.');
}
if ($name === '' || $email === '' || $password === '' || $phone === '') {
    api_fail('Name, email, password and phone are required.');
}
if (!kimfresh_valid_password($password)) {
    api_fail('Password must be 8-72 characters and include at least one letter and one number.');
}

$expiresAt = date('Y-m-d H:i:s', time() + 10 * 60);
$otp = (string)random_int(100000, 999999);
$otpHash = kimfresh_otp_hash($otp);
$hash = password_hash($password, PASSWORD_DEFAULT);

if ($role === 'driver') {
    if ($license === '') {
        api_fail('License number is required.');
    }

    $check = $conn->prepare("SELECT driver_id FROM driver WHERE email = ?");
    $check->bind_param('s', $email);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        api_fail('This email is already registered.', 409);
    }
    $check->close();

    $stmt = $conn->prepare("INSERT INTO driver (name, email, phone, password_hash, license_number, status, account_status, otp_code, otp_expires_at)
        VALUES (?, ?, ?, ?, ?, 'offline', 'pending', ?, ?)");
    $stmt->bind_param('sssssss', $name, $email, $phone, $hash, $license, $otpHash, $expiresAt);

    try {
        $stmt->execute();
    } catch (Throwable $e) {
        error_log('[KimFresh register] driver insert failed: ' . $e->getMessage());
        api_fail('Registration failed. Please try again.', 500);
    }
    $stmt->close();

    $driverId = (int)$conn->insert_id;
    if (!sendOTPEmail($email, $name, $otp, 'Driver')) {
        error_log('Driver verification email failed for ' . $email . ': ' . kimfresh_last_mail_error());
        $del = $conn->prepare("DELETE FROM driver WHERE driver_id = ?");
        $del->bind_param('i', $driverId);
        $del->execute();
        $del->close();
        api_fail('We could not send the verification email. Please try again.', 503);
    }

    api_json([
        'success' => true,
        'message' => 'Account created. Enter the OTP sent to your email to verify your account.',
        'driver_id' => $driverId,
    ]);
}

// ---- Retailer registration ----
if ($storeName === '') {
    api_fail('Store name is required.');
}
if ($address === '') {
    api_fail('Store address is required.');
}

$hasLat = isset($data['lat']) && $data['lat'] !== '';
$hasLng = isset($data['lng']) && $data['lng'] !== '';
if ($hasLat !== $hasLng) {
    api_fail('Store latitude and longitude must be provided together.');
}
if ($hasLat && (!is_numeric($data['lat']) || !is_numeric($data['lng']))) {
    api_fail('Invalid store location.');
}
$lat = $hasLat ? (float)$data['lat'] : null;
$lng = $hasLng ? (float)$data['lng'] : null;
if ($lat !== null && ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) {
    api_fail('Store location is outside the valid map range.');
}

$check = $conn->prepare("SELECT retailer_id FROM retailer WHERE email = ?");
$check->bind_param('s', $email);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    api_fail('This email is already registered.', 409);
}
$check->close();

// Build a unique 6-digit customer code.
$customerCode = '';
for ($i = 0; $i < 20; $i++) {
    $candidate = (string)random_int(100000, 999999);
    $codeCheck = $conn->prepare("SELECT retailer_id FROM retailer WHERE customer_code = ?");
    $codeCheck->bind_param('s', $candidate);
    $codeCheck->execute();
    if ($codeCheck->get_result()->num_rows === 0) {
        $customerCode = $candidate;
        $codeCheck->close();
        break;
    }
    $codeCheck->close();
}
if ($customerCode === '') {
    $customerCode = (string)random_int(100000, 999999);
}

$stmt = $conn->prepare("INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status, otp_code, otp_expires_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)");
$stmt->bind_param('sssssssddss', $name, $storeName, $email, $phone, $hash, $address, $customerCode, $lat, $lng, $otpHash, $expiresAt);

try {
    $stmt->execute();
} catch (Throwable $e) {
    error_log('[KimFresh register] retailer insert failed: ' . $e->getMessage());
    api_fail('Registration failed. Please try again.', 500);
}
$stmt->close();

$retailerId = (int)$conn->insert_id;
if (!sendOTPEmail($email, $storeName, $otp, 'Retailer')) {
    error_log('Retailer verification email failed for ' . $email . ': ' . kimfresh_last_mail_error());
    $del = $conn->prepare("DELETE FROM retailer WHERE retailer_id = ?");
    $del->bind_param('i', $retailerId);
    $del->execute();
    $del->close();
    api_fail('We could not send the verification email. Please try again.', 503);
}

api_json([
    'success' => true,
    'message' => 'Store registered. Enter the OTP sent to your email to verify your account.',
    'retailer_id' => $retailerId,
    'customer_code' => $customerCode,
]);
