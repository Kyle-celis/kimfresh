<?php
// app/Controllers/DriverController.php
class DriverController extends Controller
{
    public function index()
    {
        $this->requireAuth();

        // --- Row actions: assign an order to a driver / toggle a driver's status ---
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['assign_order'])) {
                $driverId = (int)($_POST['driver_id'] ?? 0);
                $mode     = ($_POST['assign_mode'] ?? 'solo') === 'group' ? 'group' : 'solo';
                $orderIds = [];

                $primary = (int)($_POST['order_id'] ?? 0);
                if ($primary > 0) $orderIds[] = $primary;

                if ($mode === 'group' && !empty($_POST['group_order_ids']) && is_array($_POST['group_order_ids'])) {
                    foreach ($_POST['group_order_ids'] as $gid) {
                        $gid = (int)$gid;
                        if ($gid > 0 && !in_array($gid, $orderIds, true)) $orderIds[] = $gid;
                    }
                }

                $assigned = ($driverId > 0 && !empty($orderIds))
                    ? manualAssignDriverGroup($this->conn, $orderIds, $driverId)
                    : 0;

                if ($assigned > 0) {
                    $msg = $assigned === 1
                        ? 'Order #' . $orderIds[0] . ' assigned.'
                        : $assigned . ' orders grouped into one trip.';
                    $this->flash('success', $msg);
                } else {
                    // Tell the admin when solo enforcement is what blocked the trip.
                    $soloBlocked = false;
                    if ($driverId > 0 && count($orderIds) > 1) {
                        $pref = $this->conn->prepare("SELECT order_preference FROM driver WHERE driver_id = ?");
                        $pref->bind_param('i', $driverId);
                        $pref->execute();
                        $prefRow = $pref->get_result()->fetch_assoc();
                        $pref->close();
                        $soloBlocked = ($prefRow['order_preference'] ?? 'both') === 'solo';
                    }

                    $this->flash('error', $soloBlocked
                        ? 'This driver only accepts solo trips. Assign one order at a time, or ask them to set their preference to Group OK.'
                        : 'Could not assign that order - the driver is no longer available or the order was already taken.');
                }
                $this->redirect('/php-web/public/drivers');
            }

            if (isset($_POST['toggle_status'])) {
                $driverId  = (int)($_POST['driver_id'] ?? 0);
                $newStatus = (string)($_POST['new_status'] ?? '');

                if ($driverId > 0 && in_array($newStatus, ['hidden', 'offline'], true)) {
                    if ($newStatus === 'hidden') {
                        $chk = $this->conn->prepare("SELECT COUNT(*) AS c FROM delivery
                                                    WHERE driver_id = ?
                                                      AND delivery_status IN ('assigned', 'picked_up', 'in_transit')");
                        $chk->bind_param('i', $driverId);
                        $chk->execute();
                        $activeTrips = (int)$chk->get_result()->fetch_assoc()['c'];
                        $chk->close();

                        if ($activeTrips > 0) {
                            $this->flash('error', 'This driver is on an active delivery. Complete or reassign it before deactivating them.');
                            $this->redirect('/php-web/public/drivers');
                        }

                        $stmt = $this->conn->prepare("UPDATE driver SET status = 'hidden', account_status = 'hidden' WHERE driver_id = ?");
                    } else {
                        // Reactivated accounts come back offline; the driver goes online
                        // themselves from the mobile app before receiving orders.
                        $stmt = $this->conn->prepare("UPDATE driver SET status = 'offline', account_status = 'approved' WHERE driver_id = ?");
                    }

                    $stmt->bind_param('i', $driverId);
                    $stmt->execute();
                    $stmt->close();

                    $this->flash('success', $newStatus === 'hidden' ? 'Driver deactivated.' : 'Driver activated.');

                    // Land on the tab that actually lists the driver so the change is
                    // visible: deactivated drivers only appear under Inactive, and
                    // reactivated ones show under Offline until they go online.
                    $this->redirect($newStatus === 'hidden'
                        ? '/php-web/public/drivers?filter=inactive'
                        : '/php-web/public/drivers?filter=offline');
                }

                $this->redirect('/php-web/public/drivers');
            }
        }

        $filter = $_GET['filter'] ?? 'all';

        // Base query to get drivers
        $query = "SELECT d.*, 
                         (SELECT COUNT(*) FROM delivery 
                          WHERE driver_id = d.driver_id 
                          AND delivery_status IN ('assigned', 'picked_up', 'in_transit')) as active_orders,
                         (SELECT delivery_status FROM delivery 
                          WHERE driver_id = d.driver_id 
                          AND delivery_status IN ('assigned', 'picked_up', 'in_transit') 
                          ORDER BY delivery_id DESC LIMIT 1) as active_delivery_status
                  FROM driver d";

        // Apply filters
        $params = [];
        $types = "";
        if ($filter === 'available') {
            $query .= " WHERE d.status = 'available' AND d.account_status != 'hidden'";
        } elseif ($filter === 'offline') {
            $query .= " WHERE d.status = 'offline' AND d.account_status != 'hidden'";
        } elseif ($filter === 'inactive') {
            $query .= " WHERE d.account_status = 'hidden'";
        } elseif ($filter === 'assigned' || $filter === 'on_delivery') {
            $query .= " WHERE d.status IN ('assigned', 'on_delivery') AND d.account_status != 'hidden'";
        } else {
            $query .= " WHERE d.account_status != 'hidden'";
        }

        $query .= " ORDER BY d.name ASC";
        $drivers = $this->conn->query($query);

        // Fetch histories (unchanged)
        $histories = [];
        $histQuery = "SELECT d.driver_id, o.order_id, r.name as retailer_name, o.total_amount, o.order_status, d.delivery_status, d.delivery_date as assigned_at,
                             (SELECT SUM(oi.quantity) FROM order_item oi WHERE oi.order_id = o.order_id) AS total_items
                      FROM delivery d
                      JOIN `order` o ON d.order_id = o.order_id
                      JOIN retailer r ON o.retailer_id = r.retailer_id
                      WHERE d.delivery_status IN ('delivered', 'rejected')
                      ORDER BY d.delivery_id DESC";
        $histResult = $this->conn->query($histQuery);
        if ($histResult) {
            while ($row = $histResult->fetch_assoc()) {
                $histories[$row['driver_id']][] = $row;
            }
        }

        // Stats
        $total_drivers = (int)$this->conn->query("SELECT COUNT(*) as c FROM driver WHERE account_status != 'hidden'")->fetch_assoc()['c'];
        $available_drivers = (int)$this->conn->query("SELECT COUNT(*) as c FROM driver WHERE status = 'available' AND account_status != 'hidden'")->fetch_assoc()['c'];
        // Drivers still waiting to accept their order ride along with the
        // active trips on the On Delivery tab.
        $on_delivery = (int)$this->conn->query("SELECT COUNT(*) as c FROM driver WHERE status IN ('assigned', 'on_delivery') AND account_status != 'hidden'")->fetch_assoc()['c'];
        $offlineCount = (int)$this->conn->query("SELECT COUNT(*) as c FROM driver WHERE status = 'offline' AND account_status != 'hidden'")->fetch_assoc()['c'];
        $inactiveCount = (int)$this->conn->query("SELECT COUNT(*) as c FROM driver WHERE account_status = 'hidden'")->fetch_assoc()['c'];
        
        // Unassigned orders for the assign dialog, with the store location and
        // products needed to recommend other orders that fit the same trip.
        $unassigned = $this->conn->query("SELECT o.order_id, r.name as retailer_name,
                                                 COALESCE(r.store_name, r.name) as store_name,
                                                 r.address, r.lat, r.lng
                                          FROM `order` o 
                                          JOIN retailer r ON o.retailer_id = r.retailer_id 
                                          WHERE o.order_status = 'approved' 
                                          AND o.order_id NOT IN (SELECT order_id FROM delivery)
                                          ORDER BY o.order_id ASC");
        $unassignedOrders = $unassigned ? $unassigned->fetch_all(MYSQLI_ASSOC) : [];

        // Products per unassigned order (used by the group recommendation list).
        $orderItems = [];
        if (!empty($unassignedOrders)) {
            $idList = implode(',', array_map('intval', array_column($unassignedOrders, 'order_id')));
            $itemsRes = $this->conn->query("SELECT oi.order_id, p.name AS product_name
                                            FROM order_item oi
                                            LEFT JOIN product p ON p.product_id = oi.product_id
                                            WHERE oi.order_id IN ($idList)
                                            ORDER BY oi.order_item_id ASC");
            if ($itemsRes) {
                while ($it = $itemsRes->fetch_assoc()) {
                    $orderItems[(int)$it['order_id']][] = $it['product_name'] ?? 'Item';
                }
            }
        }

        // Auto-assign queue: mirrors the round-robin order used by
        // autoAssignDriver() — the next available approved driver after the
        // driver on the most recent delivery, wrapping back to the lowest ID.
        $lastAssignedId = 0;
        $lastRes = $this->conn->query("SELECT driver_id FROM delivery ORDER BY delivery_id DESC LIMIT 1");
        if ($lastRes && $lastRes->num_rows > 0) {
            $lastAssignedId = (int)$lastRes->fetch_assoc()['driver_id'];
        }

        $autoAssignQueue = [];
        $queueRes = $this->conn->query("SELECT driver_id, name FROM driver
                                        WHERE status = 'available' AND account_status = 'approved'
                                        ORDER BY driver_id ASC");
        if ($queueRes) {
            $queueDrivers = $queueRes->fetch_all(MYSQLI_ASSOC);
            foreach ($queueDrivers as $qd) {
                if ((int)$qd['driver_id'] > $lastAssignedId) $autoAssignQueue[] = $qd;
            }
            foreach ($queueDrivers as $qd) {
                if ((int)$qd['driver_id'] <= $lastAssignedId) $autoAssignQueue[] = $qd;
            }
        }

        $assignQueue = []; // driver_id => 1-based position in the auto-assign queue
        foreach ($autoAssignQueue as $i => $qd) {
            $assignQueue[(int)$qd['driver_id']] = $i + 1;
        }

        // The whole line: assignable drivers first (the order the system tries),
        // then drivers already on a trip / on break — they wait at the back.
        $linePositions = [];
        $linePos = 1;
        foreach ($autoAssignQueue as $qd) {
            $linePositions[(int)$qd['driver_id']] = $linePos++;
        }
        $busyDrivers = [];
        $busyRes = $this->conn->query("SELECT d.driver_id, d.name, d.status
                                       FROM driver d
                                       WHERE d.account_status = 'approved'
                                         AND d.status IN ('assigned', 'on_delivery', 'offline')
                                       ORDER BY d.driver_id ASC");
        if ($busyRes) {
            while ($bd = $busyRes->fetch_assoc()) {
                $linePositions[(int)$bd['driver_id']] = $linePos++;
                $busyDrivers[] = $bd;
            }
        }

        // Display the table in line order so whoever is next sits at the top.
        $driverRows = $drivers->fetch_all(MYSQLI_ASSOC);
        usort($driverRows, function ($a, $b) use ($linePositions) {
            $pa = $linePositions[(int)$a['driver_id']] ?? PHP_INT_MAX;
            $pb = $linePositions[(int)$b['driver_id']] ?? PHP_INT_MAX;
            return $pa === $pb ? (int)$a['driver_id'] <=> (int)$b['driver_id'] : $pa <=> $pb;
        });

        // Active deliveries per driver, used to show grouped trips as one batch.
        $activeBatches = [];
        $batchRes = $this->conn->query("SELECT d.driver_id, d.delivery_id, d.order_id, d.delivery_status,
                                              COALESCE(r.store_name, r.name) AS store_name
                                       FROM delivery d
                                       JOIN `order` o ON o.order_id = d.order_id
                                       LEFT JOIN retailer r ON r.retailer_id = o.retailer_id
                                       WHERE d.delivery_status IN ('assigned', 'picked_up', 'in_transit')
                                       ORDER BY d.driver_id ASC, d.delivery_id ASC");
        if ($batchRes) {
            while ($b = $batchRes->fetch_assoc()) {
                $activeBatches[(int)$b['driver_id']][] = $b;
            }
        }

        // Enriched payload for anchors that already live on a driver's trip (in
        // delivery) so the recommend step can still use them as a base even though
        // they are absent from ASSIGN_ORDERS (which is built only from unassigned
        // orders).
        $assignExisting = [];
        if (!empty($activeBatches)) {
            $anchorIds = [];
            foreach ($activeBatches as $brows) {
                foreach ($brows as $b) {
                    $anchorIds[] = (int)$b['order_id'];
                }
            }
            $anchorIds = array_values(array_unique($anchorIds));
            if ($anchorIds) {
                $idIn = implode(',', $anchorIds);
                $aqSql = "SELECT o.order_id,
                                              COALESCE(r.store_name, r.name) AS store,
                                              r.lat, r.lng,
                                              p.name AS product_name
                                       FROM `order` o
                                       JOIN retailer r ON r.retailer_id = o.retailer_id
                                       LEFT JOIN order_item oi ON oi.order_id = o.order_id
                                       LEFT JOIN product p ON p.product_id = oi.product_id
                                       WHERE o.order_id IN ($idIn)
                                       ORDER BY o.order_id ASC, oi.order_item_id ASC";
                $aq = false;
                try {
                    $aq = $this->conn->query($aqSql);
                } catch (Throwable $e) {
                    // Keep the page rendering; $assignExisting just will not include
                    // these already-assigned orders as recommendation anchors.
                    error_log('Driver anchor order lookup failed: ' . $e->getMessage());
                }
                if ($aq) {
                    while ($a = $aq->fetch_assoc()) {
                        $oid = (int)$a['order_id'];
                        if (!isset($assignExisting[$oid])) {
                            $assignExisting[$oid] = [
                                'store'    => $a['store'] ?? '',
                                'lat'      => isset($a['lat']) && $a['lat'] !== null ? (float)$a['lat'] : null,
                                'lng'      => isset($a['lng']) && $a['lng'] !== null ? (float)$a['lng'] : null,
                                'products' => [],
                            ];
                        }
                        if (!empty($a['product_name'])) {
                            $assignExisting[$oid]['products'][] = $a['product_name'];
                        }
                    }
                }
            }
        }

        $this->view('drivers/index', [
            'drivers' => $drivers,
            'histories' => $histories,
            'unassignedOrders' => $unassignedOrders,
            'orderItems' => $orderItems,
            'filter' => $filter,
            'total_drivers' => $total_drivers,
            'available_drivers' => $available_drivers,
            'on_delivery' => $on_delivery,
            'offline_count' => $offlineCount,
            'inactive_count' => $inactiveCount,
            'autoAssignQueue' => $autoAssignQueue,
            'assignQueue' => $assignQueue,
            'linePositions' => $linePositions,
            'busyDrivers' => $busyDrivers,
            'lastAssignedId' => $lastAssignedId,
            'activeBatches' => $activeBatches,
            'driverRows' => $driverRows,
            'assignExisting' => $assignExisting,
        ]);
    }

    // One driver's active trip (grouped orders) with map + order breakdown.
    public function batch()
    {
        $this->requireAuth();

        $driverId = (int)($_GET['driver_id'] ?? 0);
        if ($driverId <= 0) {
            $this->redirect('/php-web/public/drivers');
        }

        $stmt = $this->conn->prepare("SELECT driver_id, name, email, phone, status, account_status,
                                             license_number, online_since, last_lat, last_lng, last_seen_at
                                      FROM driver WHERE driver_id = ? LIMIT 1");
        $stmt->bind_param('i', $driverId);
        $stmt->execute();
        $driver = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$driver || ($driver['account_status'] ?? '') === 'hidden') {
            http_response_code(404);
            die('Driver not found.');
        }

        // --- Batch actions (complete or reassign the whole trip) ---
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = (string)($_POST['batch_action'] ?? '');

            if ($action === 'complete') {
                $ok = $this->completeBatch($driverId);
                $this->flash($ok ? 'success' : 'error', $ok
                    ? 'All orders in this trip were marked delivered.'
                    : 'Could not complete this trip — it has no active orders.');
                $this->redirect('/php-web/public/drivers/batch?driver_id=' . $driverId);
            }

            if ($action === 'reassign') {
                $newDriverId = (int)($_POST['new_driver_id'] ?? 0);
                $result = $this->reassignBatch($driverId, $newDriverId);
                if ($result['ok']) {
                    $this->flash('success', 'Trip reassigned to ' . $result['name'] . '.');
                    $this->redirect('/php-web/public/drivers/batch?driver_id=' . $newDriverId);
                }
                $this->flash('error', $result['message']);
                $this->redirect('/php-web/public/drivers/batch?driver_id=' . $driverId);
            }
        }

        $stmt = $this->conn->prepare("
            SELECT d.delivery_id, d.order_id, d.delivery_status, d.delivery_date,
                   d.picked_up_at, d.delivered_at,
                   o.order_status, o.total_amount, o.order_date, o.retailer_lat, o.retailer_lng,
                   COALESCE(r.store_name, r.name) AS store_name, r.address AS store_address,
                   r.phone AS store_phone, r.lat AS store_lat, r.lng AS store_lng
            FROM delivery d
            JOIN `order` o ON o.order_id = d.order_id
            LEFT JOIN retailer r ON r.retailer_id = o.retailer_id
            WHERE d.driver_id = ?
              AND d.delivery_status IN ('assigned', 'picked_up', 'in_transit')
            ORDER BY d.delivery_id ASC
        ");
        $stmt->bind_param('i', $driverId);
        $stmt->execute();
        $res = $stmt->get_result();
        $deliveries = [];
        while ($row = $res->fetch_assoc()) {
            $deliveries[] = $row;
        }
        $stmt->close();

        $itemStmt = $this->conn->prepare("
            SELECT p.name AS product_name, oi.quantity, oi.unit_price,
                   COALESCE(oi.subtotal, oi.unit_price * oi.quantity) AS subtotal
            FROM order_item oi
            LEFT JOIN product p ON p.product_id = oi.product_id
            WHERE oi.order_id = ?
            ORDER BY oi.order_item_id ASC
        ");
        $tripTotal = 0.0;
        foreach ($deliveries as &$d) {
            $orderId = (int)$d['order_id'];
            $itemStmt->bind_param('i', $orderId);
            $itemStmt->execute();
            $itemsRes = $itemStmt->get_result();
            $d['items'] = [];
            while ($it = $itemsRes->fetch_assoc()) {
                $d['items'][] = $it;
            }
            $tripTotal += (float)$d['total_amount'];
        }
        unset($d);
        $itemStmt->close();

        // Latest known driver position: GPS trail first, then heartbeat.
        $driverLoc = null;
        $locStmt = $this->conn->prepare("SELECT lat, lng, created_at FROM driver_locations
                                         WHERE driver_id = ? ORDER BY id DESC LIMIT 1");
        $locStmt->bind_param('i', $driverId);
        $locStmt->execute();
        $loc = $locStmt->get_result()->fetch_assoc();
        $locStmt->close();
        if ($loc) {
            $driverLoc = ['lat' => (float)$loc['lat'], 'lng' => (float)$loc['lng'], 'at' => $loc['created_at']];
        } elseif ($driver['last_lat'] !== null && $driver['last_lng'] !== null) {
            $driverLoc = ['lat' => (float)$driver['last_lat'], 'lng' => (float)$driver['last_lng'], 'at' => $driver['last_seen_at']];
        }

        // --- CSV manifest export ---
        if (($_GET['export'] ?? '') === 'csv') {
            $filename = 'kimfresh-trip-driver-' . $driverId . '-' . date('Ymd-His') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Order ID', 'Store', 'Address', 'Items', 'Total', 'Order Status', 'Delivery Status', 'Assigned At']);
            foreach ($deliveries as $d) {
                $items = [];
                foreach ($d['items'] as $it) {
                    $items[] = (int)$it['quantity'] . 'x ' . (string)($it['product_name'] ?? 'Item');
                }
                fputcsv($out, [
                    (int)$d['order_id'],
                    $d['store_name'] ?? '',
                    $d['store_address'] ?? '',
                    implode('; ', $items),
                    number_format((float)$d['total_amount'], 2, '.', ''),
                    $d['order_status'],
                    $d['delivery_status'],
                    $d['delivery_date'],
                ]);
            }
            fclose($out);
            exit();
        }

        // Available drivers for the reassign picker.
        $availableDrivers = [];
        $pickRes = $this->conn->query("SELECT driver_id, name FROM driver
                                       WHERE status = 'available' AND account_status = 'approved'
                                         AND driver_id <> " . (int)$driverId . "
                                       ORDER BY name ASC");
        if ($pickRes) {
            while ($p = $pickRes->fetch_assoc()) {
                $availableDrivers[] = $p;
            }
        }

        $this->view('drivers/batch', [
            'driver'           => $driver,
            'deliveries'       => $deliveries,
            'tripTotal'        => $tripTotal,
            'driverLoc'        => $driverLoc,
            'availableDrivers' => $availableDrivers,
        ]);
    }

    // Mark every active delivery in a trip delivered and free the driver.
    private function completeBatch($driverId): bool
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM delivery
                                      WHERE driver_id = ?
                                        AND delivery_status IN ('assigned', 'picked_up', 'in_transit')");
        $stmt->bind_param('i', $driverId);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
        $stmt->close();
        if ($count === 0) return false;

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE delivery SET delivery_status = 'delivered', delivered_at = NOW()
                                          WHERE driver_id = ?
                                            AND delivery_status IN ('assigned', 'picked_up', 'in_transit')");
            $stmt->bind_param('i', $driverId);
            $stmt->execute();
            $stmt->close();

            $stmt = $this->conn->prepare("UPDATE `order` SET order_status = 'delivered'
                                          WHERE order_id IN (SELECT order_id FROM delivery WHERE driver_id = ?)
                                            AND order_status IN ('approved', 'waiting_for_pickup', 'in_transit')");
            $stmt->bind_param('i', $driverId);
            $stmt->execute();
            $stmt->close();

            $stmt = $this->conn->prepare("UPDATE driver SET status = 'available', online_since = NOW() WHERE driver_id = ?");
            $stmt->bind_param('i', $driverId);
            $stmt->execute();
            $stmt->close();

            $this->conn->commit();
            logActivity($this->conn, (int)$_SESSION['admin_id'], "Completed grouped trip for driver #$driverId ($count orders)");
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('completeBatch failed: ' . $e->getMessage());
            return false;
        }
    }

    // Move every active delivery in a trip to another available driver.
    private function reassignBatch($driverId, $newDriverId): array
    {
        if ($newDriverId <= 0) {
            return ['ok' => false, 'message' => 'Choose a driver to reassign this trip to.'];
        }
        if ($newDriverId === $driverId) {
            return ['ok' => false, 'message' => 'That driver already owns this trip.'];
        }

        $stmt = $this->conn->prepare("SELECT name, status, account_status FROM driver WHERE driver_id = ? LIMIT 1");
        $stmt->bind_param('i', $newDriverId);
        $stmt->execute();
        $target = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$target || ($target['account_status'] ?? '') !== 'approved' || ($target['status'] ?? '') !== 'available') {
            return ['ok' => false, 'message' => 'The selected driver is not available.'];
        }

        $stmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM delivery
                                      WHERE driver_id = ?
                                        AND delivery_status IN ('assigned', 'picked_up', 'in_transit')");
        $stmt->bind_param('i', $driverId);
        $stmt->execute();
        $active = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
        $stmt->close();
        if ($active === 0) {
            return ['ok' => false, 'message' => 'This driver has no active orders to reassign.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE delivery SET driver_id = ?
                                          WHERE driver_id = ?
                                            AND delivery_status IN ('assigned', 'picked_up', 'in_transit')");
            $stmt->bind_param('ii', $newDriverId, $driverId);
            $stmt->execute();
            $stmt->close();

            $stmt = $this->conn->prepare("UPDATE driver SET status = 'assigned' WHERE driver_id = ? AND status = 'available'");
            $stmt->bind_param('i', $newDriverId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                throw new Exception('Driver state changed mid-reassign.');
            }
            $stmt->close();

            $stmt = $this->conn->prepare("SELECT COUNT(*) AS c FROM delivery
                                          WHERE driver_id = ?
                                            AND delivery_status IN ('assigned', 'picked_up', 'in_transit')");
            $stmt->bind_param('i', $driverId);
            $stmt->execute();
            $remaining = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
            $stmt->close();
            if ($remaining === 0) {
                $stmt = $this->conn->prepare("UPDATE driver SET status = 'available', online_since = NOW() WHERE driver_id = ?");
                $stmt->bind_param('i', $driverId);
                $stmt->execute();
                $stmt->close();
            }

            $this->conn->commit();
            logActivity($this->conn, (int)$_SESSION['admin_id'], "Reassigned grouped trip ($active orders) from driver #$driverId to #$newDriverId");
            return ['ok' => true, 'name' => (string)$target['name']];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('reassignBatch failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Could not reassign this trip. Please try again.'];
        }
    }

    // Roster rows shared by the PDF and CSV exports so both always agree.
    private function exportRows(): array
    {
        $sql = "SELECT d.name, d.email, d.phone, d.license_number, d.status,
                       COALESCE(d.order_preference, 'both') AS order_preference,
                       (SELECT COUNT(*) FROM delivery dd
                         WHERE dd.driver_id = d.driver_id
                           AND dd.delivery_status IN ('assigned', 'picked_up', 'in_transit')) AS active_orders,
                       (SELECT GROUP_CONCAT(CONCAT('#', dd.order_id) ORDER BY dd.delivery_id ASC SEPARATOR ' ')
                          FROM delivery dd
                         WHERE dd.driver_id = d.driver_id
                           AND dd.delivery_status IN ('assigned', 'picked_up', 'in_transit')) AS trip
                FROM driver d
                WHERE d.account_status != 'hidden'
                ORDER BY d.name ASC";
        $rows = [];
        $res = $this->conn->query($sql);
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
        }
        return $rows;
    }

    private function exportStatusLabel(array $row): string
    {
        $status = (string)($row['status'] ?? '');
        if ($status === 'offline') return 'Offline';
        if ($status === 'assigned') return 'Awaiting accept';
        if ($status === 'on_delivery') return 'On delivery';
        if ($status === 'available') return 'Available';
        return ucfirst($status !== '' ? $status : 'unknown');
    }

    // The Export PDF / Export CSV links in the drivers page header.
    public function exportPdf()
    {
        $this->requireAuth();

        if (ob_get_length()) ob_end_clean();
        ob_start();
        require_once __DIR__ . '/../../lib/fpdf/fpdf.php';
        require_once __DIR__ . '/../helpers/KimFreshPdf.php';

        $pdf = new KimFreshPdf();
        $pdf->title = 'KimFresh Drivers Report';
        $pdf->subtitle = 'Drivers Export';
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 18);

        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(195, 66, 0);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetDrawColor(195, 66, 0);
        $pdf->Cell(50, 8, 'Driver', 1, 0, 'C', true);
        $pdf->Cell(45, 8, 'Contact', 1, 0, 'C', true);
        $pdf->Cell(30, 8, 'Licence', 1, 0, 'C', true);
        $pdf->Cell(30, 8, 'Status', 1, 0, 'C', true);
        $pdf->Cell(35, 8, 'Trip', 1, 1, 'C', true);

        $pdf->SetFont('Arial', '', 8);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(200, 200, 200);

        $rows = $this->exportRows();
        $fill = false;
        foreach ($rows as $row) {
            $pdf->SetFillColor($fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255);
            $fill = !$fill;
            $contact = trim((string)($row['phone'] ?? ''));
            if ($contact === '') $contact = (string)($row['email'] ?? '');
            $trip = trim((string)($row['trip'] ?? ''));
            $pdf->Cell(50, 8, substr((string)$row['name'], 0, 28), 1, 0, 'L', true);
            $pdf->Cell(45, 8, substr($contact, 0, 26), 1, 0, 'L', true);
            $pdf->Cell(30, 8, substr((string)($row['license_number'] ?? '-'), 0, 18), 1, 0, 'L', true);
            $pdf->Cell(30, 8, $this->exportStatusLabel($row), 1, 0, 'L', true);
            $pdf->Cell(35, 8, $trip !== '' ? $trip : 'none', 1, 1, 'L', true);
        }

        $pdf->Ln(3);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(0, 7, 'Total drivers: ' . count($rows), 0, 1, 'L');

        $pdfData = $pdf->Output('S', 'KimFresh_Drivers.pdf');
        ob_end_clean();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="KimFresh_Drivers.pdf"');
        header('Content-Length: ' . strlen($pdfData));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $pdfData;
        exit;
    }

    public function exportCsv()
    {
        $this->requireAuth();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="KimFresh_Drivers.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Driver', 'Contact', 'Licence', 'Status', 'Preference', 'Active orders', 'Trip']);
        foreach ($this->exportRows() as $row) {
            $contact = trim((string)($row['phone'] ?? ''));
            if ($contact === '') $contact = (string)($row['email'] ?? '');
            fputcsv($out, [
                $row['name'],
                $contact,
                $row['license_number'] ?? '',
                $this->exportStatusLabel($row),
                ($row['order_preference'] ?? 'both') === 'solo' ? 'Solo only' : 'Group OK',
                (int)$row['active_orders'],
                $row['trip'] ?? '',
            ]);
        }
        fclose($out);
        exit;
    }
}