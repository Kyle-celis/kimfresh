<?php /* Guide view — manual trips vs auto-assign */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KimFresh - Dispatch Guide</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/php-web/public/css/theme.css">
    <link rel="stylesheet" href="/php-web/public/css/dashboard.css">
    <link rel="stylesheet" href="/php-web/public/css/app-shell.css?v=1">
    <style>
        .guide-wrap { max-width: 820px; }
        .guide-lead { color: #666; font-size: 14px; margin: 6px 0 22px; }
        .guide-card { background: #fff; border: 1px solid #eee; border-radius: 14px; padding: 20px 22px; margin-bottom: 16px; box-shadow: 0 2px 10px rgba(0,0,0,.04); }
        .guide-card h2 { font-size: 16px; margin: 0 0 4px; color: #333; display: flex; align-items: center; gap: 8px; }
        .guide-card p { font-size: 13.5px; color: #555; line-height: 1.65; margin: 8px 0; }
        .guide-card ul { margin: 8px 0 0 18px; padding: 0; }
        .guide-card li { font-size: 13.5px; color: #555; line-height: 1.7; }
        .guide-pill { font-size: 10px; font-weight: 800; letter-spacing: .4px; text-transform: uppercase; padding: 3px 9px; border-radius: 999px; }
        .guide-pill.auto { background: #eef0f4; color: #444; }
        .guide-pill.manual { background: #fffbeb; color: #92400e; }
        .guide-foot { font-size: 12.5px; color: #888; }
        .guide-back { display: inline-block; margin-top: 6px; font-size: 13px; font-weight: 800; color: #C34200; text-decoration: none; }
    </style>
</head>
<body>
    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="/php-web/public/logo.png" alt="KimFresh" class="logo">
                <p>Administration</p>
            </div>
            <nav class="menu">
                <a href="/php-web/public/dashboard">
                    <svg viewBox="0 0 24 24"><path d="M4 4h16a1 1 0 0 1 1 1v4H3V5a1 1 0 0 1 1-1zm-1 7h8v9H4a1 1 0 0 1-1-1v-8zm10 0h8v8a1 1 0 0 1-1 1h-7v-9z"/></svg>
                    Dashboard
                </a>
                <a href="/php-web/public/products">
                    <svg viewBox="0 0 24 24"><path d="M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2 5v2h8V7H8zm0 4v2h8v-2H8zm0 4v2h5v-2H8z"/></svg>
                    Products
                </a>
                <a href="/php-web/public/orders">
                    <svg viewBox="0 0 24 24"><path d="M12 2 2 7l10 5 10-5-10-5zm-8.5 8.2L2 11l10 5 10-5-1.5-.8L12 14 3.5 10.2zm0 4L2 15l10 5 10-5-1.5-.8L12 18l-8.5-3.8z"/></svg>
                    Orders
                </a>
                <a href="/php-web/public/drivers">
                    <svg viewBox="0 0 24 24"><path d="M12 2a4 4 0 0 1 4 4v1h1a2 2 0 0 1 2 2v3a7 7 0 0 1-14 0V9a2 2 0 0 1 2-2h1V6a4 4 0 0 1 4-4zM5 20h14v2H5v-2z"/></svg>
                    Drivers
                </a>
                <a href="/php-web/public/analytics">
                    <svg viewBox="0 0 24 24"><path d="M3 3v18h18V3H3zm16 16H5V5h14v14zM7 16h2V9H7v7zm4 0h2V7h-2v9zm4 0h2v-4h-2v4z"/></svg>
                    Analytics
                </a>
                <a href="/php-web/public/guide" style="font-weight:800;">
                    <svg viewBox="0 0 24 24"><path d="M4 3h7a3 3 0 0 1 3 3v15a3 3 0 0 0-3-3H4V3zm16 0h-4a3 3 0 0 0-3 3v15a3 3 0 0 1 3-3h4V3z"/></svg>
                    Dispatch Guide
                </a>
            </nav>
        </aside>

        <div class="main-area">
            <main class="main-content guide-wrap">
                <p class="overview-label">Help</p>
                <h1>How orders reach a driver</h1>
                <p class="guide-lead">Two ways an order gets a driver: the system picks one, or you pick one. Here is the short version of both.</p>

                <div class="guide-card">
                    <h2>Auto-assign <span class="guide-pill auto">System picks</span></h2>
                    <p>Whenever an order is approved, the system hands it to the next driver in line. The line is a simple rotation: the driver after whoever got the last trip goes next, wrapping back to the top.</p>
                    <ul>
                        <li>Only drivers who are <strong>Available</strong> and approved are in the line. Offline, inactive, and drivers already holding a trip are skipped.</li>
                        <li>A driver marked <strong>Group OK</strong> can be handed up to <strong>3 waiting orders as one trip</strong>.</li>
                        <li>A driver marked <strong>Solo only</strong> always gets exactly one order.</li>
                        <li>If nobody is available, the order waits and you can assign it by hand.</li>
                    </ul>
                </div>

                <div class="guide-card">
                    <h2>Manual single trip <span class="guide-pill manual">You pick</span></h2>
                    <p>On the Drivers page, press <strong>Assign</strong> on a driver, choose <strong>Solo</strong>, pick one order, and confirm. The driver gets that one order.</p>
                </div>

                <div class="guide-card">
                    <h2>Manual group trip <span class="guide-pill manual">You pick</span></h2>
                    <p>Press <strong>Assign</strong>, choose <strong>Group</strong>, then pick the first order. The system suggests other waiting orders that share a product with it or whose store is within 1.5 km, each showing how far away it is. Tick the ones you want (or use <strong>Select all nearby</strong>), watch the Stops and trip distance update, then confirm.</p>
                    <ul>
                        <li>Drivers who set themselves to <strong>Solo only</strong> have no <strong>Assign</strong> button at all — dispatch hands them one order at a time, and the server rejects a manual assignment for them.</li>
                        <li>You can add stops to a driver who is already on a trip; their current stops stay and the new order joins the same trip.</li>
                    </ul>
                </div>

                <div class="guide-card">
                    <h2>Waiting for accept</h2>
                    <p>Assigning an order does not start the delivery. The driver's row shows <strong>Awaiting Accept</strong> until they open the app and accept the order; only then do they count as <strong>On Delivery</strong>. While an order is waiting to be accepted you can still add more stops to that trip, but the driver cannot flip themselves back to Available.</p>
                </div>

                <div class="guide-card">
                    <h2>Who can be assigned to</h2>
                    <ul>
                        <li><strong>Available</strong> — yes.</li>
                        <li><strong>On Delivery</strong> — yes, the new order is added to their trip.</li>
                        <li><strong>Awaiting Accept</strong> — yes, the new order joins the trip they have not accepted yet.</li>
                        <li><strong>Offline (On Break)</strong> — no, they need to go back online first.</li>
                        <li><strong>Inactive</strong> — no, the account is deactivated.</li>
                    </ul>
                </div>

                <p class="guide-foot">Solo and Group OK are set by the driver in the KimFresh driver app, under Profile &rarr; Orders you accept.</p>
                <a class="guide-back" href="/php-web/public/drivers">&larr; Back to Drivers</a>
            </main>
        </div>
    </div>
</body>
</html>
