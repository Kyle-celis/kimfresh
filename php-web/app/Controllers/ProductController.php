<?php
// app/Controllers/ProductController.php — strict MVC Controller
class ProductController extends Controller
{
    private $productModel;
    private $storeModel;

    private function boot()
    {
        require_once __DIR__ . '/../Models/Product.php';
        require_once __DIR__ . '/../Models/Store.php';
        $this->productModel = new Product($this->conn);
        $this->storeModel   = new Store($this->conn);
    }

    public function index()
    {
        $this->requireAuth();
        $this->boot();

        // --- Handle POST actions ---
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['toggle_manual']))  { $this->handleToggleManual(); return; }
            if (isset($_POST['reset_schedule'])) { $this->handleResetSchedule(); return; }
            if (isset($_POST['save_product']))   { $this->handleSave(); return; }
            if (isset($_POST['delete_product'])) { $this->handleDelete(); return; }
        }

        // --- Handle PDF export ---
        if (isset($_GET['export_pdf'])) { $this->handlePdfExport(); return; }

        // --- Store status ---
        $store = $this->storeModel->get();
        $is_store_open = $this->computeStoreOpen($store);

        // --- Stats ---
        $stats = $this->productModel->getStats();
        $total_products     = $stats['total'];
        $low_stock          = $stats['low_stock'];
        $available_products = $stats['available'];
        $out_of_stock        = $stats['out_of_stock'];

        // --- Sorting & pagination ---
        $sort = $_GET['sort'] ?? 'id_asc';
        $sortMap = [
            'name_asc'   => "name ASC",         'name_desc'  => "name DESC",
            'price_asc'  => "unit_price ASC",   'price_desc' => "unit_price DESC",
            'stock_asc'  => "stock_quantity ASC", 'stock_desc'=> "stock_quantity DESC",
        ];
        if (!isset($sortMap[$sort])) {
            $sort = 'id_asc';
        }
        $orderBy = $sortMap[$sort] ?? "product_id ASC";

        $limit  = 7;
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $total_rows = $this->productModel->countAll();
        $total_pages = (int)ceil($total_rows / $limit);
        $products = $this->productModel->getAll($orderBy, $limit, $offset);

        

        $this->view('products/index', [
            'store'             => $store,
            'is_store_open'     => $is_store_open,
            'total_products'    => $total_products,
            'low_stock'         => $low_stock,
            'available_products'=> $available_products,
            'out_of_stock'      => $out_of_stock,
            'products'          => $products,
            'sort'              => $sort,
            'page'              => $page,
            'total_pages'       => $total_pages,
            
        ]);
    }

    private function computeStoreOpen($store)
    {
        // PHP's timezone is set from APP_TIMEZONE in config/bootstrap.php.
        $current_time = date('H:i:s');
        if (!is_array($store)) {
            return false;
        }
        $open_time  = $store['open_time']  ?? '08:00:00';
        $close_time = $store['close_time'] ?? '17:00:00';
        if (isset($store['manual_override']) && $store['manual_override'] !== null) {
            return ($store['manual_override'] == 1);
        }
        if ($open_time <= $close_time) {
            return ($current_time >= $open_time && $current_time <= $close_time);
        }
        return ($current_time >= $open_time || $current_time <= $close_time);
    }

    private function handleToggleManual()
    {
        $override = (int)$_POST['override_value'];
        $this->storeModel->setManualOverride($override);
        logActivity($this->conn, $_SESSION['admin_id'], $override ? "Manually Opened Store" : "Manually Closed Store");
        $this->redirect('/php-web/public/products');
    }

    private function handleResetSchedule()
    {
        $this->storeModel->resetOverride();
        logActivity($this->conn, $_SESSION['admin_id'], "Reset Store to Auto Schedule");
        $this->redirect('/php-web/public/products');
    }

    private function handleSave()
    {
        require_once __DIR__ . '/../../core/Input.php';
        $product_id = (int)($_POST['product_id'] ?? 0);
        $name        = kimfresh_text($_POST['name'] ?? '', 150);
        $description = kimfresh_text($_POST['description'] ?? '', 1000);
        $sku         = kimfresh_text($_POST['sku'] ?? '', 50);
        $price       = (float)($_POST['unit_price'] ?? 0);
        $stock       = (int)($_POST['stock_quantity'] ?? 0);
        $reorder     = (int)($_POST['reorder_level'] ?? 0);

        if ($name === '') {
            $this->flash('error', 'Product name is required.');
            $this->redirect('/php-web/public/products');
        }

        // Prevent adding or editing while the store is open
        $store = $this->storeModel->get();
        if ($this->computeStoreOpen($store)) {
            $this->flash('error', 'You cannot modify products while the store is open. Please deactivate the store first.');
            $this->redirect('/php-web/public/products');
        }

        if ($price < 0 || $stock < 0 || $reorder < 0) {
            $this->flash('error', "Error: Price, Stock, and Reorder level cannot be negative!");
            $this->redirect('/php-web/public/products');
        }

        $existingImage = null;
        $deletedProduct = null;
        if (!empty($product_id)) {
            $existing = $this->productModel->findById($product_id);
            $existingImage = $existing['image'] ?? null;
            if ($sku === '' && !empty($existing['sku'])) {
                $sku = $existing['sku'];
            }
        } else {
            // Re-adding a deleted product restores its row (and order history)
            // instead of creating a second product with the same name.
            $deletedProduct = $this->productModel->findDeletedByName($name);
            if ($deletedProduct) {
                $existingImage = $deletedProduct['image'] ?? null;
            }
        }

        [$image, $uploadError] = $this->handleImageUpload($existingImage);
        if ($uploadError !== null) {
            $this->flash('error', $uploadError);
            $this->redirect('/php-web/public/products');
        }

        if (empty($product_id)) {
            if ($deletedProduct) {
                $restoredId = (int)$deletedProduct['product_id'];
                $restoredSku = trim((string)$deletedProduct['sku']);
                if ($restoredSku === '') $restoredSku = $this->productModel->nextSku();
                $this->productModel->restore($restoredId, $name, $description, $restoredSku, $price, $stock, $reorder, $image);
                logActivity($this->conn, $_SESSION['admin_id'], "Restored deleted product: " . $name);
                $this->flash('success', "Previously deleted product restored (order history kept).");
                $_SESSION['highlight_products'] = [$restoredId];
            } else {
                $sku = $this->productModel->nextSku();
                $newId = $this->productModel->create($name, $description, $sku, $price, $stock, $reorder, $image);
                logActivity($this->conn, $_SESSION['admin_id'], "Added new product: " . $name);
                $this->flash('success', "Product successfully added.");
                $_SESSION['highlight_products'] = [$newId];
            }
        } else {
            $this->productModel->update($product_id, $name, $description, $sku, $price, $stock, $reorder, $image);
            logActivity($this->conn, $_SESSION['admin_id'], "Updated product: " . $name);
            $this->flash('success', "Product successfully updated.");
            $_SESSION['highlight_products'] = [$product_id];
        }
        $this->redirect('/php-web/public/products');
    }

    /**
     * Saves an uploaded product photo under public/uploads/products.
     * Returns [relative path|null, error message|null].
     */
    private function handleImageUpload($existing = null)
    {
        if (!isset($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [$existing, null];
        }

        $file = $_FILES['image'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [null, 'The product image could not be uploaded. Please try again.'];
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            return [null, 'Product image must be 5 MB or smaller.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowed[$mime])) {
            return [null, 'Product image must be a JPG, PNG or WebP file.'];
        }
        $ext = $allowed[$mime];

        $uploadDir = __DIR__ . '/../../public/uploads/products';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
            return [null, 'The product image folder could not be created.'];
        }

        $filename = 'product_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
            return [null, 'The product image could not be saved.'];
        }

        // Remove the previous photo when it lives in our uploads folder.
        if (!empty($existing) && strpos($existing, '/uploads/products/') !== false) {
            $oldPath = __DIR__ . '/../../public' . substr($existing, strlen('/php-web/public'));
            if (is_file($oldPath)) @unlink($oldPath);
        }

        return ['/php-web/public/uploads/products/' . $filename, null];
    }

    private function handleDelete()
    {
        $store = $this->storeModel->get();
        if ($this->computeStoreOpen($store)) {
            $this->flash('error', 'You cannot modify products while the store is open. Please deactivate the store first.');
            $this->redirect('/php-web/public/products');
        }

        $product_id = (int)$_POST['product_id'];
        $product = $this->productModel->findById($product_id);
        $this->productModel->delete($product_id);

        // Keep the photo on disk: a later re-add restores the same row.
        logActivity($this->conn, $_SESSION['admin_id'], "Deleted Product (soft): " . ($product['name'] ?? 'Unknown'));
        $this->flash('success', "Product deleted. Adding the same name again will restore it.");
        $this->redirect('/php-web/public/products');
    }

            private function handlePdfExport()
    {
        logActivity($this->conn, $_SESSION['admin_id'], "Exported Products to PDF");

        // Clear buffers
        if (ob_get_length()) ob_end_clean();
        ob_start();

        require_once __DIR__ . '/../../lib/fpdf/fpdf.php';
        require_once __DIR__ . '/../helpers/KimFreshPdf.php';

        $pdf = new KimFreshPdf();
        $pdf->title = 'KimFresh Product Inventory';
        $pdf->subtitle = 'Product Inventory Report';
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 18);

        // Table header
        $headerFill = [195, 66, 0];
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor($headerFill[0], $headerFill[1], $headerFill[2]);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetDrawColor(195, 66, 0);
        $h = 9;
        $pdf->Cell(62, $h, 'Product Name', 1, 0, 'C', true);
        $pdf->Cell(28, $h, 'SKU',          1, 0, 'C', true);
        $pdf->Cell(28, $h, 'Price (PHP)',  1, 0, 'C', true);
        $pdf->Cell(18, $h, 'Stock',        1, 0, 'C', true);
        $pdf->Cell(26, $h, 'Low Stock Threshold', 1, 0, 'C', true);
        $pdf->Cell(28, $h, 'Status',       1, 1, 'C', true);

        // Data
        $pdf->SetFont('Arial', '', 9);
        $pdf->SetDrawColor(200, 200, 200);
        $rows = $this->productModel->getAllForPdf();

        $fill = false;
        $count = 0;
        $totalValue = 0;
        while ($row = $rows->fetch_assoc()) {
            $count++;
            $totalValue += (float)($row['unit_price'] ?? 0) * (int)($row['stock_quantity'] ?? 0);

            // zebra striping
            if ($fill) {
                $pdf->SetFillColor(245, 245, 245);
            } else {
                $pdf->SetFillColor(255, 255, 255);
            }
            $fill = !$fill;

            $status = strtoupper($row['status'] ?? 'available');
            // status color
            if ($status === 'OUT OF STOCK') {
                $pdf->SetTextColor(220, 38, 38);
            } elseif ($status === 'LOW STOCK') {
                $pdf->SetTextColor(180, 83, 9);
            } else {
                $pdf->SetTextColor(21, 128, 61);
            }

            $pdf->Cell(62, 8, substr($row['name'] ?? '', 0, 36), 1, 0, 'L', true);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Cell(28, 8, $row['sku'] ?? '', 1, 0, 'C', true);
            $pdf->Cell(28, 8, number_format($row['unit_price'] ?? 0, 2), 1, 0, 'R', true);
            $pdf->Cell(18, 8, $row['stock_quantity'] ?? 0, 1, 0, 'C', true);
            $pdf->Cell(26, 8, $row['reorder_level'] ?? 0, 1, 0, 'C', true);
            $pdf->Cell(28, 8, $status, 1, 1, 'C', true);
        }

        // Summary block
        $pdf->Ln(4);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetTextColor(33, 33, 33);
        $pdf->SetFillColor(240, 240, 240);
        $pdf->Cell(0, 8, 'Summary', 0, 1, 'L');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(60, 7, 'Total products:', 0, 0, 'L');
        $pdf->Cell(0, 7, $count, 0, 1, 'L');
        $pdf->Cell(60, 7, 'Total stock value:', 0, 0, 'L');
        $pdf->Cell(0, 7, 'PHP ' . number_format($totalValue, 2), 0, 1, 'L');

        // Capture output as a string to prevent corruption
        $pdfData = $pdf->Output('S', 'KimFresh_Products.pdf');
        ob_end_clean();

        // Send headers and raw data
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="KimFresh_Products.pdf"');
        header('Content-Length: ' . strlen($pdfData));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        
        echo $pdfData;
        exit;
    }
}
