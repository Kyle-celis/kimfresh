<?php
// app/Controllers/AnalyticsController.php — strict MVC Controller
class AnalyticsController extends Controller
{
    public function index()
    {
        $this->requireAuth();

        require_once __DIR__ . '/../Models/Analytics.php';

        // One resolved window drives every card, chart, table and export.
        $range = Analytics::resolveRange(
            $_GET['filter'] ?? 'all',
            $_GET['from'] ?? '',
            $_GET['to'] ?? ''
        );

        $model = new Analytics($this->conn);
        $data  = $model->getDashboard($range);

        $this->view('analytics/index', [
            'range'        => $range,
            'filter'       => $range['key'],
            'kpi'          => $data['kpi'],
            'prev_kpi'     => $data['prev_kpi'],
            'deltas'       => $data['deltas'],
            'orders'       => $data['orders'],
            'delivery'     => $data['delivery'],
            'cold'         => $data['cold'],
            'drivers'      => $data['drivers'],
            'products'     => $data['products'],
            'insights'     => $data['insights'],
            'limitations'  => $data['limitations'],
            'top_products' => $model->getTopProducts(5, $range['key'], $range['from'], $range['to']),
        ]);
    }

    public function viewDelivery()
    {
        $this->requireAuth();

        $order_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($order_id <= 0) {
            $this->redirect('/php-web/public/analytics');
        }

        require_once __DIR__ . '/../Models/Order.php';
        $orderModel = new Order($this->conn);

        $order = $orderModel->getById($order_id);
        if (!$order) { die("Order not found."); }

        $driver_name = $orderModel->getDriverName($order_id) ?? 'Unassigned';
        $sensor_data = $orderModel->getSensorData($order_id);
        $proof = $orderModel->getDeliveryProof($order_id);

        // 1. Fetch the latest live GPS (using order_id)
        $gps_query = "SELECT lat, lng FROM driver_locations WHERE order_id = ? ORDER BY created_at DESC LIMIT 1";
        $stmt = $this->conn->prepare($gps_query);
        $stmt->bind_param("i", $order_id);

        $stmt->execute();
        $live_gps = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // 3. Calculate Historical Duration
        $duration = "In Progress";
        $delivery_query = "SELECT picked_up_at, delivered_at, delivery_date FROM delivery WHERE order_id = ? LIMIT 1";
        $d_stmt = $this->conn->prepare($delivery_query);
        $d_stmt->bind_param("i", $order_id);
        $d_stmt->execute();
        $delivery_record = $d_stmt->get_result()->fetch_assoc();
        $d_stmt->close();

        if ($delivery_record) {
            $startTime = $delivery_record['picked_up_at'] ?? $delivery_record['delivery_date'];
            $endTime = $delivery_record['delivered_at'];

            if ($startTime && $endTime) {
                $start = new DateTime($startTime);
                $end = new DateTime($endTime);
                $diff = $start->diff($end);
                $duration = ($diff->h > 0) ? $diff->h . " hr, " . $diff->i . " mins" : $diff->i . " minutes";
            } elseif ($startTime && ($order['order_status'] === 'in_transit' || $order['order_status'] === 'picked_up')) {
                // ✅ Show live ticking duration
                $start = new DateTime($startTime);
                $now = new DateTime();
                $diff = $start->diff($now);
                $duration = $diff->i . " mins (In Progress)";
            }
        }

        $this->view('analytics/view', [
            'order_id'    => $order_id,
            'order'       => $order,
            'driver_name' => $driver_name,
            'sensor_data' => $sensor_data,
            'proof'       => $proof,
            'live_gps'    => $live_gps,
            'duration'    => $duration
        ]);
    }

    public function viewDriver()
    {
        $this->requireAuth();

        $driver_id = isset($_GET['driver_id']) ? (int)$_GET['driver_id'] : 0;
        if ($driver_id <= 0) {
            $this->redirect('/php-web/public/analytics');
        }

        // 1. Find the delivery that is actually live for this driver.
        //    Ordering by delivery_date alone picks a freshly assigned order, which
        //    has no GPS pings or sensor readings yet, while the in-transit trip is
        //    older. Prefer in-transit, then picked-up, then assigned, and use the
        //    newest GPS ping as the tie-breaker.
        $query = "SELECT d.order_id
                  FROM delivery d
                  WHERE d.driver_id = ?
                  ORDER BY CASE d.delivery_status
                               WHEN 'in_transit' THEN 0
                               WHEN 'picked_up'  THEN 1
                               WHEN 'assigned'   THEN 2
                               ELSE 3
                           END ASC,
                           (SELECT MAX(dl.created_at) FROM driver_locations dl WHERE dl.order_id = d.order_id) DESC,
                           d.delivery_date DESC
                  LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $driver_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // If the driver has no deliveries, redirect back
        if (!$res) {
            $this->redirect('/php-web/public/analytics');
        }

        // 2. Redirect to the viewDelivery page using that order ID
        $this->redirect('/php-web/public/analytics/view?id=' . $res['order_id']);
    }

    public function exportPdf()
    {
        $this->requireAuth();

        if (ob_get_length()) ob_end_clean();
        ob_start();

        require_once __DIR__ . '/../../lib/fpdf/fpdf.php';
        require_once __DIR__ . '/../helpers/KimFreshPdf.php';
        require_once __DIR__ . '/../Models/Analytics.php';

        $range = Analytics::resolveRange(
            $_GET['filter'] ?? 'all',
            $_GET['from'] ?? '',
            $_GET['to'] ?? ''
        );

        $model = new Analytics($this->conn);
        $data  = $model->getDashboard($range);
        $kpi   = $data['kpi'];
        $cold  = $data['cold'];

        $pdf = new KimFreshPdf();
        $pdf->title = 'KimFresh Analytics Report';
        $pdf->subtitle = 'Analytics Overview (' . $range['label'] . ')';
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 18);

        $pdf->SetFont('Arial', 'B', 12);
        $pdf->SetTextColor(33, 33, 33);
        $pdf->Cell(0, 8, 'Key Performance Indicators', 0, 1);
        $pdf->SetFont('Arial', '', 10);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(0, 7, 'Total Orders: ' . $kpi['total_orders'], 0, 1);
        $pdf->Cell(0, 7, 'Completed Deliveries: ' . $kpi['delivered'], 0, 1);
        $pdf->Cell(0, 7, 'Rejected Deliveries: ' . $kpi['rejected'], 0, 1);
        $pdf->Cell(0, 7, 'Estimated Earnings: PHP ' . number_format($kpi['earnings'], 2), 0, 1);

        $pdf->Ln(3);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->SetTextColor(33, 33, 33);
        $pdf->Cell(0, 8, 'Cold Chain', 0, 1);
        $pdf->SetFont('Arial', '', 10);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(0, 7, 'Valid Readings: ' . $cold['valid'] . ' (' . $cold['invalid'] . ' invalid excluded)', 0, 1);
        $pdf->Cell(0, 7, 'Average / Min / Max Temp: ' . ($cold['avg'] ?? 'n/a') . ' / ' . ($cold['min'] ?? 'n/a') . ' / ' . ($cold['max'] ?? 'n/a') . ' C', 0, 1);
        $pdf->Cell(0, 7, 'Readings above ' . $cold['threshold'] . ' C: ' . $cold['above_threshold'], 0, 1);

        $pdf->Ln(3);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->SetTextColor(33, 33, 33);
        $pdf->Cell(0, 8, 'Operational Insights', 0, 1);
        $pdf->SetFont('Arial', '', 9);
        $pdf->SetTextColor(0, 0, 0);
        foreach ($data['insights'] as $insight) {
            $pdf->MultiCell(0, 6, '- ' . $insight['title'] . ': ' . $insight['detail'], 0, 1);
        }

        $pdfData = $pdf->Output('S', 'KimFresh_Analytics.pdf');
        ob_end_clean();

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="KimFresh_Analytics.pdf"');
        header('Content-Length: ' . strlen($pdfData));
        echo $pdfData;
        exit;
    }

    public function exportCsv()
    {
        $this->requireAuth();

        require_once __DIR__ . '/../Models/Analytics.php';

        $range = Analytics::resolveRange(
            $_GET['filter'] ?? 'all',
            $_GET['from'] ?? '',
            $_GET['to'] ?? ''
        );

        $model = new Analytics($this->conn);
        $data  = $model->getDashboard($range);
        $kpi   = $data['kpi'];
        $cold  = $data['cold'];

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="KimFresh_Analytics.csv"');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['KimFresh Analytics', $range['label']]);
        fputcsv($output, []);
        fputcsv($output, ['Metric', 'Value']);

        fputcsv($output, ['Total Orders', $kpi['total_orders']]);
        fputcsv($output, ['Completed Deliveries', $kpi['delivered']]);
        fputcsv($output, ['Rejected Deliveries', $kpi['rejected']]);
        fputcsv($output, ['Pending Deliveries', $kpi['pending']]);
        fputcsv($output, ['In Transit', $kpi['in_transit']]);
        fputcsv($output, ['Cancelled', $kpi['cancelled']]);
        fputcsv($output, ['Estimated Earnings', number_format($kpi['earnings'], 2)]);

        fputcsv($output, []);
        fputcsv($output, ['Cold Chain', '']);
        fputcsv($output, ['Valid Readings', $cold['valid']]);
        fputcsv($output, ['Invalid Readings (excluded)', $cold['invalid']]);
        fputcsv($output, ['Average Temperature (C)', $cold['avg'] ?? 'n/a']);
        fputcsv($output, ['Min Temperature (C)', $cold['min'] ?? 'n/a']);
        fputcsv($output, ['Max Temperature (C)', $cold['max'] ?? 'n/a']);
        fputcsv($output, ['Readings above ' . $cold['threshold'] . ' C', $cold['above_threshold']]);
        fputcsv($output, ['Violation Events', $cold['events']['count']]);
        fputcsv($output, ['Average Humidity (%)', $cold['humidity']['avg'] ?? 'n/a']);

        fputcsv($output, []);
        fputcsv($output, ['Driver', 'Assigned', 'Completed', 'Rejected']);
        foreach ($data['drivers']['rows'] as $d) {
            fputcsv($output, [
                $d['name'],
                $d['assigned'],
                $d['completed'],
                $d['rejected'],
            ]);
        }

        fclose($output);
        exit;
    }
}
