<?php
// app/Models/Store.php — strict MVC Model
class Store extends Model
{
    public function get()
    {
        $row = $this->conn->query("SELECT * FROM store_settings WHERE id = 1");
        $row = $row ? $row->fetch_assoc() : null;
        if (!$row) {
            $this->conn->query("INSERT INTO store_settings (id, open_time, close_time, manual_override) VALUES (1, '08:00:00', '17:00:00', NULL)");
            $res = $this->conn->query("SELECT * FROM store_settings WHERE id = 1");
            $row = $res ? $res->fetch_assoc() : null;
        }
        if (is_array($row)) {
            $row['open_time']  = $row['open_time']  ?? '08:00:00';
            $row['close_time'] = $row['close_time'] ?? '17:00:00';
        }
        return $row;
    }

    public function setManualOverride($value)
    {
        $this->get();
        $stmt = $this->conn->prepare("UPDATE store_settings SET manual_override = ? WHERE id = 1");
        $stmt->bind_param("i", $value);
        $stmt->execute();
    }

    public function resetOverride()
    {
        $this->get();
        $this->conn->query("UPDATE store_settings SET manual_override = NULL WHERE id = 1");
    }
}
