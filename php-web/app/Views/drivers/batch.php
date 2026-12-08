<?php
/* Grouped trip detail - one driver, all active orders, route map.
   Variables: $driver, $deliveries, $tripTotal, $driverLoc */
$tripTotal   = $tripTotal ?? 0.0;
$driverLoc   = $driverLoc ?? null;
$stopCount   = count($deliveries);

$stops = [];
foreach ($deliveries as $d) {
    $lat = $d['store_lat'] ?? $d['retailer_lat'];
    $lng = $d['store_lng'] ?? $d['retailer_lng'];
    if ($lat === null || $lng === null) continue;
    $stops[] = [
        'order_id' => (int)$d['order_id'],
        'store'    => (string)($d['store_name'] ?? ''),
        'address'  => (string)($d['store_address'] ?? ''),
        'status'   => (string)$d['delivery_status'],
        'lat'      => (float)$lat,
        'lng'      => (float)$lng,
    ];
}

$flash = function_exists('flash_get') ? flash_get() : null;
$driverStatus = $driver['status'] ?? 'unknown';
$statusColors = [
    'available'   => ['#dcfce7', '#15803d'],
    'on_delivery' => ['#ffedd5', '#c2410c'],
    'offline'     => ['#fee2e2', '#991b1b'],
];
[$statusBg, $statusFg] = $statusColors[$driverStatus] ?? ['#eee', '#555'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grouped trip - <?= htmlspecialchars($driver['name'] ?? 'Driver') ?></title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="/php-web/public/css/theme.css">
    <link rel="stylesheet" href="/php-web/public/css/dashboard.css">
    <style>
        body { background: #f4f6fa; padding: 40px; font-family: "Nunito Sans", system-ui, sans-serif; }
        .wrap { max-width: 1200px; margin: 0 auto; }
        .back { color: #C34200; font-weight: 800; text-decoration: none; font-size: 14px; }
        .back:hover { text-decoration: underline; }
        .page-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin: 18px 0 22px; }
        .page-head h1 { margin: 0; font-size: 30px; color: #1c1c1c; }
        .page-head p { margin: 6px 0 0; color: #666; font-size: 14px; }
        .driver-pill { padding: 6px 14px; border-radius: 999px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .4px; }
        .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .stat-box { background: #fff; border-radius: 14px; padding: 16px 18px; box-shadow: 0 4px 12px rgba(0,0,0,.05); }
        .stat-box .label { font-size: 11px; letter-spacing: .5px; text-transform: uppercase; color: #888; font-weight: 700; }
        .stat-box .value { font-size: 22px; font-weight: 800; color: #222; margin-top: 6px; }
        .stat-box .value.orange { color: #C34200; }
        .card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,.05); margin-bottom: 20px; }
        .card h2 { margin: 0 0 4px; font-size: 17px; color: #222; }
        .card .sub { margin: 0 0 16px; font-size: 13px; color: #777; }
        #map { height: 420px; border-radius: 12px; border: 1px solid #eee; z-index: 1; }
        .map-legend { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin: 10px 0 0; font-size: 12px; color: #555; }
        .map-legend span { display: inline-flex; align-items: center; gap: 6px; }
        .legend-stop { width: 18px; height: 18px; border-radius: 50%; background: #C34200; color: #fff; border: 2px solid #fff; box-shadow: 0 1px 3px rgba(0,0,0,.3); font-size: 10px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; }
        .legend-driver { width: 14px; height: 14px; border-radius: 50%; background: #1d4ed8; border: 2px solid #fff; box-shadow: 0 0 6px rgba(29,78,216,.6); }
        .legend-note { color: #999; }
        .trip-table { width: 100%; border-collapse: collapse; }
        .trip-table th { text-align: left; padding: 10px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: .4px; color: #777; background: #f8f9fb; }
        .trip-table th:last-child, .trip-table td:last-child { text-align: right; }
        .trip-table td { padding: 14px 12px; border-bottom: 1px solid #f0f0f0; font-size: 14px; color: #333; vertical-align: top; }
        .trip-table tr:last-child td { border-bottom: none; }
        .order-no { font-weight: 800; color: #C34200; text-decoration: none; white-space: nowrap; }
        .order-no:hover { text-decoration: underline; }
        .store { font-weight: 700; }
        .addr { font-size: 12px; color: #777; margin-top: 2px; }
        .items { font-size: 12px; color: #555; line-height: 1.45; }
        .pill { padding: 4px 9px; border-radius: 999px; font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .3px; white-space: nowrap; }
        .pill.approved, .pill.delivered { background: #dcfce7; color: #15803d; }
        .pill.assigned { background: #dbeafe; color: #1d4ed8; }
        .pill.picked_up, .pill.waiting_for_pickup { background: #ffedd5; color: #c2410c; }
        .pill.in_transit { background: #ffedd5; color: #c2410c; }
        .pill.pending { background: #fef3c7; color: #b45309; }
        .pill.next-stop { background: #C34200; color: #fff; margin-left: 6px; }
        .trip-table tr.next-stop-row { background: #fff7f1; }
        .view-btn { display: inline-block; padding: 6px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 12px; font-weight: 700; color: #333; text-decoration: none; }
        .view-btn:hover { border-color: #C34200; color: #C34200; }
        .empty-note { padding: 20px 0; color: #777; font-size: 14px; }
        .flash { border-radius: 12px; padding: 12px 16px; font-size: 13px; font-weight: 700; margin-bottom: 16px; }
        .flash.success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .flash.error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .head-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 9px 16px; border-radius: 10px; border: 1px solid #ddd; background: #fff; color: #333; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; font-family: inherit; }
        .btn:hover { border-color: #C34200; color: #C34200; }
        .btn.primary { background: #C34200; border-color: #C34200; color: #fff; }
        .btn.primary:hover { background: #9a3400; color: #fff; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }
        .action-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .action-row form { display: flex; gap: 8px; align-items: center; margin: 0; }
        .action-row select { padding: 9px 12px; border: 1px solid #ddd; border-radius: 10px; font-size: 13px; font-family: inherit; background: #fff; min-width: 190px; }
        @media print {
            body { background: #fff; padding: 0; }
            .back, .no-print, .map-card, .head-actions .btn { display: none !important; }
            .card, .stat-box { box-shadow: none; border: 1px solid #ddd; }
            .wrap { max-width: none; }
            .page-head { margin: 0 0 14px; }
            .trip-table th { background: #eee !important; }
        }
    </style>
</head>
<body>
    <div class="wrap">
        <a class="back no-print" href="/php-web/public/drivers">&larr; Back to Drivers</a>

        <?php if ($flash): ?>
            <div class="flash <?= htmlspecialchars($flash['type']) ?> no-print" style="margin-top:16px;">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <div class="page-head">
            <div>
                <h1>Grouped trip: <?= htmlspecialchars($driver['name'] ?? 'Driver') ?></h1>
                <p>
                    <?= $stopCount ?> active <?= $stopCount === 1 ? 'order' : 'orders' ?>
                    <?php if (!empty($driver['phone'])): ?> &middot; <?= htmlspecialchars($driver['phone']) ?><?php endif; ?>
                    <?php if (!empty($driver['license_number'])): ?> &middot; <?= htmlspecialchars($driver['license_number']) ?><?php endif; ?>
                </p>
            </div>
            <div class="head-actions no-print">
                <span class="driver-pill" style="background:<?= $statusBg ?>; color:<?= $statusFg ?>;">
                    <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $driverStatus))) ?>
                </span>
                <a class="btn" href="/php-web/public/drivers/batch?driver_id=<?= (int)$driver['driver_id'] ?>&amp;export=csv">Export CSV</a>
                <button type="button" class="btn" onclick="window.print()">Print manifest</button>
            </div>
        </div>

        <div class="stat-grid">
            <div class="stat-box">
                <div class="label">Orders in trip</div>
                <div class="value"><?= $stopCount ?></div>
            </div>
            <div class="stat-box">
                <div class="label">Trip value</div>
                <div class="value orange">&#8369;<?= number_format($tripTotal, 2) ?></div>
            </div>
            <div class="stat-box">
                <div class="label">Driver online since</div>
                <div class="value" style="font-size:16px;">
                    <?= !empty($driver['online_since']) ? htmlspecialchars(date('M d, g:i A', strtotime($driver['online_since']))) : '&mdash;' ?>
                </div>
            </div>
            <div class="stat-box">
                <div class="label">Last GPS update</div>
                <div class="value" style="font-size:16px;">
                    <?= ($driverLoc && !empty($driverLoc['at'])) ? htmlspecialchars(date('M d, g:i A', strtotime($driverLoc['at']))) : '&mdash;' ?>
                </div>
            </div>
        </div>

        <div class="card no-print">
            <h2>Trip actions</h2>
            <p class="sub">Apply to all <?= $stopCount ?> active <?= $stopCount === 1 ? 'order' : 'orders' ?> in this trip at once.</p>
            <div class="action-row">
                <form method="POST" onsubmit="return confirm('Mark all orders in this trip as delivered and free the driver?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="batch_action" value="complete">
                    <button type="submit" class="btn primary" <?= empty($deliveries) ? 'disabled' : '' ?>>Complete all orders</button>
                </form>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="batch_action" value="reassign">
                    <select name="new_driver_id" required <?= empty($availableDrivers) ? 'disabled' : '' ?>>
                        <option value="">Reassign to...</option>
                        <?php foreach (($availableDrivers ?? []) as $ad): ?>
                            <option value="<?= (int)$ad['driver_id'] ?>"><?= htmlspecialchars($ad['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn" <?= (empty($availableDrivers) || empty($deliveries)) ? 'disabled' : '' ?>>Reassign trip</button>
                </form>
            </div>
            <?php if (empty($availableDrivers)): ?>
                <p class="sub" style="margin:10px 0 0;">No other available drivers — reassignment is unavailable.</p>
            <?php endif; ?>
        </div>

        <div class="card map-card">
            <h2>Route</h2>
            <p class="sub">Driver position and the <?= count($stops) ?> stop<?= count($stops) === 1 ? '' : 's' ?> in this trip, in assignment order &mdash; stop 1 is the next order to deliver.</p>
            <div id="map"></div>
            <div class="map-legend">
                <span><i class="legend-stop">1</i> Stop order (stop 1 = next)</span>
                <span><i class="legend-driver"></i> Driver</span>
                <?php
                    $sharedCoords = [];
                    foreach ($stops as $s) {
                        $sharedCoords[$s['lat'] . ',' . $s['lng']] = ($sharedCoords[$s['lat'] . ',' . $s['lng']] ?? 0) + 1;
                    }
                    $hasShared = max($sharedCoords ?: [0]) > 1;
                ?>
                <?php if ($hasShared): ?>
                    <span class="legend-note">Stops at the same store are spread slightly so both markers stay visible.</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <h2>Orders in this trip</h2>
            <p class="sub">All orders are handled as one batch; the driver is released only after the last is completed. The first row is the next order to deliver.</p>

            <?php if (!empty($deliveries)): ?>
                <table class="trip-table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Store</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Order</th>
                            <th>Delivery</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($deliveries as $i => $d): ?>
                        <tr class="<?= $i === 0 ? 'next-stop-row' : '' ?>">
                            <td>
                                <a class="order-no" href="/php-web/public/orders/view?id=<?= (int)$d['order_id'] ?>">#<?= (int)$d['order_id'] ?></a>
                                <?php if ($i === 0): ?><span class="pill next-stop">Next stop</span><?php endif; ?>
                            </td>
                            <td>
                                <div class="store"><?= htmlspecialchars($d['store_name'] ?? '-') ?></div>
                                <?php if (!empty($d['store_address'])): ?>
                                    <div class="addr"><?= htmlspecialchars($d['store_address']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="items">
                                <?php if (!empty($d['items'])): ?>
                                    <?php foreach ($d['items'] as $it): ?>
                                        <?= (int)$it['quantity'] ?> &times; <?= htmlspecialchars($it['product_name'] ?? 'Item') ?><br>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap; font-weight:700;">&#8369;<?= number_format((float)$d['total_amount'], 2) ?></td>
                            <td><span class="pill <?= htmlspecialchars(strtolower($d['order_status'])) ?>"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', $d['order_status']))) ?></span></td>
                            <td><span class="pill <?= htmlspecialchars(strtolower($d['delivery_status'])) ?>"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', $d['delivery_status']))) ?></span></td>
                            <td><a class="view-btn" href="/php-web/public/orders/view?id=<?= (int)$d['order_id'] ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-note">This driver has no active orders right now.</p>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        const stops = <?= json_encode($stops, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
        const driverLoc = <?= json_encode($driverLoc, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

        function esc(value) {
            return String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[ch]));
        }

        const map = L.map('map');
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap'
        }).addTo(map);

        const bounds = [];
        const route = [];

        // Several orders can share one store, which means identical coordinates.
        // Spread those markers a few metres apart so each one stays clickable
        // instead of hiding underneath the next stop at the same address.
        const coordinateGroups = {};
        stops.forEach((stop, index) => {
            const key = stop.lat.toFixed(6) + ',' + stop.lng.toFixed(6);
            (coordinateGroups[key] = coordinateGroups[key] || []).push(index);
        });
        const markerPositions = stops.map((stop, index) => {
            const key = stop.lat.toFixed(6) + ',' + stop.lng.toFixed(6);
            const group = coordinateGroups[key];
            const positionInGroup = group.indexOf(index);
            if (group.length < 2) return [stop.lat, stop.lng];

            const radiusMeters = 18;
            const angle = (2 * Math.PI * positionInGroup) / group.length - Math.PI / 2;
            const dLat = (radiusMeters * Math.cos(angle)) / 111320;
            const dLng = (radiusMeters * Math.sin(angle)) / (111320 * Math.cos(stop.lat * Math.PI / 180));
            return [stop.lat + dLat, stop.lng + dLng];
        });

        stops.forEach((stop, index) => {
            const icon = L.divIcon({
                className: '',
                html: '<div style="background:#C34200;color:#fff;width:26px;height:26px;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.35);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;">' + (index + 1) + '</div>',
                iconSize: [26, 26],
                iconAnchor: [13, 13]
            });
            L.marker(markerPositions[index], { icon: icon })
                .addTo(map)
                .bindPopup('<b>#' + stop.order_id + '</b>' + (index === 0 ? ' <span style="color:#C34200;font-weight:800;">next stop</span>' : '') +
                           '<br>' + esc(stop.store) +
                           (stop.address ? '<br><span style="color:#666;font-size:12px;">' + esc(stop.address) + '</span>' : '') +
                           '<br><span style="color:#666;font-size:11px;">Stop ' + (index + 1) + ' of ' + stops.length + '</span>');
            bounds.push(markerPositions[index]);
            route.push([stop.lat, stop.lng]);
        });

        if (driverLoc && driverLoc.lat && driverLoc.lng) {
            const driverIcon = L.divIcon({
                className: '',
                html: '<div style="background:#1d4ed8;width:22px;height:22px;border-radius:50%;border:3px solid #fff;box-shadow:0 0 10px rgba(29,78,216,.6);"></div>',
                iconSize: [22, 22],
                iconAnchor: [11, 11]
            });
            L.marker([driverLoc.lat, driverLoc.lng], { icon: driverIcon })
                .addTo(map)
                .bindPopup('<b>Driver</b><br>Latest position' + (driverLoc.at ? '<br><span style="color:#666;font-size:12px;">' + esc(driverLoc.at) + '</span>' : ''));

            if (route.length) {
                route.unshift([driverLoc.lat, driverLoc.lng]);
            }
            bounds.push([driverLoc.lat, driverLoc.lng]);
        }

        if (route.length > 1) {
            L.polyline(route, { color: '#C34200', weight: 4, opacity: 0.75, dashArray: '8 8' }).addTo(map);
        }

        if (bounds.length === 1) {
            map.setView(bounds[0], 16);
        } else if (bounds.length > 1) {
            map.fitBounds(bounds, { padding: [40, 40] });
        } else {
            map.setView([10.3157, 123.8854], 13); // Cebu City fallback
        }
    </script>
</body>
</html>
