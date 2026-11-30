<?php
// app/Controllers/TrackingController.php — strict MVC Controller (JSON)
class TrackingController extends Controller
{
    public function index()
    {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');

        $order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

        if ($order_id <= 0) {
            $this->json(['success' => false, 'message' => 'Invalid order ID'], 400);
        }

        // Tracking data is private: allow a logged-in admin or a bearer token
        // belonging to the retailer/driver on this order.
        $identity = ApiAuth::optional($this->conn);
        $isAdmin = kimfresh_admin_session($this->conn) !== null;
        $allowed = $isAdmin;

        if (!$allowed && $identity !== null) {
            if ($identity['role'] === 'retailer') {
                $owner = $this->conn->prepare("SELECT order_id FROM `order` WHERE order_id = ? AND retailer_id = ?");
                $owner->bind_param('ii', $order_id, $identity['id']);
                $owner->execute();
                $allowed = (bool)$owner->get_result()->fetch_assoc();
                $owner->close();
            } elseif ($identity['role'] === 'driver') {
                $owner = $this->conn->prepare("SELECT delivery_id FROM delivery WHERE order_id = ? AND driver_id = ?");
                $owner->bind_param('ii', $order_id, $identity['id']);
                $owner->execute();
                $allowed = (bool)$owner->get_result()->fetch_assoc();
                $owner->close();
            } elseif ($identity['role'] === 'admin') {
                $allowed = true;
            }
        }

        if (!$allowed) {
            $this->json(['success' => false, 'message' => 'Authentication required'], 401);
        }

        // Latest driver GPS ping is stored in driver_locations; fall back to any
        // legacy value kept on the order row.
        $stmt = $this->conn->prepare("
            SELECT
                COALESCE(dl.lat, o.driver_lat) AS driver_lat,
                COALESCE(dl.lng, o.driver_lng) AS driver_lng,
                COALESCE(o.retailer_lat, r.lat) AS retailer_lat,
                COALESCE(o.retailer_lng, r.lng) AS retailer_lng,
                o.order_status,
                COALESCE(r.store_name, r.name) AS retailer_name, r.address AS retailer_address
            FROM `order` o
            LEFT JOIN retailer r ON o.retailer_id = r.retailer_id
            LEFT JOIN (
                SELECT order_id, lat, lng
                FROM driver_locations
                WHERE order_id = ?
                ORDER BY created_at DESC, id DESC
                LIMIT 1
            ) dl ON dl.order_id = o.order_id
            WHERE o.order_id = ?
        ");
        $stmt->bind_param("ii", $order_id, $order_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row) {
            $this->json(['success' => false, 'message' => 'Order not found']);
        }

        $this->json([
            'success'      => true,
            'driver_lat'   => $row['driver_lat']   !== null ? (float)$row['driver_lat']   : null,
            'driver_lng'   => $row['driver_lng']   !== null ? (float)$row['driver_lng']   : null,
            'retailer_lat' => $row['retailer_lat'] !== null ? (float)$row['retailer_lat'] : null,
            'retailer_lng' => $row['retailer_lng'] !== null ? (float)$row['retailer_lng'] : null,
            'retailer_name' => $row['retailer_name'] ?? null,
            'retailer_address' => $row['retailer_address'] ?? null,
            'order_status' => $row['order_status'],
        ]);
    }
}