<?php
// app/Models/Product.php — strict MVC Model
class Product extends Model
{
    public function getAll($orderBy, $limit, $offset)
    {
        return $this->conn->query("SELECT * FROM product WHERE status <> 'deleted' ORDER BY $orderBy LIMIT $limit OFFSET $offset");
    }

    public function countAll()
    {
        return $this->conn->query("SELECT COUNT(*) AS c FROM product WHERE status <> 'deleted'")->fetch_assoc()['c'];
    }

    public function getStats()
    {
        return [
            'total'        => $this->conn->query("SELECT COUNT(*) AS c FROM product WHERE status <> 'deleted'")->fetch_assoc()['c'],
            'low_stock'    => $this->conn->query("SELECT COUNT(*) AS c FROM product WHERE status <> 'deleted' AND stock_quantity <= reorder_level AND stock_quantity > 0")->fetch_assoc()['c'],
            'available'    => $this->conn->query("SELECT COUNT(*) AS c FROM product WHERE status = 'available' AND stock_quantity > 0")->fetch_assoc()['c'],
            'out_of_stock' => $this->conn->query("SELECT COUNT(*) AS c FROM product WHERE status <> 'deleted' AND stock_quantity <= 0")->fetch_assoc()['c'],
        ];
    }

    public function getAllForPdf()
    {
        return $this->conn->query("SELECT product_id, name, sku, unit_price, stock_quantity, reorder_level, status FROM product WHERE status <> 'deleted' ORDER BY product_id ASC");
    }

    public function findById($id)
    {
        $stmt = $this->conn->prepare("SELECT * FROM product WHERE product_id = ? AND status <> 'deleted'");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    public function create($name, $description, $sku, $price, $stock, $reorder, $image = null)
    {
        $stmt = $this->conn->prepare("INSERT INTO product (name, description, image, sku, unit_price, stock_quantity, reorder_level, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'available')");

        $stmt->bind_param("sssssii", $name, $description, $image, $sku, $price, $stock, $reorder);

        $stmt->execute();
        return $this->conn->insert_id;
    }

    public function update($id, $name, $description, $sku, $price, $stock, $reorder, $image = null)
    {
        // Preserve the existing photo when no new file was uploaded.
        if ($image === null) {
            $existing = $this->findById($id);
            $image = $existing['image'] ?? null;
        }

        $stmt = $this->conn->prepare("UPDATE product SET name=?, description=?, image=?, sku=?, unit_price=?, stock_quantity=?, reorder_level=? WHERE product_id=? AND status <> 'deleted'");

        $stmt->bind_param("sssssiii", $name, $description, $image, $sku, $price, $stock, $reorder, $id);

        $stmt->execute();
        return $stmt->affected_rows;
    }

    /**
     * Soft delete: keep the row so order history and the SKU stay intact.
     * Deleted products are hidden from the catalogue and all admin counts.
     */
    public function delete($id)
    {
        $stmt = $this->conn->prepare("UPDATE product SET status = 'deleted' WHERE product_id = ? AND status <> 'deleted'");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return $stmt->affected_rows;
    }

    /** Find the most recently deleted product with the same name, for re-add restore. */
    public function findDeletedByName($name)
    {
        $stmt = $this->conn->prepare("SELECT * FROM product WHERE status = 'deleted' AND LOWER(TRIM(name)) = LOWER(TRIM(?)) ORDER BY product_id DESC LIMIT 1");
        $stmt->bind_param("s", $name);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    /** Restore a soft-deleted row with the newly entered values and its original SKU. */
    public function restore($id, $name, $description, $sku, $price, $stock, $reorder, $image = null)
    {
        $stmt = $this->conn->prepare("UPDATE product SET name=?, description=?, image=?, sku=?, unit_price=?, stock_quantity=?, reorder_level=?, status='available' WHERE product_id=? AND status='deleted'");
        $stmt->bind_param("sssssiii", $name, $description, $image, $sku, $price, $stock, $reorder, $id);
        $stmt->execute();
        return $stmt->affected_rows;
    }

    public function nextSku()
    {
        $max = $this->conn->query("SELECT MAX(product_id) AS max_id FROM product")->fetch_assoc();
        $next = ($max['max_id'] ?? 0) + 1;
        return 'KKD-' . str_pad($next, 3, '0', STR_PAD_LEFT);
    }

    public function getAllForExport()
    {
        return $this->conn->query("SELECT product_id, name, description, sku, unit_price, stock_quantity, reorder_level, status FROM product WHERE status <> 'deleted' ORDER BY product_id ASC");
    }
}
