<?php /* Products view — variables provided by ProductController::index() */
$out_of_stock = $out_of_stock ?? 0;
$store = is_array($store ?? null) ? $store : null;
$store_manual_override = $store['manual_override'] ?? null;
$store_open_time = $store['open_time'] ?? '08:00:00';
$store_close_time = $store['close_time'] ?? '17:00:00';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KimFresh - Products</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/php-web/public/css/theme.css">
    <link rel="stylesheet" href="/php-web/public/css/products.css">
    <link rel="stylesheet" href="/php-web/public/css/dashboard.css">
    <link rel="stylesheet" href="/php-web/public/css/responsive.css">
    <style>
        :root { --primary: #C34200; --primary-dark: #9a3400; --primary-soft: #fdf0e6; }
        body { margin: 0 !important; padding: 0 !important; background: #f4f6fa; font-family: 'Nunito Sans', sans-serif; }
        .sidebar { background: linear-gradient(165deg, #d94a00 0%, #cf561a 55%, #c96a3a 100%) !important; padding-right: 0 !important; }
        .sidebar .sidebar-brand p { font-size: 13px; font-weight: 600; color: #fff; opacity: .95; }
        .sidebar .menu { display: flex; flex-direction: column; gap: 4px; padding: 0 !important; margin-top: 40px; }
        .sidebar .menu a { display: flex; align-items: center; gap: 14px; margin: 0 0 0 12px; padding: 15px 22px; color: #fff; font-size: 17px; font-weight: 800; text-decoration: none; border-radius: 999px 0 0 999px; background: transparent; transition: background .15s; }
        .sidebar .menu a svg { width: 18px; height: 18px; flex-shrink: 0; fill: currentColor; }
        .sidebar .menu a:hover { background: rgba(255,255,255,.14); }
        .sidebar .menu a.active { background: #f4f5f9; color: #d9480f; box-shadow: none; }
        /* ---------- Sidebar brand (same as Drivers) ---------- */
        .sidebar .sidebar-brand { display: flex !important; flex-direction: column !important; align-items: center !important; justify-content: center !important; text-align: center !important; padding: 28px 16px 22px !important; margin: 0 !important; border-bottom: 1px solid rgba(255,255,255,.18) !important; }
        .sidebar .sidebar-brand .logo { display: block !important; margin: 0 auto !important; }
        .sidebar .sidebar-brand p { margin: 12px 0 0 !important; text-align: center !important; }
        .store-status-box { background: #fff; padding: 18px 24px; border-radius: 16px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
        .store-status-box h3 { margin: 0; font-size: 18px; font-weight: 800; color: #111; }
        .store-status-box h3 .state { margin-left: 14px; font-weight: 700; font-size: 17px; }
        .store-status-box p { margin: 4px 0 0 0; font-size: 15px; color: #8a8a8a; }
        .btn-store { color: #fff; border: none; padding: 0 22px; height: 42px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer; }
        .btn-store.open { background: #0a9a1f; }
        .btn-store.closed { background: #dc2626; }
        .btn-store.reset { background: #6d6d6d; }
        .stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 20px; }
        .stat-card { background: #fff; border-radius: 16px; padding: 14px 18px 12px; box-shadow: none; }
        .stat-card p { margin: 0 0 2px; font-size: 11px; font-weight: 700; color: #6b6b6b; }
        .stat-card h2 { margin: 0; font-size: 30px; font-weight: 800; color: #d9480f; line-height: 1.1; }
        .table-section { background: #fff; border-radius: 16px; padding: 16px 12px 16px; box-shadow: none; }
        .toolbar { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; flex-wrap: wrap; }
        .search-box { position: relative; flex: 1; min-width: 200px; }
        .search-box svg { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #777; pointer-events: none; }
        .search-box input { width: 100%; height: 52px; padding: 0 20px 0 46px; border: none; background: #eef0f4; border-radius: 999px; font-size: 14px; font-family: inherit; outline: none; }
        .search-box input:focus { box-shadow: 0 0 0 2px #C34200 inset; background: #fff; }
        .pill-btn { height: 52px; padding: 0 24px; border-radius: 999px; font-size: 14px; font-weight: 700; font-family: inherit; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; white-space: nowrap; }
        .pill-btn.solid { background: #d9480f; color: #fff; border: 1px solid #d9480f; }
        .pill-btn.solid:hover { background: #9a3400; }
        .pill-btn.outline { background: #fff; color: #d9480f; border: 1px solid #d9480f; }
        .pill-btn.outline:hover, .pill-btn.outline.open { background: var(--primary-soft); }
        .menu-wrap { position: relative; }
        .pop { position: absolute; top: 46px; right: 0; min-width: 190px; background: #fff; border: 1px solid #eee; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); padding: 8px; display: none; z-index: 100; }
        .pop.show { display: block; }
        .pop a, .pop button, .pop .pop-label { display: block; width: 100%; text-align: left; padding: 9px 12px; font-size: 13px; font-weight: 600; color: #333; text-decoration: none; background: transparent; border: none; border-radius: 8px; cursor: pointer; font-family: inherit; }
        .pop a:hover, .pop button:hover { background: #fdf0e6; color: #C34200; }
        .pop .pop-label { font-size: 11px; color: #999; cursor: default; padding-bottom: 2px; }
        .pop a.active, .pop button.active { color: #C34200; background: #fdf0e6; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; table-layout: auto; }
        th:nth-child(1) { min-width: 180px; } /* Product Name */
        th:nth-child(2) { width: 100px; }     /* Price */
        th:nth-child(3) { width: 130px; }     /* Current Stock */
        th:nth-child(4) { width: 120px; }     /* Low Stock Threshold */
        th:nth-child(5) { width: 140px; }     /* Status */
        th:nth-child(6) { min-width: 180px; } /* Last Updated */
        th:nth-child(7) { width: 140px; }     /* Action */
        thead tr { background: #f1f2f6; }
        th { text-align: center; padding: 16px 12px; font-size: 16px; color: #222; font-weight: 600; white-space: nowrap; }
        th:first-child, td:first-child { text-align: left; padding-left: 16px; }
        th a { color: #333; text-decoration: none; }
        th a:hover { color: #C34200; text-decoration: none; }
        td { padding: 16px 12px; font-size: 15px; text-align: center; border: none; color: #222; }
        tbody tr:first-child td { padding-top: 26px; }
        tbody tr:hover { background: #fffaf6; }
        .product-name { font-weight: 600; color: #222; font-size: 16px; }
        .product-sku { color: #999; font-size: 11px; margin-top: 2px; }
        .price { font-weight: 600; }
        .status { display: inline-flex; align-items: center; justify-content: center; padding: 8px 16px; font-size: 13px; font-weight: 700; border-radius: 999px; color: #ffffff !important; min-width: 80px; text-transform: uppercase; letter-spacing: 0.5px; }
        .status.in-stock { background: #1fae2f; }
        .status.low-stock { background: #f59e0b; }
        .status.out-of-stock { background: #6b7280; }
        .updated { font-size: 13px; color: #666; line-height: 1.6; white-space: nowrap; }
        .actions { display: flex; gap: 6px; justify-content: center; }
        .btn-edit { padding: 8px 18px; font-size: 13px; font-weight: 600; color: #d9480f; background: #fff; border: 1px solid #f0a883; border-radius: 999px; cursor: pointer; }
        .btn-edit:hover { background: var(--primary-soft); }
        .btn-delete { padding: 8px 18px; font-size: 13px; font-weight: 600; color: #fff; background: #e0001b; border: 1px solid #e0001b; border-radius: 999px; cursor: pointer; }
        .btn-delete:hover { background: #b00016; }
        .btn-edit:disabled, .btn-delete:disabled { opacity: .5; cursor: not-allowed; }
        .main-area { margin-left: 270px !important; width: calc(100% - 270px) !important; display: flex; flex-direction: column; min-height: 100vh; }
        .top-header { width: 100% !important; background: #fff !important; padding: 30px 50px !important; border-bottom: 1px solid #f0f0f0 !important; border-radius: 0 !important; margin: 0 !important; box-shadow: 0 2px 10px rgba(0,0,0,0.02) !important; display: flex !important; justify-content: flex-end !important; align-items: center !important; gap: 30px; box-sizing: border-box !important; position: sticky; top: 0; z-index: 999; }
        .main-content { padding: 24px 40px 40px !important; flex-grow: 1 !important; }
        .overview-label { margin: 0 0 2px; color: var(--primary); font-weight: 800; font-size: 18px; }
        .main-content h1 { margin: 0 0 18px; font-size: 32px; font-weight: 800; color: #111; }
        .pagination { display: flex; justify-content: center; gap: 6px; margin-top: 24px; }
        .pagination a, .pagination span { display: inline-flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; padding: 0 12px; border-radius: 8px; font-size: 13px; font-weight: 700; text-decoration: none; border: 1px solid #ddd; color: #555; background: #fff; }
        .pagination a:hover { background: #fdf0e6; border-color: #C34200; color: #C34200; }
        .pagination .active { background: #C34200; border-color: #C34200; color: #fff; }
        .pagination .disabled { opacity: .5; pointer-events: none; }
        .primary-btn { padding: 10px 20px; background: #C34200; color: #fff; border: none; border-radius: 999px; cursor: pointer; font-weight: 700; }
        .primary-btn:disabled { opacity: .5; cursor: not-allowed; }
        .error-banner { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 8px; margin-bottom: 20px; font-weight: bold; border: 1px solid #f87171; }
        dialog { width: 90%; max-width: 460px; margin: auto; padding: 28px; border: none; border-radius: 18px; box-shadow: 0 20px 60px rgba(0,0,0,0.35); }
        dialog::backdrop { background: rgba(0,0,0,0.55); }
        dialog h2 { font-size: 20px; font-weight: 800; margin-bottom: 15px; }
        dialog label { display: block; margin-bottom: 5px; font-size: 12px; font-weight: 700; color: #555; }
        dialog input { width: 100%; height: 40px; margin-bottom: 15px; padding: 0 14px; font-size: 13px; border: 1px solid #ddd; border-radius: 8px; outline: none; }
        dialog .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        dialog .dialog-buttons { display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; }
        dialog .cancel-btn { padding: 10px 20px; background: #eee; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; }
        dialog .primary-btn { border-radius: 8px; }
        .profile-menu { position: relative; }
        .profile-trigger { display: flex; align-items: center; gap: 12px; background: transparent; border: none; cursor: pointer; padding: 4px 8px; border-radius: 10px; transition: 0.2s; }
        .profile-trigger:hover { background: #fdf0e6; }
        .profile-trigger .avatar { width: 54px; height: 54px; border-radius: 50%; background: #F2B58F; color: var(--primary); display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 20px; }
        .profile-trigger .user-name { font-size: 16px; font-weight: 700; color: #222; }
        .profile-trigger .user-role { font-size: 13px; color: #666; }
        .profile-chevron { width: 16px; height: 16px; border-radius: 50%; border: 1px solid #ccc; display: flex; align-items: center; justify-content: center; margin-left: 10px; }
        .profile-dropdown { position: absolute; top: 100%; right: 0; background: white; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); width: 200px; padding: 8px; display: none; z-index: 100; border: 1px solid #eee; }
        .profile-dropdown.show { display: block; }
        .dropdown-account { padding: 12px; border-bottom: 1px solid #eee; margin-bottom: 8px; }
        .dropdown-account strong { display: block; font-size: 14px; color: #333; }
        .dropdown-account span { font-size: 12px; color: #777; }
        .dropdown-item { display: flex; align-items: center; gap: 10px; padding: 10px 12px; text-decoration: none; color: #333; font-size: 13px; font-weight: 600; border-radius: 8px; transition: 0.2s; }
        .dropdown-item:hover { background: #fdf0e6; color: var(--primary); }
        .notification-container { position: relative; margin-right: 0; }
        .notification-bell { position: relative; display: flex; align-items: center; justify-content: center; width: 48px; height: 48px; border-radius: 50%; background: var(--primary); cursor: pointer; }
        .notification-bell svg { width: 24px; height: 24px; }
        .notif-badge { position: absolute; top: -6px; right: -8px; background: #dc2626; color: #fff; font-size: 11px; font-weight: 800; min-width: 20px; height: 20px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 2px solid #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .notif-dropdown { position: absolute; top: 45px; right: 0; width: 320px; background: white; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); border: 1px solid #eee; display: none; z-index: 1000; color: #333; overflow: hidden; }
        .notif-dropdown.show { display: block; }
        .notif-header { display: flex; justify-content: space-between; align-items: center; padding: 15px; border-bottom: 1px solid #eee; }
        .notif-header h3 { margin: 0; font-size: 16px; font-weight: 800; color: #333; }
        .notif-mark-read { color: var(--primary); text-decoration: none; font-size: 13px; font-weight: 600; }
        .notif-mark-read:hover { text-decoration: underline; }
        .notif-list { max-height: 350px; overflow-y: auto; }
        .notif-item { display: flex; gap: 12px; padding: 12px 15px; border-bottom: 1px solid #f5f5f5; text-decoration: none; color: #333; transition: background 0.2s; }
        .notif-item:hover { background: #fdf0e6; }
        .notif-icon { width: 45px; height: 45px; border-radius: 50%; background: var(--primary); color: white; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-weight: bold; font-size: 16px; }
        .notif-content { flex: 1; display: flex; flex-direction: column; justify-content: center; }
        .notif-content p { margin: 0 0 4px 0; font-size: 13px; line-height: 1.3; color: #444; }
        .notif-content strong { font-weight: 800; color: #333; }
        .notif-time { color: #888; font-size: 11px; font-weight: 600; }
        .notif-empty { padding: 20px; text-align: center; color: #888; font-size: 13px; }
        @media (max-width: 900px) { .stats-row { grid-template-columns: repeat(2, 1fr); } }
        @media print { .sidebar, .top-header, .page-head, .actions, .pagination, .toolbar, .primary-btn, .store-status-box, .stats-row { display: none !important; } body { background: #fff !important; margin: 0 !important; } .dashboard-layout { display: block !important; } .main-area { margin-left: 0 !important; width: 100% !important; } .main-content { padding: 0 !important; } .table-section { box-shadow: none !important; padding: 0 !important; } th, td { border: 1px solid #000 !important; padding: 8px !important; font-size: 12px !important; } th { background: #eee !important; } th:last-child, td:last-child { display: none !important; } }
    
        /* ---------- Sidebar typography (same on all pages) ---------- */
        .sidebar, .sidebar * { font-family: 'Nunito Sans', sans-serif !important; }
        .sidebar .sidebar-brand .logo { width: 120px !important; max-width: 100% !important; height: auto !important; }
        .sidebar .sidebar-brand p { font-size: 13px !important; font-weight: 600 !important; color: #fff !important; opacity: .95 !important; }
        .sidebar .menu a { font-size: 17px !important; font-weight: 800 !important; }
    </style>
<link rel="stylesheet" href="/php-web/public/css/app-shell.css?v=1">
</head>
<body>
    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="/php-web/public/logo.png" alt="KimFresh" class="logo">
                <p>Administration</p>
            </div>
            <nav class="menu">
                <a href="/php-web/public/dashboard"><svg viewBox="0 0 24 24"><path d="M4 4h16a1 1 0 0 1 1 1v4H3V5a1 1 0 0 1 1-1zm-1 7h8v9H4a1 1 0 0 1-1-1v-8zm10 0h8v8a1 1 0 0 1-1 1h-7v-9z"/></svg>Dashboard</a>
                <a href="/php-web/public/products" class="active"><svg viewBox="0 0 24 24"><path d="M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2 5v2h8V7H8zm0 4v2h8v-2H8zm0 4v2h5v-2H8z"/></svg>Products</a>
                <a href="/php-web/public/orders"><svg viewBox="0 0 24 24"><path d="M12 2 2 7l10 5 10-5-10-5zm-8.5 8.2L2 11l10 5 10-5-1.5-.8L12 14 3.5 10.2zm0 4L2 15l10 5 10-5-1.5-.8L12 18l-8.5-3.8z"/></svg>Orders</a>
                <a href="/php-web/public/drivers"><svg viewBox="0 0 24 24"><path d="M12 2a4 4 0 0 1 4 4v1h1a2 2 0 0 1 2 2v3a7 7 0 0 1-14 0V9a2 2 0 0 1 2-2h1V6a4 4 0 0 1 4-4zM5 20h14v2H5v-2z"/></svg>Drivers</a>
                <a href="/php-web/public/analytics"><svg viewBox="0 0 24 24"><path d="M3 3v18h18V3H3zm16 16H5V5h14v14zM7 16h2V9H7v7zm4 0h2V7h-2v9zm4 0h2v-4h-2v4z"/></svg>Analytics</a>
            </nav>
        </aside>
        <div class="main-area">
            <header class="top-header">
                <div class="profile-menu" id="profileMenu">
                    <button type="button" class="profile-trigger" onclick="toggleProfileMenu(event)">
                        <div class="avatar">A</div>
                        <div class="user-info" style="text-align: left;">
                            <p class="user-name" style="margin: 0;"><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?></p>
                            <p class="user-role" style="margin: 0;">Admin</p>
                        </div>
                        <span class="profile-chevron"><svg width="8" height="8" viewBox="0 0 12 8"><path d="M1 1l5 5 5-5" fill="none" stroke="#666" stroke-width="2" stroke-linecap="round"/></svg></span>
                    </button>
                    <div class="profile-dropdown" id="profileDropdown">
                        <div class="dropdown-account">
                            <strong><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?></strong>
                            <span><?= htmlspecialchars($_SESSION['admin_email'] ?? 'admin@kimfresh.com') ?></span>
                        </div>
                        <a href="/php-web/public/settings" class="dropdown-item">Settings</a>
                        <a href="/php-web/public/logs" class="dropdown-item">Activity Logs</a>
                        <form method="POST" action="/php-web/public/logout" style="margin:0;"><?= csrf_field() ?><button type="submit" class="dropdown-item" style="color:#C34200;background:none;border:0;cursor:pointer;width:100%;text-align:left;">Logout</button></form>
                    </div>
                </div>
                <div class="notification-container" id="notifContainer">
                    <div class="notification-bell" onclick="toggleNotifications(event)">
                        <svg viewBox="0 0 24 24" fill="#fff" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                        <span id="notif-badge" class="notif-badge" style="display: none;">0</span>
                    </div>
                    <div class="notif-dropdown" id="notifDropdown">
                        <div class="notif-header"><h3>Notifications</h3><a href="/php-web/public/orders" class="notif-mark-read">View All</a></div>
                        <div class="notif-list" id="notifList"><div class="notif-empty">No new orders</div></div>
                    </div>
                </div>
            </header>
            <main class="main-content">
                <?php require __DIR__ . '/../partials/flash.php'; ?>
                <p class="overview-label">Manage</p>
                <div class="page-head" style="display:flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; gap: 12px; flex-wrap: wrap;">
                    <div><h1 style="margin:0;">Products</h1><p style="margin-top:5px;">Add, delete and keep track of your kimchi stock.</p></div>
                    <div><button class="primary-btn" <?= $is_store_open ? 'disabled title="Close the store first to add products"' : '' ?> onclick="openProductModal()">+ Add Product</button></div>
                </div>
                <div class="store-status-box">
                    <div><h3>Application Status: <span class="state" style="color: <?= $is_store_open ? '#00b140' : '#dc2626' ?>;"><?= $is_store_open ? 'OPEN' : 'CLOSE' ?></span></h3><p><?php if ($store_manual_override !== null): ?>Manual Override Active.<?php else: ?>Auto Schedule: <?= date('h:i A', strtotime($store_open_time)) ?> - <?= date('h:i A', strtotime($store_close_time)) ?><?php endif; ?></p></div>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <?php if ($store_manual_override !== null): ?><form method="POST" style="margin:0;"><?= csrf_field() ?><button type="submit" name="reset_schedule" class="btn-store reset">Reset to Schedule</button></form><?php endif; ?>
                        <form method="POST" style="margin:0;"><?= csrf_field() ?><input type="hidden" name="override_value" value="<?= $is_store_open ? 0 : 1 ?>"><button type="submit" name="toggle_manual" class="btn-store <?= $is_store_open ? 'closed' : 'open' ?>"><?= $is_store_open ? 'Close Store' : 'Open Store' ?></button></form>
                    </div>
                </div>
                <div class="stats-row">
                    <div class="stat-card"><p>Total Products</p><h2><?= (int)$total_products ?></h2></div>
                    <div class="stat-card"><p>Available Products</p><h2><?= (int)$available_products ?></h2></div>
                    <div class="stat-card"><p>Low Stock</p><h2><?= (int)$low_stock ?></h2></div>
                    <div class="stat-card"><p>Out of Stock</p><h2><?= (int)$out_of_stock ?></h2></div>
                </div>
                <section class="table-section">
                    <div class="toolbar">
                        <div class="search-box">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="text" id="productSearch" placeholder="Search" autocomplete="off">
                        </div>
                        <div class="menu-wrap">
                            <button type="button" class="pill-btn solid" onclick="togglePop(event, 'exportPop')" style="padding: 0 16px; font-size: 18px; font-weight: 900; letter-spacing: 1px; min-width: 42px; justify-content: center;" title="Options">&#8942;</button>
                            <div class="pop" id="exportPop"><a href="/php-web/public/products/export-csv">Export CSV</a><a href="?export_pdf=1" download="KimFresh_Products.pdf">Export PDF</a><button type="button" onclick="document.getElementById('importModal').showModal(); closePops();">Import CSV</button></div>
                        </div>
                        <div class="menu-wrap">
                            <button type="button" class="pill-btn outline" onclick="togglePop(event, 'filterPop')">Filters <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="6" x2="20" y2="6"></line><line x1="7" y1="12" x2="17" y2="12"></line><line x1="10" y1="18" x2="14" y2="18"></line></svg></button>
                            <div class="pop" id="filterPop"><span class="pop-label">Status</span><button type="button" class="active" data-filter="all">All</button><button type="button" data-filter="in-stock">In Stock</button><button type="button" data-filter="low-stock">Low Stock</button><button type="button" data-filter="out-of-stock">Out of Stock</button></div>
                        </div>
                        <div class="menu-wrap">
                            <button type="button" class="pill-btn outline" onclick="togglePop(event, 'sortPop')">Sort <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="19" x2="12" y2="5"></line><polyline points="5 12 12 5 19 12"></polyline><line x1="16" y1="9" x2="22" y2="9"></line><line x1="16" y1="14" x2="22" y2="14"></line></svg></button>
                            <div class="pop" id="sortPop"><a href="?sort=name_asc" class="<?= $sort === 'name_asc' ? 'active' : '' ?>">Name (A-Z)</a><a href="?sort=name_desc" class="<?= $sort === 'name_desc' ? 'active' : '' ?>">Name (Z-A)</a><a href="?sort=price_asc" class="<?= $sort === 'price_asc' ? 'active' : '' ?>">Price (low to high)</a><a href="?sort=price_desc" class="<?= $sort === 'price_desc' ? 'active' : '' ?>">Price (high to low)</a><a href="?sort=stock_asc" class="<?= $sort === 'stock_asc' ? 'active' : '' ?>">Stock (low to high)</a><a href="?sort=stock_desc" class="<?= $sort === 'stock_desc' ? 'active' : '' ?>">Stock (high to low)</a></div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table id="productsTable">
                            <thead>
                                <tr><th><a href="?sort=<?= $sort === 'name_asc' ? 'name_desc' : 'name_asc' ?>">Product Name</a></th><th><a href="?sort=<?= $sort === 'price_asc' ? 'price_desc' : 'price_asc' ?>">Price</a></th><th><a href="?sort=<?= $sort === 'stock_asc' ? 'stock_desc' : 'stock_asc' ?>">Current Stock</a></th><th>Low Stock Threshold</th><th>Status</th><th>Last Updated</th><th>Action</th></tr>
                            </thead>
                            <tbody>
                                <?php if ($products->num_rows > 0): while ($row = $products->fetch_assoc()): ?>
                                    <?php
                                        $stock = (int)$row['stock_quantity'];
                                        if ($stock <= 0) { $statusLabel = 'Out of Stock'; $statusClass = 'out-of-stock'; }
                                        elseif ($stock <= (int)$row['reorder_level']) { $statusLabel = 'Low Stock'; $statusClass = 'low-stock'; }
                                        else { $statusLabel = 'In Stock'; $statusClass = 'in-stock'; }
                                        $updatedRaw = $row['updated_at'] ?? $row['last_updated'] ?? $row['created_at'] ?? null; $updatedTs  = $updatedRaw ? strtotime($updatedRaw) : false;
                                        $isHighlighted = isset($_SESSION['highlight_products']) && in_array($row['product_id'], $_SESSION['highlight_products']); $rowStyle = $isHighlighted ? "style='background-color:#fef3c7;'" : "";
                                    ?>
                                    <tr <?= $rowStyle ?> data-status="<?= $statusClass ?>" data-search="<?= htmlspecialchars(strtolower($row['name'] . ' ' . $row['sku'] . ' ' . ($row['description'] ?? ''))) ?>">
                                        <td title="<?= htmlspecialchars('SKU: ' . $row['sku'] . (!empty($row['description']) ? ' - ' . $row['description'] : '')) ?>">
                                            <div style="display: flex; align-items: center; gap: 12px;">
                                                <?php if (!empty($row['image'])): ?>
                                                    <img src="<?= htmlspecialchars($row['image']) ?>" alt="<?= htmlspecialchars($row['name']) ?>" style="width: 48px; height: 48px; object-fit: cover; border-radius: 10px; border: 1px solid #eee; flex-shrink: 0;">
                                                <?php else: ?>
                                                    <div style="width: 48px; height: 48px; border-radius: 10px; background: #f1f2f6; display: flex; align-items: center; justify-content: center; flex-shrink: 0; color: #b0b3b8;">
                                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M21 19V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z"/></svg>
                                                    </div>
                                                <?php endif; ?>
                                                <div>
                                                    <div class="product-name"><?= htmlspecialchars($row['name']) ?></div>

                                                </div>
                                            </div>
                                        </td>
                                        <td class="price">&#8369; <?= number_format($row['unit_price'], 0) ?></td>
                                        <td><?= $stock ?></td>
                                        <td><?= (int)$row['reorder_level'] ?></td>
                                        <td><span class="status <?= $statusClass ?>"><?= $statusLabel ?></span></td>
                                        <td class="updated"><?php if ($updatedTs): ?><?= date('F d, Y', $updatedTs) ?><br><?= date('g:i A', $updatedTs) ?><?php else: ?>&mdash;<?php endif; ?></td>
                                        <td class="actions-cell">
                                            <div class="actions">
                                                <button class="btn-edit" <?= $is_store_open ? 'disabled title="Close the store first"' : '' ?> onclick='openProductModal(<?= htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8') ?>)'>Edit</button><button class="btn-delete" <?= $is_store_open ? 'disabled title="Close the store first"' : '' ?> onclick='openDeleteModal(<?= (int)$row['product_id'] ?>, <?= htmlspecialchars(json_encode($row['name']), ENT_QUOTES, 'UTF-8') ?>)'>Delete</button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="7" style="text-align:center;">No products found</td></tr>
                                <?php endif; ?>
                                <tr id="noMatchRow" style="display:none;"><td colspan="7" style="text-align:center; color:#888;">No matching products</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?><a href="?sort=<?= $sort ?>&page=<?= $page - 1 ?>">Prev</a><?php else: ?><span class="disabled">Prev</span><?php endif; ?>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?><?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="?sort=<?= $sort ?>&page=<?= $i ?>"><?= $i ?></a><?php endif; ?><?php endfor; ?>
                        <?php if ($page < $total_pages): ?><a href="?sort=<?= $sort ?>&page=<?= $page + 1 ?>">Next</a><?php else: ?><span class="disabled">Next</span><?php endif; ?>
                    </div>
                    <?php endif; ?>
                </section>
            </main>
        </div>
    </div>

    <dialog id="productModal">
        <h2 id="modalTitle">Add Product</h2>
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="product_id" id="form_id" value="">
            <label>Product Name</label><input type="text" name="name" id="form_name" maxlength="50" required>
            <label style="margin-top: 15px;">Product Photo</label>
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 15px;">
                <img id="form_image_preview" alt="Product preview" style="width: 64px; height: 64px; object-fit: cover; border-radius: 10px; border: 1px solid #ddd; display: none; flex-shrink: 0;">
                <input type="file" name="image" id="form_image" accept="image/jpeg,image/png,image/webp" style="flex: 1; padding: 8px; border: 1px solid #ddd; border-radius: 8px; font-size: 12px; background: #fff;">
            </div>
            <label>Description</label><textarea name="description" id="form_description" maxlength="255" rows="2" placeholder="Brief description..." style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 15px; resize: vertical; font-family: inherit;"></textarea>
            <div class="row"><div><label>Price (&#8369;)</label><input type="number" step="0.01" min="0" name="unit_price" id="form_price" required></div><div><label>Low Stock Threshold</label><input type="number" min="1" name="reorder_level" id="form_reorder" required></div></div>
            <label>Stock Quantity</label><input type="number" min="0" name="stock_quantity" id="form_stock" required>
            <div class="dialog-buttons"><button type="button" class="cancel-btn" onclick="closeProductModal()">Cancel</button><button type="submit" name="save_product" class="primary-btn">Save Product</button></div>
        </form>
    </dialog>

    <dialog id="deleteModal">
        <h2 style="color: #dc2626; margin-bottom: 10px;">Confirm Deletion</h2>
        <p style="margin-bottom: 20px; font-size: 14px; color: #555;">Delete <strong id="deleteProductName"></strong>? It will be hidden from the catalogue, but its order history is kept. Adding a product with the same name later restores it.</p>
        <form method="POST" id="deleteForm">
            <?= csrf_field() ?><input type="hidden" name="product_id" id="delete_product_id" value="">
            <div class="dialog-buttons"><button type="button" class="cancel-btn" onclick="closeDeleteModal()">Cancel</button><button type="submit" name="delete_product" style="padding: 10px 20px; background: #dc2626; color: white; border: none; border-radius: 8px; cursor: pointer; font-weight: bold;">Yes, Delete</button></div>
        </form>
    </dialog>

    <dialog id="importModal">
        <h2 style="margin-top:0;">Import Products (CSV)</h2>
        <p style="font-size: 13px; color: #555; margin-bottom: 15px;">Upload a CSV to bulk-add or update. Required columns: <code>product_id, name, description, sku, unit_price, stock_quantity, reorder_level, status</code>.</p>
        <form action="/php-web/public/products/import-csv" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="file" name="csv_file" accept=".csv" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:8px; margin-bottom:20px;">
            <div style="display: flex; justify-content: flex-end; gap: 10px;"><button type="button" onclick="document.getElementById('importModal').close()" style="padding: 10px 20px; background: #eee; border: none; border-radius: 8px; font-weight: bold; cursor: pointer;">Cancel</button><button type="submit" name="import_csv" style="padding: 10px 20px; background: #333; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer;">Upload CSV</button></div>
        </form>
    </dialog>
    <?php unset($_SESSION['highlight_products']); ?>

    <script>
        function closePops() { document.querySelectorAll('.pop.show').forEach(p => p.classList.remove('show')); }
        function togglePop(event, id) {
            event.stopPropagation();
            const prof = document.getElementById('profileDropdown');
            if (prof) prof.classList.remove('show');
            const notif = document.getElementById('notifDropdown');
            if (notif) notif.classList.remove('show');
            
            const pop = document.getElementById(id);
            if (!pop) return;
            const wasOpen = pop.classList.contains('show');
            document.querySelectorAll('.pop').forEach(p => p.classList.remove('show'));
            if (!wasOpen) pop.classList.add('show');
        }
        document.addEventListener('click', function(event) { if (!event.target.closest('.menu-wrap')) closePops(); });
        let activeFilter = 'all';
        function applyTableFilters() {
            const q = document.getElementById('productSearch').value.trim().toLowerCase(); const rows = document.querySelectorAll('#productsTable tbody tr[data-status]'); let visible = 0;
            rows.forEach(tr => { const matchSearch = !q || tr.dataset.search.includes(q); const matchStatus = activeFilter === 'all' || tr.dataset.status === activeFilter; const show = matchSearch && matchStatus; tr.style.display = show ? '' : 'none'; if (show) visible++; });
            const noMatch = document.getElementById('noMatchRow'); if (noMatch) noMatch.style.display = (rows.length && !visible) ? '' : 'none';
        }
        document.getElementById('productSearch').addEventListener('input', applyTableFilters);
        document.querySelectorAll('#filterPop [data-filter]').forEach(btn => { btn.addEventListener('click', function() { activeFilter = this.dataset.filter; document.querySelectorAll('#filterPop [data-filter]').forEach(b => b.classList.remove('active')); this.classList.add('active'); applyTableFilters(); closePops(); }); });
        const productImageInput = document.getElementById('form_image');
        const productImagePreview = document.getElementById('form_image_preview');
        function setProductImagePreview(src) {
            if (src) { productImagePreview.src = src; productImagePreview.style.display = 'block'; }
            else { productImagePreview.removeAttribute('src'); productImagePreview.style.display = 'none'; }
        }
        if (productImageInput) {
            productImageInput.addEventListener('change', function (event) {
                const file = event.target.files && event.target.files[0];
                if (!file) return;
                const reader = new FileReader();
                reader.onload = function (e) { setProductImagePreview(e.target.result); };
                reader.readAsDataURL(file);
            });
        }
        function openProductModal(product = null) {
            const modal = document.getElementById('productModal');
            if (productImageInput) productImageInput.value = '';
            if (product) {
                document.getElementById('modalTitle').textContent = 'Edit Product'; document.getElementById('form_id').value = product.product_id; document.getElementById('form_name').value = product.name; document.getElementById('form_description').value = product.description || ''; document.getElementById('form_price').value = product.unit_price; document.getElementById('form_reorder').value = product.reorder_level; document.getElementById('form_stock').value = product.stock_quantity;
                setProductImagePreview(product.image || '');
            } else {
                document.getElementById('modalTitle').textContent = 'Add Product'; document.getElementById('form_id').value = ''; document.getElementById('form_name').value = ''; document.getElementById('form_description').value = ''; document.getElementById('form_price').value = ''; document.getElementById('form_reorder').value = ''; document.getElementById('form_stock').value = '';
                setProductImagePreview('');
            }
            modal.showModal();
        }
        function closeProductModal() { document.getElementById('productModal').close(); }
        function openDeleteModal(id, name) { document.getElementById('delete_product_id').value = id; document.getElementById('deleteProductName').textContent = name; document.getElementById('deleteModal').showModal(); }
        function closeDeleteModal() { document.getElementById('deleteModal').close(); }
        function toggleProfileMenu(event) {
            event.stopPropagation();
            const notif = document.getElementById('notifDropdown');
            if (notif) notif.classList.remove('show');
            document.querySelectorAll('.pop').forEach(p => p.classList.remove('show'));
            const prof = document.getElementById('profileDropdown');
            if (prof) prof.classList.toggle('show');
        }
        document.addEventListener('click', function(event) { const menu = document.getElementById('profileMenu'); if (menu && !menu.contains(event.target)) document.getElementById('profileDropdown').classList.remove('show'); });
        function toggleNotifications(event) {
            event.stopPropagation();
            const prof = document.getElementById('profileDropdown');
            if (prof) prof.classList.remove('show');
            document.querySelectorAll('.pop').forEach(p => p.classList.remove('show'));
            const notif = document.getElementById('notifDropdown');
            if (notif) notif.classList.toggle('show');
        }
        document.addEventListener('click', function(event) { const container = document.getElementById('notifContainer'); const dropdown = document.getElementById('notifDropdown'); if (container && !container.contains(event.target)) { if(dropdown) dropdown.classList.remove('show'); } });
        let lastNotifCount = 0;
        function playBeep() { try { let context = new (window.AudioContext || window.webkitAudioContext)(); let osc = context.createOscillator(); osc.type = 'sine'; osc.frequency.value = 800; osc.connect(context.destination); osc.start(); osc.stop(context.currentTime + 0.15); } catch (e) {} }
        function checkNotifications() {
            fetch('/php-web/public/notifications', { credentials: 'same-origin' }).then(response => response.json()).then(data => {
                const badge = document.getElementById('notif-badge'); const list = document.getElementById('notifList');
                if (badge && list) {
                    let readIds = JSON.parse(localStorage.getItem('readNotifIds') || '[]'); let unreadCount = 0;
                    data.orders.forEach(item => { const itemId = item.type === 'order' ? 'order-' + item.order_id : 'log-' + item.log_id; if (!readIds.includes(itemId)) unreadCount++; });
                    if (unreadCount > 0) { badge.style.display = 'flex'; badge.textContent = unreadCount; if (unreadCount > lastNotifCount) playBeep(); } else { badge.style.display = 'none'; }
                    lastNotifCount = unreadCount; list.innerHTML = '';
                    data.orders.forEach(item => {
                        const date = new Date(item.type === 'order' ? item.order_date : item.timestamp); const timeAgo = date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
                        const itemId = item.type === 'order' ? 'order-' + item.order_id : 'log-' + item.log_id; const isRead = readIds.includes(itemId); const readStyle = isRead ? 'opacity: 0.6;' : '';
                        if (item.type === 'order') { list.innerHTML += `<a href="/php-web/public/orders/view?id=${item.order_id}" class="notif-item" style="${readStyle}" data-notif-id="${itemId}" onclick="markAsRead('${itemId}')"><div class="notif-icon">#${item.order_id}</div><div class="notif-content"><p><strong>${item.retailer_name}</strong> placed a new order.</p><span class="notif-time">${timeAgo} &middot; &#8369;${Number(item.total_amount).toFixed(2)}</span></div></a>`; }
                        else { list.innerHTML += `<a href="/php-web/public/drivers?search=${encodeURIComponent(item.driver_name)}" class="notif-item" style="${readStyle}" data-notif-id="${itemId}" onclick="markAsRead('${itemId}')"><div class="notif-icon" style="background: #15803d; border-radius: 50%;"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg></div><div class="notif-content"><p>${item.action}</p><span class="notif-time">${timeAgo} &middot; Click to view driver</span></div></a>`; }
                    });
                }
            }).catch(err => console.error('Error fetching notifications:', err));
        }
        function markAsRead(itemId) { let readIds = JSON.parse(localStorage.getItem('readNotifIds') || '[]'); if (!readIds.includes(itemId)) { readIds.push(itemId); localStorage.setItem('readNotifIds', JSON.stringify(readIds)); } }
        checkNotifications(); setInterval(checkNotifications, 15000);
        if (sessionStorage.getItem('scrollPos')) document.documentElement.style.visibility = 'hidden';
        window.addEventListener('load', function() { const savedPosition = sessionStorage.getItem('scrollPos'); if (savedPosition) { window.scrollTo(0, parseInt(savedPosition)); document.documentElement.style.visibility = 'visible'; sessionStorage.removeItem('scrollPos'); } });
        document.addEventListener('mousedown', function(event) { if (event.target.closest('th a') || event.target.closest('.pagination a') || event.target.closest('#sortPop a') || event.target.closest('button[type="submit"]')) { sessionStorage.setItem('scrollPos', window.scrollY); } });
            
        // Close all when clicking outside
        document.addEventListener('click', function(event) {
            const menu = document.getElementById('profileMenu');
            if (menu && !menu.contains(event.target)) {
                const prof = document.getElementById('profileDropdown');
                if (prof) prof.classList.remove('show');
            }
            const c = document.getElementById('notifContainer');
            if (c && !c.contains(event.target)) {
                const d = document.getElementById('notifDropdown');
                if (d) d.classList.remove('show');
            }
            if (!event.target.closest('.menu-wrap')) {
                document.querySelectorAll('.pop').forEach(p => p.classList.remove('show'));
            }
        });
    </script>
</body>
</html>








