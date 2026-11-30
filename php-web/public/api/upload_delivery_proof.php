<?php
// public/api/upload_delivery_proof.php — driver uploads proof, then delivery completes.
require_once __DIR__ . '/_bootstrap.php';

api_require_method(['POST']);
$auth = ApiAuth::require($conn, 'driver');
$driverId = (int)$auth['id'];

kimfresh_rate_limit_or_fail($conn, 'api_proof_upload', 10, 600, 'driver:' . $driverId);

$delivery_id = isset($_POST['delivery_id']) ? (int)$_POST['delivery_id'] : 0;
if ($delivery_id <= 0) {
    api_fail('Missing delivery_id.');
}

if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
    api_fail('Proof photo is required.');
}

$infoStmt = $conn->prepare("
    SELECT d.order_id, d.delivery_status
    FROM delivery d
    WHERE d.delivery_id = ? AND d.driver_id = ?
    LIMIT 1
");
$infoStmt->bind_param('ii', $delivery_id, $driverId);
$infoStmt->execute();
$info = $infoStmt->get_result()->fetch_assoc();
$infoStmt->close();

if (!$info) {
    api_fail('Delivery not found.', 404);
}
if (in_array($info['delivery_status'], ['delivered', 'cancelled'], true)) {
    api_fail('This delivery is already closed.', 409);
}

$order_id = (int)$info['order_id'];
$file = $_FILES['photo'];
if (($file['size'] ?? 0) <= 0 || $file['size'] > 8 * 1024 * 1024) {
    api_fail('Photo must be 8 MB or smaller.');
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
if (!isset($allowed[$mime])) {
    api_fail('Photo must be a JPG, PNG or WebP image.');
}
if (($img = @getimagesize($file['tmp_name'])) === false) {
    api_fail('The uploaded file is not a valid image.');
}
[$width, $height] = $img;
$maxDim = 4000;
if ($width > $maxDim || $height > $maxDim) {
    api_fail('Photo dimensions are too large (max ' . $maxDim . 'px).');
}
$ext = $allowed[$mime];

// Proof photos are stored outside the web root and served through an
// authenticated endpoint.
$uploadDir = dirname(__DIR__, 2) . '/storage/uploads/proofs';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true)) {
    api_fail('Upload folder could not be created.', 500);
}

$filename = 'delivery_' . $delivery_id . '_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
$target = $uploadDir . '/' . $filename;
if (!move_uploaded_file($file['tmp_name'], $target)) {
    api_fail('Could not save the photo.', 500);
}
@chmod($target, 0640);

$relativePath = 'proofs/' . $filename;

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("
        UPDATE delivery
        SET proof_photo = ?, proof_uploaded_at = NOW(), delivery_status = 'delivered', delivered_at = NOW()
        WHERE delivery_id = ? AND driver_id = ?
          AND delivery_status NOT IN ('delivered', 'cancelled')
    ");
    $stmt->bind_param('sii', $relativePath, $delivery_id, $driverId);
    $stmt->execute();
    if ($stmt->affected_rows < 1) {
        throw new RuntimeException('Delivery was not updated.');
    }
    $stmt->close();

    $stmt = $conn->prepare("UPDATE `order` SET order_status = 'delivered' WHERE order_id = ?");
    $stmt->bind_param('i', $order_id);
    $stmt->execute();
    $stmt->close();

    // Grouped deliveries: only free the driver after their last active order.
    $active = $conn->prepare("
        SELECT COUNT(*) AS c FROM delivery
        WHERE driver_id = ? AND delivery_id <> ?
          AND delivery_status IN ('assigned', 'picked_up', 'in_transit')
    ");
    $active->bind_param('ii', $driverId, $delivery_id);
    $active->execute();
    $remaining = (int)($active->get_result()->fetch_assoc()['c'] ?? 0);
    $active->close();

    if ($remaining === 0) {
        $stmt = $conn->prepare("UPDATE driver SET status = 'available', online_since = NOW() WHERE driver_id = ?");
        $stmt->bind_param('i', $driverId);
        $stmt->execute();
        $stmt->close();
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    @unlink($target);
    error_log('[KimFresh proof] ' . $e->getMessage());
    api_fail('Could not save the proof of delivery.', 500);
}

$proofUrl = rtrim((string)KIMFRESH_APP_URL, '/') . '/php-web/public/api/delivery_proof.php?delivery_id=' . $delivery_id;

api_json([
    'success' => true,
    'message' => 'Proof of delivery saved',
    'proof_photo' => $relativePath,
    'proof_url' => $proofUrl,
    'proof_uploaded_at' => date('Y-m-d H:i:s'),
]);
