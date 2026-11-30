<?php
// public/api/delivery_proof.php — authenticated proof-of-delivery image.
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../core/Auth.php';

api_require_method(['GET']);

$deliveryId = isset($_GET['delivery_id']) ? (int)$_GET['delivery_id'] : 0;
if ($deliveryId <= 0) {
    api_fail('Delivery ID required.');
}

$stmt = $conn->prepare("
    SELECT d.delivery_id, d.driver_id, d.proof_photo, o.retailer_id
    FROM delivery d
    JOIN `order` o ON o.order_id = d.order_id
    WHERE d.delivery_id = ?
    LIMIT 1
");
$stmt->bind_param('i', $deliveryId);
$stmt->execute();
$delivery = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$delivery) {
    // Auth gate first: probe for existence only after authentication.
    $identity = ApiAuth::optional($conn);
    if ($identity === null) {
        kimfresh_start_session();
        if (!kimfresh_admin_session($conn)) {
            api_fail('Authentication required.', 401);
        }
    }
    api_fail('Delivery not found.', 404);
}

$identity = ApiAuth::optional($conn);
$allowed = false;

if ($identity !== null) {
    if ($identity['role'] === 'retailer' && (int)$identity['id'] === (int)$delivery['retailer_id']) {
        $allowed = true;
    } elseif ($identity['role'] === 'driver' && (int)$identity['id'] === (int)$delivery['driver_id']) {
        $allowed = true;
    } elseif ($identity['role'] === 'admin') {
        $allowed = true;
    }
} else {
    kimfresh_start_session();
    if (kimfresh_admin_session($conn)) {
        $allowed = true;
    }
}

if (!$allowed) {
    api_fail('Authentication required.', 401);
}

if (empty($delivery['proof_photo'])) {
    api_fail('No proof photo for this delivery.', 404);
}

$filename = basename((string)$delivery['proof_photo']);
$candidates = [
    dirname(__DIR__, 2) . '/storage/uploads/proofs/' . $filename,
];

$path = $candidates[0];
if (!is_file($path) || !is_readable($path)) {
    api_fail('Not found.', 404);
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $path);
finfo_close($finfo);
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowedMimes, true)) {
    api_fail('Unsupported file type.', 415);
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . rawurlencode($filename) . '"');
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
