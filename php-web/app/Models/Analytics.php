<?php
// app/Models/Analytics.php — analytics calculations for the KimFresh dashboard.
//
// Everything here is derived from the live schema in database/kimfresh.sql.
// Rules that matter:
//   * Orders are counted from `order`, deliveries from `delivery`. They are
//     counted separately and never joined into one total.
//   * A delivery record does NOT mean the order was delivered. Completion is
//     read from order.order_status = 'delivered'.
//   * The temperature limit is the app's 10 °C warning limit. The ESP32 firmware also
//     raises its own alert at 10 °C; those hardware alerts are reported
//     separately (SUM(is_alert)) instead of being merged.
//   * Impossible sensor values (-40..60 °C, 0..100 %) are excluded from every
//     statistic and counted for transparency.
class Analytics extends Model
{
    public const TEMP_THRESHOLD    = 10.0;
    public const TEMP_VALID_MIN    = -40.0;
    public const TEMP_VALID_MAX    = 60.0;
    public const HUM_VALID_MIN     = 0.0;
    public const HUM_VALID_MAX     = 100.0;
    public const VIOLATION_GAP_MIN = 5;   // a >5 min gap starts a new violation event

    // ---------------------------------------------------------------
    // Date ranges
    // ---------------------------------------------------------------

    /**
     * Turn the filter query string into a concrete [start, end] window.
     * Returns start/end as 'Y-m-d H:i:s' strings, or null for "all time".
     */
    public static function resolveRange($filter, $from = '', $to = '')
    {
        $today = new DateTimeImmutable('today');
        $range = [
            'key'    => 'all',
            'label'  => 'All time',
            'start'  => null,
            'end'    => null,
            'notice' => null,
        ];

        $dayStart = fn(DateTimeImmutable $d) => $d->format('Y-m-d 00:00:00');
        $dayEnd   = fn(DateTimeImmutable $d) => $d->format('Y-m-d 23:59:59');

        switch ($filter) {
            case 'today':
                $range['key']   = 'today';
                $range['label'] = 'Today';
                $range['start'] = $dayStart($today);
                $range['end']   = $dayEnd($today);
                break;

            case 'week':
                $range['key']   = 'week';
                $range['label'] = 'This week';
                $range['start'] = $dayStart($today->modify('monday this week'));
                $range['end']   = $dayEnd($today);
                break;

            case '7d':
                $range['key']   = '7d';
                $range['label'] = 'Last 7 days';
                $range['start'] = $dayStart($today->modify('-6 days'));
                $range['end']   = $dayEnd($today);
                break;

            case '30d':
                $range['key']   = '30d';
                $range['label'] = 'Last 30 days';
                $range['start'] = $dayStart($today->modify('-29 days'));
                $range['end']   = $dayEnd($today);
                break;

            case 'month':
                $range['key']   = 'month';
                $range['label'] = 'This month';
                $range['start'] = $dayStart($today->modify('first day of this month'));
                $range['end']   = $dayEnd($today);
                break;

            case 'last_month':
                $lmEnd = $today->modify('first day of this month')->modify('-1 day');
                $range['key']   = 'last_month';
                $range['label'] = 'Last month';
                $range['start'] = $dayStart($lmEnd->modify('first day of this month'));
                $range['end']   = $dayEnd($lmEnd);
                break;

            case 'year':
                $range['key']   = 'year';
                $range['label'] = 'This year';
                $range['start'] = $dayStart($today->modify('first day of january'));
                $range['end']   = $dayEnd($today);
                break;

            case 'custom':
                $okFrom = self::parseDate($from);
                $okTo   = self::parseDate($to);
                if (!$okFrom || !$okTo) {
                    $range['notice'] = 'Custom range needs two valid dates. Showing all time instead.';
                    break;
                }
                if ($okFrom > $okTo) {
                    $range['notice'] = 'The start date is after the end date. Showing all time instead.';
                    break;
                }
                $range['key']   = 'custom';
                $range['label'] = $okFrom->format('M j, Y') . ' – ' . $okTo->format('M j, Y');
                $range['start'] = $dayStart($okFrom);
                $range['end']   = $dayEnd($okTo);
                break;

            default:
                $range['key']   = 'all';
                $range['label'] = 'All time';
        }

        $range['from'] = $range['start'] ? substr($range['start'], 0, 10) : '';
        $range['to']   = $range['end'] ? substr($range['end'], 0, 10) : '';
        $range['prev'] = self::previousRange($range);

        return $range;
    }

    private static function parseDate($value)
    {
        $value = trim((string)$value);
        if ($value === '') return null;
        $d = DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if (!$d) return null;
        // reject overflow like 2026-02-31
        if ($d->format('Y-m-d') !== $value) return null;
        return $d;
    }

    /** Same-length window immediately before the selected one. */
    private static function previousRange(array $range)
    {
        if (!$range['start'] || !$range['end']) return null;

        $startTs = strtotime($range['start']);
        $endTs   = strtotime($range['end']);
        $length  = $endTs - $startTs + 1;

        $prevEnd   = $startTs - 1;
        $prevStart = $prevEnd - $length + 1;

        return [
            'label' => date('M j', $prevStart) . ' – ' . date('M j, Y', $prevEnd),
            'start' => date('Y-m-d H:i:s', $prevStart),
            'end'   => date('Y-m-d H:i:s', $prevEnd),
        ];
    }

    // ---------------------------------------------------------------
    // Query helpers
    // ---------------------------------------------------------------

    /** " AND col BETWEEN ? AND ?" with the params appended. */
    private function rangeWhere($column, array $range, array &$params)
    {
        if (empty($range['start']) || empty($range['end'])) return '';
        $params[] = $range['start'];
        $params[] = $range['end'];
        return " AND $column BETWEEN ? AND ?";
    }

    private function rows($sql, array $params = [])
    {
        if (!$params) return $this->fetchAll($sql);
        return $this->fetchAll($sql, str_repeat('s', count($params)), $params);
    }

    private function row($sql, array $params = [])
    {
        $rows = $this->rows($sql, $params);
        return $rows[0] ?? null;
    }

    // ---------------------------------------------------------------
    // Orders
    // ---------------------------------------------------------------
    private function orderOutcomes(array $range)
    {
        $params = [];
        $where  = $this->rangeWhere('order_date', $range, $params);

        $rows = $this->rows(
            "SELECT order_status, COUNT(*) AS c, COALESCE(SUM(total_amount), 0) AS amount
             FROM `order` WHERE 1=1 $where GROUP BY order_status",
            $params
        );

        $byStatus = [
            'pending' => 0, 'approved' => 0, 'waiting_for_pickup' => 0,
            'in_transit' => 0, 'delivered' => 0, 'rejected' => 0, 'cancelled' => 0,
        ];
        $earnings = 0.0;
        $total    = 0;

        foreach ($rows as $r) {
            $status = $r['order_status'];
            $count  = (int)$r['c'];
            if (isset($byStatus[$status])) $byStatus[$status] = $count;
            $total += $count;
            if ($status === 'delivered') $earnings = (float)$r['amount'];
        }

        return [
            'by_status' => $byStatus,
            'total'     => $total,
            'earnings'  => $earnings,
        ];
    }

    /** Daily order outcomes (delivered vs rejected vs still open). */
    private function orderTrend(array $range)
    {
        $params = [];
        $where  = $this->rangeWhere('order_date', $range, $params);

        $rows = $this->rows(
            "SELECT DATE(order_date) AS d,
                    SUM(order_status = 'delivered') AS delivered,
                    SUM(order_status = 'rejected')  AS rejected,
                    COUNT(*) AS total
             FROM `order` WHERE 1=1 $where
             GROUP BY DATE(order_date) ORDER BY d ASC",
            $params
        );

        $out = ['labels' => [], 'delivered' => [], 'rejected' => [], 'total' => []];
        foreach ($rows as $r) {
            $out['labels'][]    = $r['d'];
            $out['delivered'][] = (int)$r['delivered'];
            $out['rejected'][]  = (int)$r['rejected'];
            $out['total'][]     = (int)$r['total'];
        }
        return $out;
    }

    // ---------------------------------------------------------------
    // Delivery duration (only where the timestamps allow it)
    // ---------------------------------------------------------------
    private function deliveryDuration(array $range)
    {
        $params = [];
        $where  = $this->rangeWhere('delivery_date', $range, $params);

        $r = $this->row(
            "SELECT COUNT(*) AS n,
                    AVG(TIMESTAMPDIFF(MINUTE, picked_up_at, delivered_at)) AS avg_min
             FROM delivery
             WHERE picked_up_at IS NOT NULL
               AND delivered_at IS NOT NULL
               AND delivered_at >= picked_up_at $where",
            $params
        );

        $n = (int)($r['n'] ?? 0);
        return [
            'records'     => $n,
            'avg_minutes' => $n > 0 ? round((float)$r['avg_min'], 1) : null,
        ];
    }

    // ---------------------------------------------------------------
    // Cold chain
    // ---------------------------------------------------------------
    private function coldChain(array $range)
    {
        $params = [];
        $where  = $this->rangeWhere('reading_timestamp', $range, $params);

        $tMin = self::TEMP_VALID_MIN;
        $tMax = self::TEMP_VALID_MAX;
        $hMin = self::HUM_VALID_MIN;
        $hMax = self::HUM_VALID_MAX;
        $thr = self::TEMP_THRESHOLD;

        $sum = $this->row(
            "SELECT
                COUNT(*) AS total_rows,
                SUM(CASE WHEN temperature BETWEEN $tMin AND $tMax THEN 1 ELSE 0 END) AS valid_rows,
                SUM(CASE WHEN temperature IS NULL OR temperature NOT BETWEEN $tMin AND $tMax THEN 1 ELSE 0 END) AS invalid_rows,
                AVG(CASE WHEN temperature BETWEEN $tMin AND $tMax THEN temperature END) AS avg_temp,
                MIN(CASE WHEN temperature BETWEEN $tMin AND $tMax THEN temperature END) AS min_temp,
                MAX(CASE WHEN temperature BETWEEN $tMin AND $tMax THEN temperature END) AS max_temp,
                SUM(CASE WHEN temperature BETWEEN $tMin AND $tMax AND temperature > $thr THEN 1 ELSE 0 END) AS above_threshold,
                SUM(is_alert = 1) AS device_alerts,
                AVG(CASE WHEN humidity BETWEEN $hMin AND $hMax THEN humidity END) AS avg_hum,
                MIN(CASE WHEN humidity BETWEEN $hMin AND $hMax THEN humidity END) AS min_hum,
                MAX(CASE WHEN humidity BETWEEN $hMin AND $hMax THEN humidity END) AS max_hum
             FROM sensor_data
             WHERE 1=1 $where",
            $params
        ) ?: [];

        $valid = (int)($sum['valid_rows'] ?? 0);
        $above = (int)($sum['above_threshold'] ?? 0);

        // Trend buckets: hourly for short windows, daily otherwise.
        $bucket = $this->trendBucket($range);
        $params = [];
        $where  = $this->rangeWhere('reading_timestamp', $range, $params);
        $fmt    = $bucket === 'hour' ? '%Y-%m-%d %H:00' : '%Y-%m-%d';

        $trendRows = $this->rows(
            "SELECT DATE_FORMAT(reading_timestamp, '$fmt') AS bucket,
                    AVG(CASE WHEN temperature BETWEEN $tMin AND $tMax THEN temperature END) AS avg_temp,
                    MAX(CASE WHEN temperature BETWEEN $tMin AND $tMax THEN temperature END) AS max_temp,
                    AVG(CASE WHEN humidity BETWEEN $hMin AND $hMax THEN humidity END) AS avg_hum,
                    COUNT(*) AS readings
             FROM sensor_data
             WHERE 1=1 $where
             GROUP BY bucket ORDER BY bucket ASC",
            $params
        );

        $trend = ['labels' => [], 'temps' => [], 'max' => [], 'humidity' => [], 'readings' => []];
        foreach ($trendRows as $r) {
            $trend['labels'][]   = $r['bucket'];
            $trend['temps'][]    = $r['avg_temp'] === null ? null : round((float)$r['avg_temp'], 2);
            $trend['max'][]      = $r['max_temp'] === null ? null : round((float)$r['max_temp'], 2);
            $trend['humidity'][] = $r['avg_hum'] === null ? null : round((float)$r['avg_hum'], 2);
            $trend['readings'][] = (int)$r['readings'];
        }

        $events = $this->violationEvents($range);

        return [
            'threshold'       => self::TEMP_THRESHOLD,
            'total_rows'      => (int)($sum['total_rows'] ?? 0),
            'valid'           => $valid,
            'invalid'         => (int)($sum['invalid_rows'] ?? 0),
            'avg'             => $sum['avg_temp'] === null ? null : round((float)$sum['avg_temp'], 2),
            'min'             => $sum['min_temp'] === null ? null : round((float)$sum['min_temp'], 2),
            'max'             => $sum['max_temp'] === null ? null : round((float)$sum['max_temp'], 2),
            'above_threshold' => $above,
            'device_alerts'   => (int)($sum['device_alerts'] ?? 0),
            'humidity'        => [
                'avg' => $sum['avg_hum'] === null ? null : round((float)$sum['avg_hum'], 2),
                'min' => $sum['min_hum'] === null ? null : round((float)$sum['min_hum'], 2),
                'max' => $sum['max_hum'] === null ? null : round((float)$sum['max_hum'], 2),
            ],
            'trend'           => $trend,
            'bucket'          => $bucket,
            'events'          => $events,
            'has_humidity_threshold' => false, // no humidity threshold exists in the schema
        ];
    }

    private function trendBucket(array $range)
    {
        if (empty($range['start']) || empty($range['end'])) return 'day';
        $spanDays = (strtotime($range['end']) - strtotime($range['start'])) / 86400;
        return $spanDays <= 2 ? 'hour' : 'day';
    }

    /**
     * Group consecutive above-threshold readings into violation events.
     * A new event starts when the gap to the previous reading exceeds
     * VIOLATION_GAP_MIN minutes, so one long warm period counts once.
     */
    private function violationEvents(array $range)
    {
        $params = [];
        $where  = $this->rangeWhere('reading_timestamp', $range, $params);
        $tMin   = self::TEMP_VALID_MIN;
        $tMax   = self::TEMP_VALID_MAX;
        $thr    = self::TEMP_THRESHOLD;

        $readings = $this->rows(
            "SELECT reading_timestamp
             FROM sensor_data
             WHERE temperature BETWEEN $tMin AND $tMax
               AND temperature > $thr $where
             ORDER BY reading_timestamp ASC",
            $params
        );

        $events      = 0;
        $prevTs      = null;
        $eventStart  = null;
        $longest     = 0;
        $accumulated = 0;

        foreach ($readings as $r) {
            $ts = strtotime($r['reading_timestamp']);
            if ($prevTs === null || ($ts - $prevTs) > self::VIOLATION_GAP_MIN * 60) {
                if ($eventStart !== null) $longest = max($longest, $accumulated);
                $events++;
                $eventStart  = $ts;
                $accumulated = 0;
            }
            $accumulated = $ts - $eventStart;
            $prevTs = $ts;
        }
        if ($eventStart !== null) $longest = max($longest, $accumulated);

        return [
            'count'           => $events,
            'longest_minutes' => $events ? (int)round($longest / 60) : 0,
            'readings'        => count($readings),
        ];
    }

    // ---------------------------------------------------------------
    // Drivers
    // ---------------------------------------------------------------
    private function driverPerformance(array $range)
    {
        $params = [];
        // The range lives in the JOIN so drivers without activity still appear.
        $joinRange = '';
        if (!empty($range['start']) && !empty($range['end'])) {
            $joinRange = ' AND d.delivery_date BETWEEN ? AND ?';
            $params[]  = $range['start'];
            $params[]  = $range['end'];
        }

        $rows = $this->rows(
            "SELECT dr.driver_id, dr.name, dr.phone, dr.status, dr.account_status,
                    COUNT(d.delivery_id) AS assigned,
                    COALESCE(SUM(o.order_status = 'delivered'), 0) AS completed,
                    COALESCE(SUM(o.order_status = 'rejected'), 0) AS rejected,
                    MAX(d.delivery_date) AS last_delivery
             FROM driver dr
             LEFT JOIN delivery d ON d.driver_id = dr.driver_id $joinRange
             LEFT JOIN `order` o ON o.order_id = d.order_id
             GROUP BY dr.driver_id, dr.name, dr.phone, dr.status, dr.account_status
             ORDER BY completed DESC, assigned DESC, dr.name ASC",
            $params
        );

        foreach ($rows as &$r) {
            $r['assigned']    = (int)$r['assigned'];
            $r['completed']   = (int)$r['completed'];
            $r['rejected']    = (int)$r['rejected'];
        }
        unset($r);

        $totals = $this->row(
            "SELECT COUNT(*) AS total,
                    SUM(account_status = 'approved') AS approved,
                    SUM(status IN ('available','on_delivery')) AS active,
                    SUM(account_status = 'pending') AS pending
             FROM driver"
        ) ?: [];

        return [
            'rows'     => $rows,
            'total'    => (int)($totals['total'] ?? 0),
            'approved' => (int)($totals['approved'] ?? 0),
            'active'   => (int)($totals['active'] ?? 0),
            'pending'  => (int)($totals['pending'] ?? 0),
        ];
    }

    // ---------------------------------------------------------------
    // Products (current state — the schema has no stock history)
    // ---------------------------------------------------------------
    private function productSnapshot()
    {
        $totals = $this->row(
            "SELECT COUNT(*) AS total,
                    SUM(status = 'available') AS available,
                    SUM(stock_quantity <= 0) AS out_of_stock,
                    SUM(stock_quantity > 0 AND stock_quantity <= reorder_level) AS low_stock
             FROM product
             WHERE status <> 'deleted'"
        ) ?: [];

        $byStatus = $this->rows(
            "SELECT status, COUNT(*) AS c FROM product WHERE status <> 'deleted' GROUP BY status ORDER BY c DESC"
        );

        return [
            'total'             => (int)($totals['total'] ?? 0),
            'available'         => (int)($totals['available'] ?? 0),
            'out_of_stock'      => (int)($totals['out_of_stock'] ?? 0),
            'low_stock'         => (int)($totals['low_stock'] ?? 0),
            'by_status'         => $byStatus,
            'has_category'      => false, // product table has no category column
            'has_stock_history' => false,
        ];
    }

    // ---------------------------------------------------------------
    // Best-selling products (top of the Analytics page)
    // ---------------------------------------------------------------
    public function getTopProducts($limit = 5, $filter = 'all', $from = '', $to = '')
    {
        $range  = self::resolveRange($filter, $from, $to);
        $params = [];
        $where  = $this->rangeWhere('o.order_date', $range, $params);
        $limit  = (int)$limit;

        return $this->rows(
            "SELECT p.name, SUM(oi.quantity) AS total_sold,
                    SUM(oi.quantity * oi.unit_price) AS total_revenue
             FROM order_item oi
             JOIN product p ON oi.product_id = p.product_id
             JOIN `order` o ON oi.order_id = o.order_id
             WHERE o.order_status = 'delivered' $where
             GROUP BY p.product_id, p.name
             ORDER BY total_sold DESC
             LIMIT $limit",
            $params
        );
    }

    // ---------------------------------------------------------------
    // Driver leaderboard (rendered on the Drivers page)
    // ---------------------------------------------------------------
    public function getTopDrivers($limit = 5, $filter = 'all', $from = '', $to = '')
    {
        $range  = self::resolveRange($filter, $from, $to);
        $params = [];
        $where  = $this->rangeWhere('o.order_date', $range, $params);
        $limit  = (int)$limit;

        return $this->rows(
            "SELECT dr.driver_id, dr.name, COUNT(d.delivery_id) AS total_deliveries
             FROM delivery d
             JOIN driver dr ON d.driver_id = dr.driver_id
             JOIN `order` o ON d.order_id = o.order_id
             WHERE o.order_status = 'delivered' $where
             GROUP BY dr.driver_id, dr.name
             ORDER BY total_deliveries DESC, dr.name ASC
             LIMIT $limit",
            $params
        );
    }

    // ---------------------------------------------------------------
    // Public: full dashboard payload
    // ---------------------------------------------------------------
    public function getDashboard(array $range)
    {
        $orders   = $this->orderOutcomes($range);
        $cold     = $this->coldChain($range);
        $drivers  = $this->driverPerformance($range);
        $products = $this->productSnapshot();
        $duration = $this->deliveryDuration($range);
        $trend    = $this->orderTrend($range);

        $prevOrders = null;
        $prevCold   = null;
        if (!empty($range['prev'])) {
            $prevOrders = $this->orderOutcomes($range['prev']);
            $prevCold   = $this->coldChain($range['prev']);
        }

        $kpi = [
            'total_orders'   => $orders['total'],
            'delivered'      => $orders['by_status']['delivered'],
            'pending'        => $orders['by_status']['pending'],
            'in_transit'     => $orders['by_status']['in_transit'],
            'waiting_pickup' => $orders['by_status']['waiting_for_pickup'],
            'rejected'       => $orders['by_status']['rejected'],
            'cancelled'      => $orders['by_status']['cancelled'],
            'earnings'       => $orders['earnings'],
            'violations'     => $cold['above_threshold'],
            'avg_temp'       => $cold['avg'],
            'active_drivers' => $drivers['active'],
            'total_drivers'  => $drivers['total'],
            'readings'       => $cold['valid'],
        ];

        $prevKpi = $prevOrders === null ? null : [
            'total_orders' => $prevOrders['total'],
            'delivered'    => $prevOrders['by_status']['delivered'],
            'rejected'     => $prevOrders['by_status']['rejected'],
            'violations'   => $prevCold['above_threshold'],
            'earnings'     => $prevOrders['earnings'],
        ];

        $delivery = [
            'total'        => $orders['total'],
            'completed'    => $orders['by_status']['delivered'],
            'pending'      => $orders['by_status']['pending'],
            'approved'     => $orders['by_status']['approved'],
            'waiting'      => $orders['by_status']['waiting_for_pickup'],
            'in_transit'   => $orders['by_status']['in_transit'],
            'rejected'     => $orders['by_status']['rejected'],
            'cancelled'    => $orders['by_status']['cancelled'],
            'duration'     => $duration,
            'trend'        => $trend,
        ];

        return [
            'range'       => $range,
            'kpi'         => $kpi,
            'prev_kpi'    => $prevKpi,
            'deltas'      => $this->deltas($kpi, $prevKpi),
            'orders'      => $orders,
            'delivery'    => $delivery,
            'cold'        => $cold,
            'drivers'     => $drivers,
            'products'    => $products,
            'insights'    => $this->insights($kpi, $cold, $delivery, $drivers, $products),
            'limitations' => $this->limitations($cold, $delivery, $products),
        ];
    }

    private function deltas(array $kpi, ?array $prev)
    {
        if ($prev === null) return [];

        $out = [];
        foreach (['total_orders', 'delivered', 'rejected', 'violations', 'earnings'] as $key) {
            $cur = $kpi[$key] ?? null;
            $old = $prev[$key] ?? null;
            if ($cur === null || $old === null) {
                $out[$key] = ['current' => $cur, 'previous' => $old, 'diff' => null, 'pct' => null];
                continue;
            }
            $diff = $cur - $old;
            $out[$key] = [
                'current'  => $cur,
                'previous' => $old,
                'diff'     => $diff,
                'pct'      => $old != 0 ? ($diff / abs($old)) * 100 : null,
            ];
        }
        return $out;
    }

    // ---------------------------------------------------------------
    // Insights built strictly from the numbers above
    // ---------------------------------------------------------------
    private function insights(array $kpi, array $cold, array $delivery, array $drivers, array $products)
    {
        $out = [];
        $thr = $cold['threshold'];

        if ($cold['valid'] === 0) {
            $out[] = [
                'level'  => 'info',
                'title'  => 'No sensor readings in this period',
                'detail' => 'No valid sensor readings were recorded in the selected range, so nothing could be measured.',
            ];
        } else {
            if ($cold['above_threshold'] > 0) {
                $out[] = [
                    'level'  => ($cold['above_threshold'] > $cold['valid'] / 2) ? 'critical' : 'warning',
                    'title'  => $cold['above_threshold'] . ' reading(s) above ' . $thr . ' °C',
                    'detail' => $cold['above_threshold'] . ' of ' . $cold['valid'] . ' valid readings exceeded the ' . $thr
                              . ' °C limit, forming ' . $cold['events']['count'] . ' separate violation event(s)'
                              . ($cold['events']['longest_minutes'] > 0 ? ', the longest lasting about ' . $cold['events']['longest_minutes'] . ' minute(s)' : '')
                              . '. Highest valid reading: ' . ($cold['max'] !== null ? $cold['max'] . ' °C' : 'n/a') . '.',
                ];
            } else {
                $out[] = [
                    'level'  => 'ok',
                    'title'  => 'Cold chain within limit',
                    'detail' => 'All ' . $cold['valid'] . ' valid readings were at or below ' . $thr . ' °C.',
                ];
            }

            if ($cold['invalid'] > 0) {
                $out[] = [
                    'level'  => 'warning',
                    'title'  => $cold['invalid'] . ' sensor reading(s) rejected as invalid',
                    'detail' => 'Readings outside ' . self::TEMP_VALID_MIN . ' to ' . self::TEMP_VALID_MAX
                              . ' °C were excluded from the averages so they cannot distort the results. Check the probe or the stored payload.',
                ];
            }
        }

        if ($delivery['rejected'] > 0) {
            $out[] = [
                'level'  => 'warning',
                'title'  => $delivery['rejected'] . ' rejected order(s)',
                'detail' => $delivery['rejected'] . ' of ' . $delivery['total'] . ' orders in this period were rejected.',
            ];
        }

        if ($delivery['in_transit'] > 0 || $delivery['waiting'] > 0) {
            $out[] = [
                'level'  => 'info',
                'title'  => ($delivery['in_transit'] + $delivery['waiting']) . ' delivery/deliveries still in progress',
                'detail' => $delivery['in_transit'] . ' in transit and ' . $delivery['waiting'] . ' waiting for pickup in the selected period.',
            ];
        }

        if ($products['out_of_stock'] > 0) {
            $out[] = [
                'level'  => 'info',
                'title'  => $products['out_of_stock'] . ' product(s) out of stock',
                'detail' => $products['low_stock'] . ' more product(s) are at or below their low stock threshold.',
            ];
        }

        if (!$out) {
            $out[] = [
                'level'  => 'ok',
                'title'  => 'Nothing needs attention',
                'detail' => 'No violations, rejections, or stock issues were found for this period.',
            ];
        }

        return $out;
    }

    private function limitations(array $cold, array $delivery, array $products)
    {
        $out = [];

        if ($delivery['duration']['records'] === 0) {
            $out[] = 'Average delivery duration is unavailable: no delivery record has both picked_up_at and delivered_at, so elapsed time cannot be measured.';
        }
        if ($cold['valid'] === 0) {
            $out[] = 'Temperature and humidity statistics need at least one valid sensor reading in the selected period.';
        }
        if ($cold['invalid'] > 0) {
            $out[] = $cold['invalid'] . ' reading(s) outside ' . self::TEMP_VALID_MIN . '–' . self::TEMP_VALID_MAX . ' °C were excluded as invalid.';
        }
        if (!$cold['has_humidity_threshold']) {
            $out[] = 'Humidity is reported as raw averages; the database has no humidity threshold, so no humidity compliance is claimed.';
        }
        if (!$products['has_category']) {
            $out[] = 'Product distribution by category is not shown: the product table has no category column.';
        }
        if (!$products['has_stock_history']) {
            $out[] = 'Stock trends over time are not shown: only the current stock_quantity is stored, with no history.';
        }
        $out[] = 'Product totals describe current stock and are not limited by the date filter.';
        $out[] = 'GPS records from driver_locations are used only for the delivery map, never as proof that a delivery was completed.';

        return $out;
    }
}
