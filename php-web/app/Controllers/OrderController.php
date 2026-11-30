<?php
// app/Controllers/OrderController.php — strict MVC Controller
class OrderController extends Controller
{
    private $model;

    private function boot()
    {
        require_once __DIR__ . '/../Models/Order.php';
        $this->model = new Order($this->conn);
    }

    public function index()
    {
        $this->requireAuth();
        $this->boot();

        // --- Date range (weekly filtering) ---
        [$range, $rangeStart, $rangeEnd] = $this->resolveRange($_GET['range'] ?? 'all');

        // --- POST handlers ---
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!empty($_POST['bulk_action']) && isset($_POST['selected_orders'])) { $this->handleBulk(); return; }
            if (isset($_POST['approve_order']))  { $this->handleApprove(); return; }
            if (isset($_POST['reject_order']))   { $this->handleReject(); return; }
        }

        // --- PDF export ---
        if (isset($_GET['export_pdf'])) { $this->handlePdfExport(); return; }

        // --- Status counts ---
        $counts = $this->model->getStatusCounts();

        // --- Filter ---
        $allowedStatuses = ['all', 'pending', 'approved', 'waiting_for_pickup', 'in_transit', 'delivered', 'rejected', 'cancelled'];
        $current_filter = (string)($_GET['status'] ?? 'all');
        if (!in_array($current_filter, $allowedStatuses, true)) {
            $current_filter = 'all';
        }
        $statusWhere = $this->model->buildFilter($current_filter, $rangeStart, $rangeEnd);

        // --- Sorting ---
        $sort = (string)($_GET['sort'] ?? 'date_desc');
        $sortMap = [
            'id_asc'       => "o.order_id ASC",
            'id_desc'      => "o.order_id DESC",
            'date_asc'     => "o.order_date ASC",
            'date_desc'    => "o.order_date DESC",
            'retailer_asc' => "retailer_name ASC",
            'retailer_desc'=> "retailer_name DESC",
            'total_asc'    => "o.total_amount ASC",
            'total_desc'   => "o.total_amount DESC",
            'status_asc'   => "o.order_status ASC",
            'status_desc'  => "o.order_status DESC",
        ];
        if (!isset($sortMap[$sort])) {
            $sort = 'date_desc';
        }
        $orderBy = $sortMap[$sort];

        // --- Pagination ---
        $limit  = 10;
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $total_rows  = $this->model->count($statusWhere);
        $total_pages = (int)ceil($total_rows / $limit);
        $orders      = $this->model->getAll($statusWhere, $orderBy, $limit, $offset);

        // --- Grouped trips (one driver holding several active deliveries) ---
        $batches = [];
        $batchesByOrder = [];
        $batchRes = $this->conn->query("
            SELECT d.delivery_id, d.order_id, d.driver_id, d.delivery_status,
                   dr.name AS driver_name,
                   COALESCE(r.store_name, r.name) AS store_name
            FROM delivery d
            JOIN driver dr ON dr.driver_id = d.driver_id
            JOIN `order` o ON o.order_id = d.order_id
            LEFT JOIN retailer r ON r.retailer_id = o.retailer_id
            WHERE d.delivery_status IN ('assigned', 'picked_up', 'in_transit')
            ORDER BY d.driver_id ASC, d.delivery_id ASC
        ");
        if ($batchRes) {
            $grouped = [];
            while ($b = $batchRes->fetch_assoc()) {
                $grouped[(int)$b['driver_id']][] = $b;
            }
            foreach ($grouped as $driverId => $rows) {
                $count = count($rows);
                if ($count < 2) continue;   // a single order is not a batch
                $batches[] = [
                    'driver_id'   => $driverId,
                    'driver_name' => $rows[0]['driver_name'],
                    'count'       => $count,
                    'orders'      => $rows,
                ];
                foreach ($rows as $i => $b) {
                    $batchesByOrder[(int)$b['order_id']] = [
                        'driver_name' => $rows[0]['driver_name'],
                        'position'    => $i + 1,
                        'total'       => $count,
                        'driver_id'   => $driverId,
                    ];
                }
            }
        }

        $this->view('orders/index', [
            'counts'         => $counts,
            'current_filter' => $current_filter,
            'sort'           => $sort,
            'range'          => $range,
            'page'           => $page,
            'total_pages'    => $total_pages,
            'total_rows'     => $total_rows,
            'orders'         => $orders,
            'batches'        => $batches,
            'batchesByOrder' => $batchesByOrder,
        ]);
    }

    private function handleBulk()
    {
        $action   = $_POST['bulk_action'];
        $selected = $_POST['selected_orders'] ?? [];
        $reject_reason = trim((string)($_POST['bulk_rejection_reason'] ?? ''));
        $return_range  = trim((string)($_POST['return_range'] ?? 'all'));
        $success_count = 0;
        $fail_count    = 0;

        if (is_array($selected)) {
            foreach ($selected as $id) {
                $order_id = (int)$id;
                if ($action === 'approve') {
                    if ($this->model->approveOrder($order_id)) {
                        autoAssignDriver($this->conn, $order_id);
                        $success_count++;
                    } else {
                        $fail_count++;
                    }
                } elseif ($action === 'reject') {
                    if ($this->model->rejectOrder($order_id, $reject_reason)) $success_count++;
                    else $fail_count++;
                }
            }
        }

        assignWaitingOrders($this->conn);
        logActivity($this->conn, $_SESSION['admin_id'], "Bulk $action: $success_count success, $fail_count failed");

        $status = urlencode((string)($_GET['status'] ?? 'all'));
        $rangeQs = $return_range !== '' && $return_range !== 'all' ? '&range=' . urlencode($return_range) : '';
        $this->redirect("/php-web/public/orders?status=$status$rangeQs&bulk_success=" . (int)$success_count);
    }

    private function handleApprove()
    {
        $order_id = (int)$_POST['order_id'];

        if ($this->model->approveOrder($order_id)) {
            // Assign the nearest available driver, then sweep any older
            // approved orders that were still waiting for one.
            autoAssignDriver($this->conn, $order_id);
            assignWaitingOrders($this->conn);
            logActivity($this->conn, $_SESSION['admin_id'], "Approved Order #$order_id");
            $this->flash('success', "Order #$order_id approved successfully.");
            $this->redirect("/php-web/public/orders");
        } else {
            logActivity($this->conn, $_SESSION['admin_id'], "Approve FAILED Order #$order_id");
            $this->redirect("/php-web/public/orders?error=stock");
        }
    }

    private function handleReject()
    {
        $order_id = (int)$_POST['order_id'];
        $reason   = trim((string)($_POST['rejection_reason'] ?? ''));
        $return_range = trim((string)($_POST['return_range'] ?? 'all'));

        $this->model->rejectOrder($order_id, $reason);
        logActivity($this->conn, $_SESSION['admin_id'], "Rejected Order #$order_id" . ($reason !== '' ? " — Reason: $reason" : ''));

        $this->flash('success', "Order #$order_id rejected." . ($reason !== '' ? " Reason: $reason" : ''));
        $rangeQs = $return_range !== '' && $return_range !== 'all' ? '?range=' . urlencode($return_range) : '';
        $this->redirect("/php-web/public/orders$rangeQs");
    }

    /** Resolve the weekly/date filter into concrete SQL bounds. */
    private function resolveRange($range)
    {
        $today = new DateTimeImmutable('today');
        switch ($range) {
            case 'today':
                return ['today', $today->format('Y-m-d 00:00:00'), $today->format('Y-m-d 23:59:59')];
            case 'week':
                $monday = $today->modify('monday this week');
                return ['week', $monday->format('Y-m-d 00:00:00'), $today->format('Y-m-d 23:59:59')];
            case 'month':
                return ['month', $today->modify('first day of this month')->format('Y-m-d 00:00:00'), $today->format('Y-m-d 23:59:59')];
            default:
                return ['all', null, null];
        }
    }

    private function handlePdfExport()
    {
        logActivity($this->conn, $_SESSION['admin_id'], "Exported Orders to PDF");

        if (ob_get_length()) ob_end_clean();
        ob_start();

        require_once __DIR__ . '/../../lib/fpdf/fpdf.php';
        require_once __DIR__ . '/../helpers/KimFreshPdf.php';

        $pdf = new KimFreshPdf();
        $pdf->title = 'KimFresh Orders Report';
        $pdf->subtitle = 'Orders List';
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 18);

        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(195, 66, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetDrawColor(195, 66, 0);
        $h = 8;
        $pdf->Cell(14, $h, 'ID', 1, 0, 'C', true);
        $pdf->Cell(52, $h, 'Retailer', 1, 0, 'L', true);
        $pdf->Cell(28, $h, 'Status', 1, 0, 'C', true);
        $pdf->Cell(24, $h, 'Total', 1, 0, 'R', true);
        $pdf->Cell(42, $h, 'Driver', 1, 0, 'L', true);
        $pdf->Cell(30, $h, 'Date', 1, 1, 'C', true);

        $pdf->SetFont('Arial', '', 8);
        $pdf->SetDrawColor(200, 200, 200);
        $rows = $this->model->getAllForPdf();
        $fill = false;
        $count = 0; $total = 0;
        while ($row = $rows->fetch_assoc()) {
            $count++; $total += (float)($row['total_amount'] ?? 0);
            $pdf->SetFillColor($fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255);
            $fill = !$fill;
            $status = strtoupper($row['order_status'] ?? '');
            if (in_array($status, ['REJECTED','CANCELLED'])) $pdf->SetTextColor(220,38,38);
            elseif ($status === 'DELIVERED') $pdf->SetTextColor(21,128,61);
            else $pdf->SetTextColor(180,83,9);
            $pdf->Cell(14, 6, $row['order_id'], 1, 0, 'C', true);
            $pdf->SetTextColor(0,0,0);
            $pdf->Cell(52, 6, substr($row['retailer_name'] ?? '-', 0, 28), 1, 0, 'L', true);
            $pdf->Cell(28, 6, $status, 1, 0, 'C', true);
            $pdf->Cell(24, 6, number_format($row['total_amount'] ?? 0, 2), 1, 0, 'R', true);
            $pdf->Cell(42, 6, substr($row['driver_name'] ?? '-', 0, 22), 1, 0, 'L', true);
            $pdf->Cell(30, 6, date('M d, Y', strtotime($row['order_date'])), 1, 1, 'C', true);
        }
        $pdf->Ln(3);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(60, 7, 'Total orders: ' . $count, 0, 0, 'L');
        $pdf->Cell(0, 7, 'Total amount: PHP ' . number_format($total, 2), 0, 1, 'R');

        $pdfData = $pdf->Output('S', 'KimFresh_Orders.pdf');
        ob_end_clean();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="KimFresh_Orders.pdf"');
        header('Content-Length: ' . strlen($pdfData));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $pdfData;
        exit();
    }
    public function exportPdf()
    {
        $this->requireAuth();

        if (ob_get_length()) ob_end_clean();
        ob_start();
        require_once __DIR__ . '/../../lib/fpdf/fpdf.php';
        require_once __DIR__ . '/../helpers/KimFreshPdf.php';
        $pdf = new KimFreshPdf();
        $pdf->title = 'KimFresh Orders Report';
        $pdf->subtitle = 'Orders Export';
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(195, 66, 0); $pdf->SetTextColor(255, 255, 255);
        $pdf->SetDrawColor(195, 66, 0);
        $pdf->Cell(30, 8, 'Order ID', 1, 0, 'C', true);
        $pdf->Cell(70, 8, 'Retailer', 1, 0, 'C', true);
        $pdf->Cell(40, 8, 'Total', 1, 0, 'C', true);
        $pdf->Cell(40, 8, 'Status', 1, 1, 'C', true);
        $pdf->SetFont('Arial', '', 9); $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(200, 200, 200);

        require_once __DIR__ . '/../Models/Order.php';
        $model = new Order($this->conn);
        $orders = $model->getAllForPdf();
        $fill = false; $count = 0; $total = 0;
        while ($row = $orders->fetch_assoc()) {
            $count++; $total += (float)($row['total_amount'] ?? 0);
            $pdf->SetFillColor($fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255);
            $fill = !$fill;
            $status = strtoupper($row['order_status'] ?? '');
            if (in_array($status, ['REJECTED','CANCELLED'])) $pdf->SetTextColor(220,38,38);
            elseif ($status === 'DELIVERED') $pdf->SetTextColor(21,128,61);
            else $pdf->SetTextColor(180,83,9);
            $pdf->Cell(30, 8, $row['order_id'], 1, 0, 'C', true);
            $pdf->SetTextColor(0,0,0);
            $pdf->Cell(70, 8, substr($row['retailer_name'] ?? '-', 0, 30), 1, 0, 'L', true);
            $pdf->Cell(40, 8, 'PHP ' . number_format($row['total_amount'] ?? 0, 2), 1, 0, 'R', true);
            $pdf->Cell(40, 8, $status, 1, 1, 'C', true);
        }
        $pdf->Ln(3);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(60, 7, 'Total orders: ' . $count, 0, 0, 'L');
        $pdf->Cell(0, 7, 'Total amount: PHP ' . number_format($total, 2), 0, 1, 'R');
        $pdfData = $pdf->Output('S', 'KimFresh_Orders.pdf');
        ob_end_clean();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="KimFresh_Orders.pdf"');
        header('Content-Length: ' . strlen($pdfData));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $pdfData; exit;
    }

    public function exportCsv()
    {
        $this->requireAuth();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="KimFresh_Orders.csv"');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Order ID', 'Retailer', 'Total', 'Status']);
        
        require_once __DIR__ . '/../Models/Order.php';
        $model = new Order($this->conn);
        $orders = $model->getAllForPdf();
        while ($row = $orders->fetch_assoc()) {
            fputcsv($output, [$row['order_id'], $row['retailer_name'], $row['total_amount'], $row['order_status']]);
        }
        fclose($output); exit;
    }
}
