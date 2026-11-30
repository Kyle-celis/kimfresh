<?php
// app/Controllers/ViewOrderController.php — strict MVC Controller
class ViewOrderController extends Controller
{
    private $model;

    private function boot()
    {
        require_once __DIR__ . '/../Models/Order.php';
        $this->model = new Order($this->conn);
    }

    public function show()
    {
        $this->requireAuth();
        $this->boot();

        $order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($order_id <= 0) {
            $this->redirect('/php-web/public/orders');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['approve_order'])) { $this->handleApprove($order_id); return; }
            if (isset($_POST['reject_order']))  { $this->handleReject($order_id); return; }
        }

        $order = $this->model->getById($order_id);
        if (!$order) { die("Order not found."); }

        $items = $this->model->getItems($order_id);
        $driver_name = $this->model->getDriverName($order_id) ?? 'No driver assigned yet';
        $proof = $this->model->getDeliveryProof($order_id);
        $sensor_data = $this->model->getSensorData($order_id);

        $this->view('orders/view', [
            'order_id'    => $order_id,
            'order'       => $order,
            'items'       => $items,
            'driver_name' => $driver_name,
            'proof'       => $proof,
            'sensor_data' => $sensor_data
        ]);
    }

    private function handleApprove($order_id)
    {
        if ($this->model->approveOrder($order_id)) {
            // Approving from the detailed view must dispatch like the list does:
            // assign this order to the next free driver, then sweep older orders
            // that were still waiting for one.
            autoAssignDriver($this->conn, $order_id);
            assignWaitingOrders($this->conn);
            logActivity($this->conn, $_SESSION['admin_id'], "Approved Order #$order_id (from View)");
        }
        $this->redirect("/php-web/public/orders/view?id=$order_id");
    }

    private function handleReject($order_id)
    {
        $reason = trim((string)($_POST['rejection_reason'] ?? ''));
        if ($this->model->rejectOrder($order_id, $reason)) {
            logActivity($this->conn, $_SESSION['admin_id'], "Rejected Order #$order_id (from View)" . ($reason !== '' ? " — Reason: $reason" : ''));
        }
        $this->redirect("/php-web/public/orders/view?id=$order_id");
    }

    public function exportPdf()
    {
        $this->requireAuth();

        $order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $this->boot();
        $order = $this->model->getById($order_id);
        $items = $this->model->getItems($order_id);

        if (!$order) { die("Order not found."); }

        if (ob_get_length()) ob_end_clean();
        ob_start();

        require_once __DIR__ . '/../../lib/fpdf/fpdf.php';
        require_once __DIR__ . '/../helpers/KimFreshPdf.php';

        $pdf = new KimFreshPdf();
        $pdf->title = 'KimFresh Order Receipt #' . $order_id;
        $pdf->subtitle = 'Order Details';
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 18);

        $pdf->SetFont('Arial', 'B', 12);
        $pdf->SetTextColor(33, 33, 33);
        $pdf->Cell(0, 8, 'Order #' . $order_id, 0, 1);
        $pdf->SetFont('Arial', '', 10);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(0, 7, 'Date: ' . date('M d, Y h:i A', strtotime($order['order_date'] ?? 'now')), 0, 1);
        $pdf->Cell(0, 7, 'Retailer: ' . ($order['retailer_name'] ?? 'Unknown'), 0, 1);
        $pdf->Cell(0, 7, 'Status: ' . strtoupper($order['order_status'] ?? 'PENDING'), 0, 1);
        $pdf->Cell(0, 7, 'Total Amount: PHP ' . number_format($order['total_amount'] ?? 0, 2), 0, 1);
        $pdf->Ln(4);

        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(195, 66, 0); $pdf->SetTextColor(255, 255, 255);
        $pdf->SetDrawColor(195, 66, 0);
        $pdf->Cell(90, 8, 'Product', 1, 0, 'C', true);
        $pdf->Cell(30, 8, 'Qty', 1, 0, 'C', true);
        $pdf->Cell(40, 8, 'Subtotal', 1, 1, 'C', true);

        $pdf->SetFont('Arial', '', 9); $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(200, 200, 200);
        $fill = false; $grandTotal = 0;
        if ($items && $items->num_rows > 0) {
            while ($item = $items->fetch_assoc()) {
                $price = $item['unit_price'] ?? $item['price'] ?? 0;
                $qty = $item['quantity'] ?? 1;
                $subtotal = $item['subtotal'] ?? ($price * $qty);
                $grandTotal += $subtotal;
                $pdf->SetFillColor($fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255);
                $fill = !$fill;
                // FPDF core fonts are Latin-1, not HTML: convert instead of escaping.
                $pdfName = mb_convert_encoding($item['product_name'] ?? $item['name'] ?? 'Unknown', 'ISO-8859-1', 'UTF-8');
                $pdf->Cell(90, 8, substr($pdfName, 0, 40), 1, 0, 'L', true);
                $pdf->Cell(30, 8, $qty, 1, 0, 'C', true);
                $pdf->Cell(40, 8, 'PHP ' . number_format($subtotal, 2), 1, 1, 'R', true);
            }
        } else {
            $pdf->Cell(160, 8, 'No items found.', 1, 1, 'C');
        }
        $pdf->Ln(2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(120, 8, 'Grand Total', 0, 0, 'R');
        $pdf->Cell(40, 8, 'PHP ' . number_format($grandTotal ?: ($order['total_amount'] ?? 0), 2), 0, 1, 'R');

        $pdfData = $pdf->Output('S', 'KimFresh_Order_'.$order_id.'.pdf');
        ob_end_clean();

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="KimFresh_Order_'.$order_id.'.pdf"');
        header('Content-Length: ' . strlen($pdfData));
        echo $pdfData;
        exit;
    }

    public function exportCsv()
    {
        $this->requireAuth();

        $order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $this->boot();
        $order = $this->model->getById($order_id);
        $items = $this->model->getItems($order_id);

        if (!$order) { die("Order not found."); }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="KimFresh_Order_'.$order_id.'.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Order ID', $order_id]);
        fputcsv($output, ['Retailer', $order['retailer_name'] ?? 'Unknown']);
        fputcsv($output, ['Date', date('M d, Y h:i A', strtotime($order['order_date'] ?? 'now'))]);
        fputcsv($output, ['Total Amount', $order['total_amount'] ?? 0]);
        fputcsv($output, []);
        fputcsv($output, ['Product', 'Quantity', 'Subtotal']);

        if ($items && $items->num_rows > 0) {
            while ($item = $items->fetch_assoc()) {
                $price = $item['unit_price'] ?? $item['price'] ?? 0;
                $qty = $item['quantity'] ?? 1;
                $subtotal = $item['subtotal'] ?? ($price * $qty);
                fputcsv($output, [
                    $item['product_name'] ?? $item['name'] ?? 'Unknown',
                    $qty,
                    $subtotal
                ]);
            }
        }
        fclose($output);
        exit;
    }
}
