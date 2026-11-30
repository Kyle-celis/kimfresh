<?php
// app/Controllers/NotificationController.php — strict MVC Controller (JSON)
class NotificationController extends Controller
{
    public function index()
    {
        header('Content-Type: application/json');

        require_once __DIR__ . '/../../core/Auth.php';
        if (kimfresh_admin_session($this->conn) === null) {
            $this->json(['count' => 0, 'orders' => []], 401);
        }

        // 1. Count new pending orders
        $pending_res = $this->conn->query("SELECT COUNT(*) AS c FROM `order` WHERE order_status = 'pending'");
        $pending_count = (int)$pending_res->fetch_assoc()['c'];

        // 2. Count driver updates in last 10 minutes
        $time_threshold = date('Y-m-d H:i:s', strtotime('-10 minutes'));
        $logs_res = $this->conn->query("
            SELECT COUNT(*) AS c FROM activity_logs
            WHERE action LIKE 'Driver updated%'
            AND timestamp >= '$time_threshold'
        ");
        $log_count = (int)$logs_res->fetch_assoc()['c'];

        $notifications = [];

        // 3. Fetch pending orders
        if ($pending_count > 0) {
            $query = $this->conn->query("
                SELECT 'order' as type, o.order_id, r.name AS retailer_name, o.order_date, o.total_amount
                FROM `order` o
                LEFT JOIN retailer r ON o.retailer_id = r.retailer_id
                WHERE o.order_status = 'pending'
                ORDER BY o.order_date DESC
                LIMIT 5
            ");
            while ($row = $query->fetch_assoc()) {
                // These strings are inserted into HTML by the notification dropdowns.
                $row['retailer_name'] = htmlspecialchars((string)($row['retailer_name'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $notifications[] = $row;
            }
        }

        // 4. Fetch driver updates
        if ($log_count > 0) {
            $query = $this->conn->query("
                SELECT 'log' as type, log_id, action, timestamp,
                SUBSTRING_INDEX(SUBSTRING_INDEX(action, 'Driver ', -1), ' updated', 1) AS driver_name
                FROM activity_logs
                WHERE action LIKE 'Driver updated%'
                AND timestamp >= '$time_threshold'
                ORDER BY timestamp DESC
                LIMIT 5
            ");
            while ($row = $query->fetch_assoc()) {
                $row['action'] = htmlspecialchars((string)($row['action'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $row['driver_name'] = htmlspecialchars((string)($row['driver_name'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $notifications[] = $row;
            }
        }

        // 5. Sort by date desc
        usort($notifications, function($a, $b) {
            $timeA = $a['type'] === 'order' ? strtotime($a['order_date']) : strtotime($a['timestamp']);
            $timeB = $b['type'] === 'order' ? strtotime($b['order_date']) : strtotime($b['timestamp']);
            return $timeB - $timeA;
        });

        // 6. Top 5
        $notifications = array_slice($notifications, 0, 5);

        $this->json(['count' => $pending_count + $log_count, 'orders' => $notifications]);
    }
}