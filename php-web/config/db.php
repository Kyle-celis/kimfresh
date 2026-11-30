<?php
// db.php
// Every entry point (public/index.php, public/api/*, app/Api/*) loads this file,
// so bootstrap here: it defines kimfresh_env()/kimfresh_env_bool() and the
// session/security helpers that core/Auth.php and core/ApiAuth.php rely on.
require_once __DIR__ . '/bootstrap.php';

date_default_timezone_set('Asia/Manila');

// Credentials come from the git-ignored .env file (DB_* keys). The fallbacks
// keep a stock XAMPP install working without any .env at all.
$host = kimfresh_env('DB_HOST', 'localhost');
$dbname = kimfresh_env('DB_DATABASE', 'kimfresh');
$username = kimfresh_env('DB_USERNAME', 'root');
$password = kimfresh_env('DB_PASSWORD', '');

// Fail fast if MySQL is dead — 3s timeout instead of OS TCP timeout (~120s)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli();
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
    $conn->real_connect($host, $username, $password, $dbname);
} catch (mysqli_sql_exception $e) {
    error_log('[KimFresh] DB connect failed: ' . $e->getMessage());
    http_response_code(503);
    die("Database unavailable. Is MySQL running in XAMPP?");
}
$conn->set_charset('utf8mb4');

// Most orders one automatically dispatched trip may carry. Solo-only drivers
// always get a single order; drivers open to groups can take a multi-stop trip.
const AUTO_TRIP_MAX_ORDERS = 3;

// --- ROUND ROBIN AUTO ASSIGN (transactional) ---
// Preference-aware: when the chosen driver is open to groups ('both') the trip
// absorbs up to AUTO_TRIP_MAX_ORDERS of $waiting_order_ids; a 'solo' driver only
// ever gets $order_id. Returns how many orders landed on the trip, or false.
function autoAssignDriver($conn, $order_id, array $waiting_order_ids = []) {
    // Already has a delivery? bail.
    $chk = $conn->prepare("SELECT delivery_id FROM delivery WHERE order_id = ?");
    $chk->bind_param("i", $order_id);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) return false;

    // Last assigned driver (round-robin cursor)
    $last_id = 0;
    $last_res = $conn->query("SELECT driver_id FROM delivery ORDER BY delivery_id DESC LIMIT 1");
    if ($last_res && $last_res->num_rows > 0) {
        $last_id = (int)$last_res->fetch_assoc()['driver_id'];
    }

    // Available drivers only (preference decides how big their trip can be)
    $available = $conn->query("
        SELECT driver_id, order_preference FROM driver
        WHERE status = 'available' AND account_status = 'approved'
        ORDER BY driver_id ASC
    ");
    if ($available->num_rows === 0) return false;

    $chosen = null;
    while ($row = $available->fetch_assoc()) {
        if ((int)$row['driver_id'] > $last_id) { $chosen = $row; break; }
    }
    if (!$chosen) {
        $available->data_seek(0);
        $chosen = $available->fetch_assoc();
    }
    if (!$chosen) return false;

    $driver_id = (int)$chosen['driver_id'];

    // Only group-open drivers pick up extra stops on the same trip.
    $trip = [$order_id];
    if (($chosen['order_preference'] ?? 'both') === 'both') {
        foreach ($waiting_order_ids as $extra_id) {
            if (count($trip) >= AUTO_TRIP_MAX_ORDERS) break;
            $extra_id = (int)$extra_id;
            if ($extra_id > 0 && !in_array($extra_id, $trip, true)) $trip[] = $extra_id;
        }
    }

    $conn->begin_transaction();
    try {
        $check  = $conn->prepare("SELECT delivery_id FROM delivery WHERE order_id = ?");
        $insert = $conn->prepare("INSERT INTO delivery (order_id, driver_id, delivery_status) VALUES (?, ?, 'assigned')");
        $assigned = 0;

        foreach ($trip as $trip_order_id) {
            $check->bind_param('i', $trip_order_id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) continue; // already taken
            $insert->bind_param('ii', $trip_order_id, $driver_id);
            $insert->execute();
            $assigned++;
        }

        if ($assigned === 0) {
            $conn->rollback();
            return false;
        }

        // The driver stays 'assigned' until they accept the order in their app;
        // only accepting moves them to 'on_delivery'.
        $stmt = $conn->prepare("UPDATE driver SET status = 'assigned' WHERE driver_id = ? AND status = 'available'");
        $stmt->bind_param("i", $driver_id);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) throw new Exception("Driver state changed mid-assign.");

        $conn->commit();
        return $assigned;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("autoAssignDriver failed: " . $e->getMessage());
        return false;
    }
}

// --- MANUAL ASSIGN (transactional + validated) ---
function manualAssignDriver($conn, $order_id, $driver_id) {
    // Order already assigned?
    $chk = $conn->prepare("SELECT delivery_id FROM delivery WHERE order_id = ?");
    $chk->bind_param("i", $order_id);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) return false;

    // Driver must be approved and either free, waiting to accept, or already
    // driving, so an admin can add a stop to a trip before or during the run.
    $chk = $conn->prepare("SELECT status, account_status, order_preference FROM driver WHERE driver_id = ?");
    $chk->bind_param("i", $driver_id);
    $chk->execute();
    $drv = $chk->get_result()->fetch_assoc();
    if (!$drv || $drv['account_status'] !== 'approved'
        || !in_array($drv['status'], ['available', 'assigned', 'on_delivery'], true)) {
        return false;
    }

    // Solo-only drivers are never hand-assigned; dispatch feeds them one at a time.
    if (($drv['order_preference'] ?? 'both') === 'solo') return false;

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO delivery (order_id, driver_id, delivery_status) VALUES (?, ?, 'assigned')");
        $stmt->bind_param("ii", $order_id, $driver_id);
        $stmt->execute();

        // A free driver waits for their accept; one already driving keeps going.
        $stmt = $conn->prepare("UPDATE driver SET status = 'assigned' WHERE driver_id = ? AND status = 'available'");
        $stmt->bind_param("i", $driver_id);
        $stmt->execute();

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("manualAssignDriver failed: " . $e->getMessage());
        return false;
    }
}

// --- GROUPED MANUAL ASSIGN (one trip, several orders, transactional) ---
// Orders that already have a delivery are skipped; returns how many were
// actually added to the trip (0 = nothing assigned).
function manualAssignDriverGroup($conn, array $order_ids, $driver_id) {
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));
    $driver_id = (int)$driver_id;
    if (empty($order_ids) || $driver_id <= 0) return 0;

    // Driver must be approved and not offline/hidden before anything is written.
    // 'assigned' is allowed: the trip is not accepted yet, so more stops can be
    // added; 'on_delivery' adds stops to a run already in progress.
    $chk = $conn->prepare("SELECT status, account_status, order_preference FROM driver WHERE driver_id = ?");
    $chk->bind_param('i', $driver_id);
    $chk->execute();
    $drv = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$drv || $drv['account_status'] !== 'approved'
        || !in_array($drv['status'], ['available', 'assigned', 'on_delivery'], true)) {
        return 0;
    }

    // Solo-only drivers are never hand-assigned, solo or grouped; dispatch feeds
    // them one order at a time.
    if (($drv['order_preference'] ?? 'both') === 'solo') {
        return 0;
    }

    $conn->begin_transaction();
    try {
        // Server-side trip cap: count what this driver already carries.
        $cnt = $conn->prepare("SELECT COUNT(*) AS c FROM delivery
                              WHERE driver_id = ? AND delivery_status IN ('assigned','picked_up','in_transit')");
        $cnt->bind_param('i', $driver_id);
        $cnt->execute();
        $onTrip = (int)($cnt->get_result()->fetch_assoc()['c'] ?? 0);

        $chkOrder = $conn->prepare("SELECT d.delivery_id, o.order_status
                                   FROM `order` o LEFT JOIN delivery d ON d.order_id = o.order_id
                                   WHERE o.order_id = ?");
        $insert   = $conn->prepare("INSERT INTO delivery (order_id, driver_id, delivery_status) VALUES (?, ?, 'assigned')");
        $assigned = 0;

        foreach ($order_ids as $order_id) {
            if ($onTrip + $assigned >= AUTO_TRIP_MAX_ORDERS) break;

            $chkOrder->bind_param('i', $order_id);
            $chkOrder->execute();
            $row = $chkOrder->get_result()->fetch_assoc();
            if (!$row) continue;
            if ($row['delivery_id'] !== null) continue;               // already taken
            if (($row['order_status'] ?? '') !== 'approved') continue; // not dispatchable

            $insert->bind_param('ii', $order_id, $driver_id);
            $insert->execute();
            $assigned++;
        }

        if ($assigned === 0) {
            $conn->rollback();
            return 0;
        }

        // Extra stops on a live trip leave the driver 'on_delivery'; a free
        // driver waits in 'assigned' until they accept in the app.
        $upd = $conn->prepare("UPDATE driver SET status = 'assigned' WHERE driver_id = ? AND status = 'available'");
        $upd->bind_param('i', $driver_id);
        $upd->execute();

        $conn->commit();
        return $assigned;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("manualAssignDriverGroup failed: " . $e->getMessage());
        return 0;
    }
}

// --- SWEEP: assign every approved order with no delivery ---
function assignWaitingOrders($conn) {
    // Re-query each round: one trip can consume several waiting orders.
    for ($guard = 0; $guard < 100; $guard++) {
        $waiting = $conn->query("
            SELECT o.order_id FROM `order` o
            LEFT JOIN delivery d ON o.order_id = d.order_id
            WHERE o.order_status = 'approved' AND d.delivery_id IS NULL
            ORDER BY o.order_date ASC
        ");
        $ids = [];
        while ($row = $waiting->fetch_assoc()) $ids[] = (int)$row['order_id'];
        if (empty($ids)) return;

        if (autoAssignDriver($conn, $ids[0], array_slice($ids, 1)) === false) return;
    }
}