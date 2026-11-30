<?php
// app/Controllers/LogsController.php — strict MVC Controller
class LogsController extends Controller
{
    public function index()
    {
        $this->requireAuth();

        require_once __DIR__ . '/../Models/Log.php';
        $model = new Log($this->conn);

        $current_admin_id = (int)$_SESSION['admin_id'];
        $is_superadmin = !empty($_SESSION['is_superadmin']); // PATCH-2: use session flag, not hardcoded id

        // --- PDF export ---
        if (isset($_GET['export_pdf'])) {
            $this->handlePdfExport($model, $is_superadmin, $current_admin_id);
            return;
        }

        // --- Pagination ---
        $limit  = 10;
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $offset = ($page - 1) * $limit;

        $total_rows  = $model->count($is_superadmin, $current_admin_id);
        $total_pages = (int)ceil($total_rows / $limit);
        $logs        = $model->getAll($is_superadmin, $current_admin_id, $limit, $offset);

        $this->view('logs/index', [
            'logs'           => $logs,
            'page'           => $page,
            'total_pages'    => $total_pages,
            'total_rows'     => $total_rows,
            'is_superadmin'  => $is_superadmin,
        ]);
    }

    private function handlePdfExport($model, $is_superadmin, $current_admin_id)
    {
        logActivity($this->conn, $current_admin_id, "Exported Activity Logs to PDF");

        require_once __DIR__ . '/../../lib/fpdf/fpdf.php';
        require_once __DIR__ . '/../helpers/KimFreshPdf.php';

        $pdf = new KimFreshPdf();
        $pdf->title = 'KimFresh Activity Logs';
        $pdf->subtitle = 'Activity Log Export';
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 18);

        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(195, 66, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetDrawColor(195, 66, 0);
        $pdf->Cell(50, 8, 'Admin Name', 1, 0, 'C', true);
        $pdf->Cell(90, 8, 'Action', 1, 0, 'C', true);
        $pdf->Cell(50, 8, 'Timestamp', 1, 1, 'C', true);

        $pdf->SetFont('Arial', '', 9);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(200, 200, 200);
        $rows = $model->getAllForPdf($is_superadmin, $current_admin_id);
        $fill = false; $count = 0;
        while ($row = $rows->fetch_assoc()) {
            $count++;
            $pdf->SetFillColor($fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255);
            $fill = !$fill;
            // FPDF core fonts are Latin-1, not HTML: convert instead of escaping.
            $admin  = $row['admin_name'] ? mb_convert_encoding($row['admin_name'], 'ISO-8859-1', 'UTF-8') : 'System';
            $action = mb_convert_encoding($row['action'] ?? '', 'ISO-8859-1', 'UTF-8');
            $pdf->Cell(50, 8, substr($admin, 0, 30), 1, 0, 'L', true);
            $pdf->Cell(90, 8, substr($action, 0, 60), 1, 0, 'L', true);
            $pdf->Cell(50, 8, date('M d, Y h:i A', strtotime($row['timestamp'])), 1, 1, 'C', true);
        }
        $pdf->Ln(3);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(0, 7, 'Total log entries: ' . $count, 0, 1, 'L');

        $pdf->Output('D', 'KimFresh_Activity_Logs.pdf');
        exit();
    }
}