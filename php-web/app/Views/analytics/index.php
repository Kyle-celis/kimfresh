<?php /* Analytics view - vars from AnalyticsController::index() */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KimFresh - Analytics</title>
    <link rel="stylesheet" href="/php-web/public/css/theme.css">
    <link rel="stylesheet" href="/php-web/public/css/dashboard.css">
    <link rel="stylesheet" href="/php-web/public/css/responsive.css">
    
    <style>
        :root { --primary: #C34200; --primary-dark: #9a3400; }
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-bottom: 24px; margin-top: 20px; }
        .stat-card { background: white; padding: 20px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); border-left: 5px solid #C34200; }
        .stat-card.green { border-left-color: #15803d; }
        .stat-card.blue { border-left-color: #2563eb; }
        .stat-card p { margin: 0; color: #666; font-size: 13px; font-weight: 700; }
        .stat-card h2 { margin: 5px 0 0; font-size: 28px; color: #333; }

        /* Filter Dropdown Style */
        .filter-select {
            appearance: none; -webkit-appearance: none; padding: 9px 38px 9px 18px; border-radius: 8px;
            border: 1px solid var(--primary); font-weight: 800; font-size: 14px; color: var(--primary);
            background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%23C34200' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") no-repeat right 14px center;
            cursor: pointer; outline: none; font-family: inherit;
        }

        /* ---------- Sidebar (matches Figma) ---------- */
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

        .table-section { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); margin-bottom: 24px; }
        .table-section h3 { margin-top: 0; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 12px; font-size: 13px; color: #666; border-bottom: 1px solid #eee; background: #f8f9fa; }
        td { padding: 12px; border-bottom: 1px solid #f5f5f5; font-size: 13px; }

        .profile-menu { position: relative; }
        .profile-trigger { display: flex; align-items: center; gap: 10px; background: transparent; border: none; cursor: pointer; padding: 8px; border-radius: 10px; transition: 0.2s; }
        .profile-trigger:hover { background: var(--primary-soft); }
        .profile-dropdown { position: absolute; top: 100%; right: 0; background: white; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); width: 200px; padding: 8px; display: none; z-index: 999; border: 1px solid #eee; }
        .profile-dropdown.show { display: block; }
        .dropdown-account { padding: 12px; border-bottom: 1px solid #eee; margin-bottom: 8px; }
        .dropdown-account strong { display: block; font-size: 14px; color: #333; }
        .dropdown-account span { font-size: 12px; color: #777; }
        .dropdown-item { display: flex; align-items: center; gap: 10px; padding: 10px 12px; text-decoration: none; color: #333; font-size: 13px; font-weight: 600; border-radius: 8px; transition: 0.2s; }
        .dropdown-item:hover { background: #fdf0e6; color: #C34200; }

        /* =========================================
           NOTIFICATION DROPDOWN (LIGHT THEME)
           ========================================= */
        .notification-container { position: relative; margin-right: 15px; }
        
        .notification-bell { position: relative; display: flex; align-items: center; justify-content: center; width: 48px; height: 48px; border-radius: 50%; background: var(--primary); cursor: pointer; }
        .notification-bell:hover { background: #f0f0f0; }
        
        .notif-badge { position: absolute; top: -6px; right: -8px; background: #dc2626; color: #fff; font-size: 11px; font-weight: 800; min-width: 20px; height: 20px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 2px solid #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }

        .notif-dropdown {
            position: absolute; top: 55px; right: 0; width: 320px;
            background: white; border-radius: 12px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.15); border: 1px solid #eee;
            display: none; z-index: 1000; color: #333; overflow: hidden;
        }
        .notif-dropdown.show { display: block; }
        
        .notif-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 15px; border-bottom: 1px solid #eee;
        }
        .notif-header h3 { margin: 0; font-size: 16px; font-weight: 800; color: #333; }
        .notif-mark-read { color: #C34200; text-decoration: none; font-size: 13px; font-weight: 600; }
        .notif-mark-read:hover { text-decoration: underline; }

        .notif-list { max-height: 350px; overflow-y: auto; }
        
        .notif-item {
            display: flex; gap: 12px; padding: 12px 15px;
            border-bottom: 1px solid #f5f5f5; text-decoration: none; color: #333;
            transition: background 0.2s;
        }
        .notif-item:hover { background: #fdf0e6; }
        
        .notif-icon {
            width: 45px; height: 45px; border-radius: 50%;
            background: #C34200; color: white; 
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; font-weight: bold; font-size: 16px;
        }
        
        .notif-content { flex: 1; display: flex; flex-direction: column; justify-content: center; }
        .notif-content p { margin: 0 0 4px 0; font-size: 13px; line-height: 1.3; color: #444; }
        .notif-content strong { font-weight: 800; color: #333; }
        .notif-time { color: #888; font-size: 11px; font-weight: 600; }
        
        .notif-empty { padding: 20px; text-align: center; color: #888; font-size: 13px; }
    
        /* ---------- Sidebar typography (same on all pages) ---------- */
        .sidebar, .sidebar * { font-family: 'Nunito Sans', sans-serif !important; }
        .sidebar .sidebar-brand .logo { width: 120px !important; max-width: 100% !important; height: auto !important; }
        .sidebar .sidebar-brand p { font-size: 13px !important; font-weight: 600 !important; color: #fff !important; opacity: .95 !important; }
        .sidebar .menu a { font-size: 17px !important; font-weight: 800 !important; }
    .pop.show { display: block !important; }
.menu-wrap { position: relative; display: inline-block; }
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/php-web/public/css/app-shell.css?v=1">
        <style>
        .menu-wrap { position: relative; display: inline-block; }
        .pill-btn.solid { height: 42px; padding: 0 16px; font-size: 18px; font-weight: 900; letter-spacing: 1px; min-width: 42px; justify-content: center; background: #C34200; color: #fff; border: 1px solid #C34200; border-radius: 999px; cursor: pointer; display: inline-flex; align-items: center; }
        .pop { position: absolute; top: 46px; right: 0; min-width: 190px; background: #fff; border: 1px solid #eee; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); padding: 8px; display: none; z-index: 999; }
        .pop.show { display: block; }
        .pop a { display: block; width: 100%; text-align: left; padding: 9px 12px; font-size: 13px; font-weight: 600; color: #333; text-decoration: none; border-radius: 8px; }
        .pop a:hover { background: #fdf0e6; color: #C34200; }
        .pop.show { display: block !important; }
.menu-wrap { position: relative; display: inline-block; }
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
                <a href="/php-web/public/orders" >
                    <svg viewBox="0 0 24 24"><path d="M12 2 2 7l10 5 10-5-10-5zm-8.5 8.2L2 11l10 5 10-5-1.5-.8L12 14 3.5 10.2zm0 4L2 15l10 5 10-5-1.5-.8L12 18l-8.5-3.8z"/></svg>
                    Orders
                </a>
                <a href="/php-web/public/drivers">
                    <svg viewBox="0 0 24 24"><path d="M12 2a4 4 0 0 1 4 4v1h1a2 2 0 0 1 2 2v3a7 7 0 0 1-14 0V9a2 2 0 0 1 2-2h1V6a4 4 0 0 1 4-4zM5 20h14v2H5v-2z"/></svg>
                    Drivers
                </a>
                
                <!-- ADDED ANALYTICS LINK -->
                <a href="/php-web/public/analytics" class="active">
                    <svg viewBox="0 0 24 24"><path d="M3 3v18h18V3H3zm16 16H5V5h14v14zM7 16h2V9H7v7zm4 0h2V7h-2v9zm4 0h2v-4h-2v4z"/></svg>
                    Analytics
                </a>
            </nav>
        </aside>

        <div class="main-area">
            <header class="top-header">
                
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
                            <strong><?php echo htmlspecialchars($_SESSION['admin_name']); ?></strong>
                            <span><?php echo htmlspecialchars($_SESSION['admin_email'] ?? 'admin@kimfresh.com'); ?></span>
                        </div>
                        <a href="/php-web/public/settings" class="dropdown-item">Settings</a>
                        <a href="/php-web/public/logs" class="dropdown-item">Activity Logs</a>
                        <form method="POST" action="/php-web/public/logout" style="margin:0;"><?= csrf_field() ?><button type="submit" class="dropdown-item" style="color:#C34200;background:none;border:0;cursor:pointer;width:100%;text-align:left;">Logout</button></form>
                    </div>
                </div>
            </header>

            <main class="main-content">
<?php
/* Analytics dashboard body — every value comes from Analytics::getDashboard(). */
$fmtInt = fn($v) => number_format((int)$v);
$fmtNum = function ($v, $d = 1) {
    return $v === null ? '<span class="na">n/a</span>' : number_format((float)$v, $d);
};
$delta = function ($key, $lowerIsBetter = false) use ($deltas) {
    if (!isset($deltas[$key])) {
        return '<span class="kpi-delta flat">no comparison</span>';
    }
    $d    = $deltas[$key];
    $cur  = $d['current'];
    $prev = $d['previous'];

    // A percentage against zero is meaningless, so fall back to the raw change.
    if ($d['pct'] === null) {
        $diff = $d['diff'];
        if ($diff === null) return '<span class="kpi-delta flat">no comparison</span>';
        if (abs($diff) < 0.05) return '<span class="kpi-delta flat">no change vs previous</span>';
        $good = $lowerIsBetter ? $diff < 0 : $diff > 0;
        $arrow = $diff > 0 ? '▲' : '▼';
        return '<span class="kpi-delta ' . ($good ? 'up' : 'down') . '">' . $arrow . ' '
             . ($key === 'earnings' ? '₱' . number_format(abs($diff), 2) : number_format(abs($diff), 1))
             . ' vs previous</span>';
    }

    $pct   = (float)$d['pct'];
    $good  = $lowerIsBetter ? $pct < 0 : $pct > 0;
    $cls   = abs($pct) < 0.05 ? 'flat' : ($good ? 'up' : 'down');
    $arrow = $pct > 0 ? '▲' : ($pct < 0 ? '▼' : '•');
    return '<span class="kpi-delta ' . $cls . '">' . $arrow . ' ' . number_format(abs($pct), 1) . '% vs previous</span>';
};
$exportQs = 'filter=' . urlencode($filter)
    . ($range['from'] !== '' ? '&from=' . urlencode($range['from']) . '&to=' . urlencode($range['to']) : '');
$j = fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

// Chart labels: keep them short and readable.
$coldLabels = array_map(function ($l) use ($cold) {
    return $cold['bucket'] === 'hour' ? date('M j, H:00', strtotime($l)) : date('M j', strtotime($l));
}, $cold['trend']['labels']);
$orderLabels = array_map(fn($d) => date('M j', strtotime($d)), $delivery['trend']['labels']);
?>

<style>
    .range-form { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; justify-content: flex-end; }
    .date-input { padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; font-family: inherit; font-size: 13px; font-weight: 700; color: #444; }
    .custom-range { display: flex; gap: 8px; align-items: center; }
    .btn-apply { background: #C34200; color: #fff; border: none; border-radius: 8px; padding: 10px 18px; font-weight: 800; font-size: 13px; cursor: pointer; font-family: inherit; }
    .btn-apply:hover { background: #9a3400; }
    .range-note { background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; padding: 12px 16px; border-radius: 10px; font-size: 13px; font-weight: 700; margin-bottom: 18px; }

    .kpi-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 15px; margin-bottom: 26px; }
    .kpi-card { background: #fff; border-radius: 12px; padding: 18px 20px; box-shadow: 0 4px 12px rgba(0,0,0,.05); border-left: 5px solid #C34200; }
    .kpi-card.green { border-left-color: #15803d; }
    .kpi-card.blue { border-left-color: #1d4ed8; }
    .kpi-card.amber { border-left-color: #f59e0b; }
    .kpi-card.red { border-left-color: #dc2626; }
    .kpi-label { margin: 0; color: #666; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .03em; }
    .kpi-value { margin: 6px 0 0; font-size: 26px; color: #222; font-weight: 800; }
    .kpi-sub { margin: 6px 0 0; font-size: 12px; color: #888; font-weight: 700; }
    .kpi-delta { display: inline-block; font-size: 11px; font-weight: 800; margin-top: 8px; padding: 3px 8px; border-radius: 999px; }
    .kpi-delta.up { background: #e8f5ec; color: #15803d; }
    .kpi-delta.down { background: #fdeaea; color: #b91c1c; }
    .kpi-delta.flat { background: #f2f2f2; color: #666; }

    .section { margin-bottom: 28px; }
    .section-head { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
    .section-head h2 { margin: 0; font-size: 20px; color: #222; font-weight: 800; }
    .section-head p { margin: 3px 0 0; font-size: 13px; color: #888; font-weight: 600; }
    .panel { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,.05); margin-bottom: 18px; }

    .mini-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 14px; }
    .mini { background: #fafafa; border-radius: 10px; padding: 14px; }
    .mini span { display: block; font-size: 11px; font-weight: 800; color: #888; text-transform: uppercase; letter-spacing: .03em; }
    .mini strong { display: block; font-size: 19px; color: #222; margin-top: 4px; font-weight: 800; }

    .chart-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; }
    .chart-card { background: #fafafa; border-radius: 12px; padding: 14px 16px 8px; }
    .chart-card h4 { margin: 0 0 10px; font-size: 13px; font-weight: 800; color: #444; }
    .chart-box { position: relative; height: 250px; }
    .chart-box.tall { height: 300px; }

    .empty { padding: 26px; text-align: center; color: #999; font-size: 13px; font-weight: 700; border: 1px dashed #e5e5e5; border-radius: 12px; background: #fff; }

    .insight { display: flex; gap: 12px; padding: 14px 16px; border-radius: 10px; border-left: 5px solid #C34200; background: #fff; margin-bottom: 10px; box-shadow: 0 2px 8px rgba(0,0,0,.04); }
    .insight strong { display: block; font-size: 14px; color: #222; }
    .insight p { margin: 3px 0 0; font-size: 13px; color: #555; line-height: 1.45; }
    .insight.ok { border-left-color: #15803d; }
    .insight.info { border-left-color: #1d4ed8; }
    .insight.warning { border-left-color: #f59e0b; }
    .insight.critical { border-left-color: #dc2626; }

    .tag { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 800; }
    .tag.green { background: #e8f5ec; color: #15803d; }
    .tag.red { background: #fdeaea; color: #b91c1c; }
    .tag.amber { background: #fef3c7; color: #92400e; }
    .tag.blue { background: #e6effc; color: #1d4ed8; }
    .tag.gray { background: #f1f1f1; color: #666; }
    .na { color: #aaa; font-weight: 700; }
    .notes { font-size: 12px; color: #777; line-height: 1.6; margin: 0; padding-left: 18px; }
    .notes li { margin-bottom: 6px; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th { text-align: left; padding: 11px 12px; font-size: 12px; color: #666; background: #f8f9fa; border-bottom: 1px solid #eee; text-transform: uppercase; letter-spacing: .03em; }
    table.data td { padding: 11px 12px; border-bottom: 1px solid #f5f5f5; font-size: 13px; color: #333; }
    table.data tr:last-child td { border-bottom: none; }

    @media (max-width: 1200px) { .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 640px)  { .kpi-grid { grid-template-columns: 1fr; } .range-form { justify-content: flex-start; } }
</style>

<!-- ================= PAGE HEADER ================= -->
<div class="page-head" style="display:flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; gap: 12px; flex-wrap: wrap;">
    <div>
        <p class="overview-label" style="margin:0 0 2px; color:#C34200; font-weight:800; font-size:18px;">Reports</p>
        <h1 style="margin:0;">Analytics</h1>
        <p style="margin-top:5px;">Showing <strong><?= htmlspecialchars($range['label']) ?></strong> &middot; every figure below uses this period.</p>
    </div>

    <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
        <form method="get" action="/php-web/public/analytics" class="range-form" id="analyticsFilterForm">
            <select class="filter-select" name="filter" id="analyticsFilter" onchange="onRangeChange()">
                <option value="today"      <?= $filter === 'today'      ? 'selected' : '' ?>>Today</option>
                <option value="week"       <?= $filter === 'week'       ? 'selected' : '' ?>>This week</option>
                <option value="7d"         <?= $filter === '7d'         ? 'selected' : '' ?>>Last 7 days</option>
                <option value="30d"        <?= $filter === '30d'        ? 'selected' : '' ?>>Last 30 days</option>
                <option value="month"      <?= $filter === 'month'      ? 'selected' : '' ?>>This month</option>
                <option value="last_month" <?= $filter === 'last_month' ? 'selected' : '' ?>>Last month</option>
                <option value="year"       <?= $filter === 'year'       ? 'selected' : '' ?>>This year</option>
                <option value="all"        <?= $filter === 'all'        ? 'selected' : '' ?>>All time</option>
                <option value="custom"     <?= $filter === 'custom'     ? 'selected' : '' ?>>Custom range</option>
            </select>
            <span class="custom-range" id="customRange" style="<?= $filter === 'custom' ? '' : 'display:none;' ?>">
                <input class="date-input" type="date" name="from" value="<?= htmlspecialchars($range['from']) ?>" aria-label="From date">
                <input class="date-input" type="date" name="to" value="<?= htmlspecialchars($range['to']) ?>" aria-label="To date">
                <button class="btn-apply" type="submit">Apply</button>
            </span>
        </form>

        <div class="menu-wrap">
            <button type="button" class="pill-btn solid" onclick="togglePop(event, 'exportPopAnalytics')" title="Export">&#8942;</button>
            <div class="pop" id="exportPopAnalytics">
                <a href="/php-web/public/analytics/export_pdf?<?= htmlspecialchars($exportQs) ?>">Export PDF</a>
                <a href="/php-web/public/analytics/export_csv?<?= htmlspecialchars($exportQs) ?>">Export CSV</a>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($range['notice'])): ?>
    <div class="range-note"><?= htmlspecialchars($range['notice']) ?></div>
<?php endif; ?>

<!-- ================= KPI OVERVIEW ================= -->
<div class="section">
    <div class="kpi-grid">
        <div class="kpi-card green">
            <p class="kpi-label">Estimated Earnings</p>
            <p class="kpi-value">₱<?= number_format($kpi['earnings'], 2) ?></p>
            <p class="kpi-sub">Delivered order value</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Total Orders</p>
            <p class="kpi-value"><?= $fmtInt($kpi['total_orders']) ?></p>
            <?= $delta('total_orders') ?>
        </div>
        <div class="kpi-card green">
            <p class="kpi-label">Completed Deliveries</p>
            <p class="kpi-value"><?= $fmtInt($kpi['delivered']) ?></p>
            <?= $delta('delivered') ?>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Active Drivers</p>
            <p class="kpi-value"><?= $fmtInt($kpi['active_drivers']) ?></p>
            <p class="kpi-sub">of <?= $fmtInt($kpi['total_drivers']) ?> registered &middot; available or on delivery</p>
        </div>
        <div class="kpi-card amber">
            <p class="kpi-label">Readings Above <?= $cold['threshold'] ?> °C</p>
            <p class="kpi-value"><?= $fmtInt($cold['above_threshold']) ?></p>
            <?= $delta('violations', true) ?>
        </div>
        <div class="kpi-card <?= $cold['max'] !== null && $cold['max'] > $cold['threshold'] ? 'red' : 'green' ?>">
            <p class="kpi-label">Average Temperature</p>
            <p class="kpi-value"><?= $cold['avg'] === null ? '<span class="na">n/a</span>' : $cold['avg'] . ' °C' ?></p>
            <p class="kpi-sub"><?= $fmtInt($cold['valid']) ?> valid readings</p>
        </div>
    </div>
</div>

<!-- ================= BEST SELLERS ================= -->
<div class="section">
    <div class="section-head">
        <div>
            <h2>Top 5 Best-Selling Products</h2>
            <p>Ranked by units sold on delivered orders in this period.</p>
        </div>
    </div>
    <div class="panel" style="overflow-x:auto;">
        <?php if (empty($top_products)): ?>
            <div class="empty">No delivered orders in this period, so there is nothing to rank.</div>
        <?php else: ?>
            <table class="data">
                <thead><tr><th>Rank</th><th>Product</th><th>Units sold</th><th>Revenue</th></tr></thead>
                <tbody>
                    <?php $rank = 1; foreach ($top_products as $tp): ?>
                        <tr>
                            <td style="font-weight:800;">#<?= $rank++ ?></td>
                            <td><?= htmlspecialchars($tp['name']) ?></td>
                            <td><?= $fmtInt($tp['total_sold']) ?></td>
                            <td>₱<?= number_format((float)$tp['total_revenue'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- ================= OPERATIONAL INSIGHTS ================= -->
<div class="section">
    <div class="section-head">
        <div>
            <h2>Operational Insights</h2>
            <p>Generated from the figures on this page for the selected period.</p>
        </div>
    </div>
    <?php foreach ($insights as $insight): ?>
        <div class="insight <?= htmlspecialchars($insight['level']) ?>">
            <div>
                <strong><?= htmlspecialchars($insight['title']) ?></strong>
                <p><?= htmlspecialchars($insight['detail']) ?></p>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- ================= COLD CHAIN ================= -->
<div class="section">
    <div class="section-head">
        <div>
            <h2>Cold-Chain Performance</h2>
            <p>Limit: <?= $cold['threshold'] ?> °C. Readings outside <?= -40 ?>–60 °C are excluded as invalid.</p>
        </div>
    </div>

    <div class="panel">
        <div class="mini-grid" style="margin-bottom:18px;">
            <div class="mini"><span>Avg temp</span><strong><?= $fmtNum($cold['avg'], 2) ?><?= $cold['avg'] !== null ? ' °C' : '' ?></strong></div>
            <div class="mini"><span>Min temp</span><strong><?= $fmtNum($cold['min'], 2) ?><?= $cold['min'] !== null ? ' °C' : '' ?></strong></div>
            <div class="mini"><span>Max temp</span><strong><?= $fmtNum($cold['max'], 2) ?><?= $cold['max'] !== null ? ' °C' : '' ?></strong></div>
            <div class="mini"><span>Avg humidity</span><strong><?= $fmtNum($cold['humidity']['avg']) ?><?= $cold['humidity']['avg'] !== null ? ' %' : '' ?></strong></div>
            <div class="mini"><span>Valid readings</span><strong><?= $fmtInt($cold['valid']) ?></strong></div>
            <div class="mini"><span>Violation events</span><strong><?= $fmtInt($cold['events']['count']) ?></strong></div>
            <div class="mini"><span>Hardware alerts</span><strong><?= $fmtInt($cold['device_alerts']) ?></strong></div>
            <div class="mini"><span>Excluded readings</span><strong><?= $fmtInt($cold['invalid']) ?></strong></div>
        </div>

        <?php if ($cold['valid'] === 0): ?>
            <div class="empty">No valid sensor readings in this period, so the temperature charts cannot be calculated.</div>
        <?php else: ?>
            <div class="chart-grid">
                <div class="chart-card" style="grid-column: 1 / -1;">
                    <h4>Temperature trend (average and peak per <?= $cold['bucket'] === 'hour' ? 'hour' : 'day' ?>) — limit <?= $cold['threshold'] ?> °C</h4>
                    <div class="chart-box tall"><canvas id="tempTrendChart"></canvas></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ================= DELIVERY PERFORMANCE ================= -->
<div class="section">
    <div class="section-head">
        <div>
            <h2>Delivery Performance</h2>
            <p>Completion is taken from the order status, not from the presence of a delivery record.</p>
        </div>
    </div>

    <div class="panel">
        <div class="mini-grid" style="margin-bottom:18px;">
            <div class="mini"><span>Total orders</span><strong><?= $fmtInt($delivery['total']) ?></strong></div>
            <div class="mini"><span>Completed</span><strong><?= $fmtInt($delivery['completed']) ?></strong></div>
            <div class="mini"><span>Pending</span><strong><?= $fmtInt($delivery['pending']) ?></strong></div>
            <div class="mini"><span>Waiting for pickup</span><strong><?= $fmtInt($delivery['waiting']) ?></strong></div>
            <div class="mini"><span>In transit</span><strong><?= $fmtInt($delivery['in_transit']) ?></strong></div>
            <div class="mini"><span>Rejected</span><strong><?= $fmtInt($delivery['rejected']) ?></strong></div>
            <div class="mini"><span>Cancelled</span><strong><?= $fmtInt($delivery['cancelled']) ?></strong></div>
            <div class="mini">
                <span>Avg duration</span>
                <strong>
                    <?php if ($delivery['duration']['avg_minutes'] === null): ?>
                        <span class="na">n/a</span>
                    <?php else: ?>
                        <?= (int)round($delivery['duration']['avg_minutes']) ?> min
                    <?php endif; ?>
                </strong>
            </div>
        </div>
        <?php if ($delivery['duration']['records'] === 0): ?>
            <p style="margin:0 0 18px; font-size:12px; color:#8a6d3b; background:#fff8e6; border:1px solid #f5e0a3; padding:10px 14px; border-radius:10px; font-weight:700;">
                Average delivery duration is unavailable: no delivery in the database has both a pickup and a delivery timestamp.
            </p>
        <?php else: ?>
            <p class="kpi-sub" style="margin:0 0 18px;">Average duration is based on <?= $fmtInt($delivery['duration']['records']) ?> delivery record(s) that have both a pickup and a delivery timestamp.</p>
        <?php endif; ?>

        <?php if ($delivery['total'] === 0): ?>
            <div class="empty">No orders were placed in this period.</div>
        <?php else: ?>
            <div class="chart-grid">
                <div class="chart-card">
                    <h4>Orders by status</h4>
                    <div class="chart-box"><canvas id="deliveryStatusChart"></canvas></div>
                </div>
                <div class="chart-card">
                    <h4>Order outcomes over time</h4>
                    <div class="chart-box"><canvas id="orderTrendChart"></canvas></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ================= DRIVER PERFORMANCE ================= -->
<div class="section">
    <div class="section-head">
        <div>
            <h2>Driver Performance</h2>
            <p>Completed and rejected come from order status; a driver with no activity is still listed.</p>
        </div>
    </div>

    <div class="panel" style="overflow-x:auto;">
        <?php if (empty($drivers['rows'])): ?>
            <div class="empty">No drivers are registered yet.</div>
        <?php else: ?>
            <table class="data">
                <thead>
                    <tr>
                        <th>Driver</th>
                        <th>Status</th>
                        <th>Assigned</th>
                        <th>Completed</th>
                        <th>Rejected</th>
                        <th>Last delivery</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($drivers['rows'] as $d): ?>
                        <tr>
                            <td>
                                <a href="/php-web/public/analytics/driver?driver_id=<?= (int)$d['driver_id'] ?>" style="color:#C34200; font-weight:800; text-decoration:none;">
                                    <?= htmlspecialchars($d['name']) ?>
                                </a>
                            </td>
                            <td>
                                <?php $st = $d['status']; ?>
                                <span class="tag <?= $st === 'available' ? 'green' : ($st === 'on_delivery' ? 'blue' : 'gray') ?>">
                                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $st))) ?>
                                </span>
                            </td>
                            <td><?= $fmtInt($d['assigned']) ?></td>
                            <td><?= $fmtInt($d['completed']) ?></td>
                            <td><?= $fmtInt($d['rejected']) ?></td>
                            <td><?= $d['last_delivery'] ? date('M j, Y', strtotime($d['last_delivery'])) : '<span class="na">none</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- ================= PRODUCTS ================= -->
<div class="section">
    <div class="section-head">
        <div>
            <h2>Products</h2>
            <p>Current stock state. The schema stores no stock history, so these figures are not date-filtered.</p>
        </div>
    </div>

    <div class="panel">
        <div class="mini-grid" style="margin-bottom:18px;">
            <div class="mini"><span>Products</span><strong><?= $fmtInt($products['total']) ?></strong></div>
            <div class="mini"><span>Available</span><strong><?= $fmtInt($products['available']) ?></strong></div>
            <div class="mini"><span>Low stock</span><strong><?= $fmtInt($products['low_stock']) ?></strong></div>
            <div class="mini"><span>Out of stock</span><strong><?= $fmtInt($products['out_of_stock']) ?></strong></div>
        </div>

        <div class="chart-grid">
            <div class="chart-card">
                <h4>Products by status</h4>
                <?php if (empty($products['by_status'])): ?>
                    <div class="empty">No products recorded.</div>
                <?php else: ?>
                    <div class="chart-box"><canvas id="productStatusChart"></canvas></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ================= DATA NOTES ================= -->
<div class="section">
    <div class="section-head">
        <div>
            <h2>Data Notes &amp; Limitations</h2>
            <p>What this dashboard can and cannot measure with the current schema.</p>
        </div>
    </div>
    <div class="panel">
        <ul class="notes">
            <?php foreach ($limitations as $note): ?>
                <li><?= htmlspecialchars($note) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    function onRangeChange() {
        var select = document.getElementById('analyticsFilter');
        var wrap   = document.getElementById('customRange');
        if (select.value === 'custom') {
            wrap.style.display = 'flex';
            return;
        }
        document.getElementById('analyticsFilterForm').submit();
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof Chart === 'undefined') return;

        Chart.defaults.font.family = "'Nunito Sans', sans-serif";
        Chart.defaults.font.size = 11;
        Chart.defaults.color = '#666';

        const PRIMARY = '#C34200';
        const GREEN   = '#15803d';
        const BLUE    = '#1d4ed8';
        const AMBER   = '#f59e0b';
        const RED     = '#dc2626';
        const GRID    = 'rgba(0,0,0,0.06)';

        const noLegend = { legend: { display: false } };
        const moneyTick = v => '₱' + Number(v).toLocaleString();

        <?php if ($cold['valid'] > 0): ?>
        // ---- Temperature trend with the warning limit drawn as a flat line ----
        new Chart(document.getElementById('tempTrendChart'), {
            type: 'line',
            data: {
                labels: <?= $j($coldLabels) ?>,
                datasets: [
                    {
                        label: 'Average temp (°C)',
                        data: <?= $j($cold['trend']['temps']) ?>,
                        borderColor: BLUE,
                        backgroundColor: 'rgba(29,78,216,0.10)',
                        borderWidth: 2.5,
                        tension: 0.3,
                        pointRadius: 2,
                        pointBackgroundColor: BLUE,
                        fill: true,
                        spanGaps: true
                    },
                    {
                        label: 'Peak temp (°C)',
                        data: <?= $j($cold['trend']['max']) ?>,
                        borderColor: RED,
                        backgroundColor: 'rgba(220,38,38,0.08)',
                        borderWidth: 2,
                        pointRadius: 2,
                        pointBackgroundColor: RED,
                        tension: 0.3,
                        spanGaps: true
                    },
                    {
                        label: 'Limit (<?= $cold['threshold'] ?> °C)',
                        data: <?= $j(array_fill(0, max(count($coldLabels), 1), (float)$cold['threshold'])) ?>,
                        borderColor: GREEN,
                        borderWidth: 3,
                        borderDash: [7, 4],
                        pointRadius: 0
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
                    tooltip: { callbacks: { label: c => c.dataset.label + ': ' + (c.parsed.y === null ? 'n/a' : c.parsed.y + ' °C') } }
                },
                scales: {
                    y: { title: { display: true, text: '°C' }, grid: { color: GRID } },
                    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } }
                }
            }
        });

        <?php endif; ?>

        <?php if ($delivery['total'] > 0): ?>
        // ---- Orders by status ----
        new Chart(document.getElementById('deliveryStatusChart'), {
            type: 'bar',
            data: {
                labels: ['Pending', 'Approved', 'Waiting pickup', 'In transit', 'Completed', 'Rejected', 'Cancelled'],
                datasets: [{
                    data: [
                        <?= (int)$delivery['pending'] ?>,
                        <?= (int)$delivery['approved'] ?>,
                        <?= (int)$delivery['waiting'] ?>,
                        <?= (int)$delivery['in_transit'] ?>,
                        <?= (int)$delivery['completed'] ?>,
                        <?= (int)$delivery['rejected'] ?>,
                        <?= (int)$delivery['cancelled'] ?>
                    ],
                    backgroundColor: ['#94a3b8', BLUE, '#0ea5e9', AMBER, GREEN, RED, '#6b7280'],
                    borderRadius: 6,
                    maxBarThickness: 38
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: Object.assign({}, noLegend, { tooltip: { callbacks: { label: c => c.parsed.y + ' order(s)' } } }),
                scales: {
                    y: { beginAtZero: true, grid: { color: GRID }, ticks: { precision: 0 } },
                    x: { grid: { display: false }, ticks: { maxRotation: 45, minRotation: 0, autoSkip: false } }
                }
            }
        });

        // ---- Order outcomes over time ----
        new Chart(document.getElementById('orderTrendChart'), {
            type: 'line',
            data: {
                labels: <?= $j($orderLabels) ?>,
                datasets: [
                    { label: 'Completed', data: <?= $j($delivery['trend']['delivered']) ?>, borderColor: GREEN, backgroundColor: 'rgba(21,128,61,0.10)', borderWidth: 2, tension: 0.3, pointRadius: 2, fill: true },
                    { label: 'Rejected',  data: <?= $j($delivery['trend']['rejected']) ?>,  borderColor: RED,   backgroundColor: 'rgba(220,38,38,0.08)',   borderWidth: 2, tension: 0.3, pointRadius: 2, fill: true }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
                    tooltip: { callbacks: { label: c => c.dataset.label + ': ' + c.parsed.y } }
                },
                scales: {
                    y: { beginAtZero: true, grid: { color: GRID }, ticks: { precision: 0 } },
                    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } }
                }
            }
        });
        <?php endif; ?>

        <?php if (!empty($products['by_status'])): ?>
        new Chart(document.getElementById('productStatusChart'), {
            type: 'doughnut',
            data: {
                labels: <?= $j(array_map(fn($r) => ucwords(str_replace('_', ' ', $r['status'])), $products['by_status'])) ?>,
                datasets: [{
                    data: <?= $j(array_map(fn($r) => (int)$r['c'], $products['by_status'])) ?>,
                    backgroundColor: [GREEN, AMBER, RED, BLUE, '#6b7280', '#94a3b8'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
                    tooltip: { callbacks: { label: c => c.label + ': ' + c.parsed + ' product(s)' } }
                }
            }
        });
        <?php endif; ?>
    });
</script>
</main>
        </div>
    </div>

    <script>
        // PROFILE MENU
        function toggleProfileMenu(event) {
            event.stopPropagation();
            const notif = document.getElementById('notifDropdown');
            if (notif) notif.classList.remove('show');
            document.querySelectorAll('.pop').forEach(p => p.classList.remove('show'));
            const prof = document.getElementById('profileDropdown');
            if (prof) prof.classList.toggle('show');
        }
        document.addEventListener('click', function(event) {
            const menu = document.getElementById('profileMenu');
            if (!menu.contains(event.target)) {
                document.getElementById('profileDropdown').classList.remove('show');
            }
        });

        // =========================================
        // REMOVE HIGHLIGHT & CLEAR NOTIFICATION ON "VIEW"
        // =========================================
        function markOrderAsViewed(orderId) {
            let viewedOrders = JSON.parse(localStorage.getItem('viewedOrders') || '[]');
            if (!viewedOrders.includes(orderId.toString())) {
                viewedOrders.push(orderId.toString());
                localStorage.setItem('viewedOrders', JSON.stringify(viewedOrders));
            }

            let readNotifIds = JSON.parse(localStorage.getItem('readNotifIds') || '[]');
            const notifId = 'order-' + orderId;
            if (!readNotifIds.includes(notifId)) {
                readNotifIds.push(notifId);
                localStorage.setItem('readNotifIds', JSON.stringify(readNotifIds));
            }
        }

        // =========================================
        // REAL-TIME NOTIFICATIONS & DROPDOWN
        // =========================================
        let lastNotifCount = 0;
        
        function playBeep() {
            try {
                let context = new (window.AudioContext || window.webkitAudioContext)();
                let osc = context.createOscillator();
                osc.type = 'sine';
                osc.frequency.value = 800; 
                osc.connect(context.destination);
                osc.start();
                osc.stop(context.currentTime + 0.15); 
            } catch (e) {
                console.log('Audio not supported in this browser.');
            }
        }

        function toggleNotifications(event) {
            event.stopPropagation();
            const prof = document.getElementById('profileDropdown');
            if (prof) prof.classList.remove('show');
            document.querySelectorAll('.pop').forEach(p => p.classList.remove('show'));
            const notif = document.getElementById('notifDropdown');
            if (notif) notif.classList.toggle('show');
        }

        document.addEventListener('click', function(event) {
            const container = document.getElementById('notifContainer');
            const dropdown = document.getElementById('notifDropdown');
            if (container && !container.contains(event.target)) {
                if(dropdown) dropdown.classList.remove('show');
            }
        });

        function checkNotifications() {
            fetch('/php-web/public/notifications', { credentials: 'same-origin' })
                .then(response => response.json())
                .then(data => {
                    const badge = document.getElementById('notif-badge');
                    const list = document.getElementById('notifList');
                    
                    if (badge && list) {
                        let readIds = JSON.parse(localStorage.getItem('readNotifIds') || '[]');
                        let unreadCount = 0;

                        data.orders.forEach(item => {
                            const itemId = item.type === 'order' ? 'order-' + item.order_id : 'log-' + item.log_id;
                            if (!readIds.includes(itemId)) {
                                unreadCount++;
                            }
                        });

                        if (unreadCount > 0) {
                            badge.style.display = 'flex';
                            badge.textContent = unreadCount;
                            
                            if (unreadCount > lastNotifCount) {
                                playBeep(); 
                            }
                        } else {
                            badge.style.display = 'none';
                        }
                        lastNotifCount = unreadCount;

                        list.innerHTML = ''; 
                        data.orders.forEach(item => {
                            const date = new Date(item.type === 'order' ? item.order_date : item.timestamp);
                            const timeAgo = date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
                            
                            const itemId = item.type === 'order' ? 'order-' + item.order_id : 'log-' + item.log_id;
                            const isRead = readIds.includes(itemId);
                            const readStyle = isRead ? 'opacity: 0.6;' : '';

                            if (item.type === 'order') {
                                list.innerHTML += `
                                    <a href="/php-web/public/orders/view?id=${item.order_id}" class="notif-item" style="${readStyle}" data-notif-id="${itemId}" onclick="markAsRead('${itemId}'); markOrderAsViewed(${item.order_id});">
                                        <div class="notif-icon">#${item.order_id}</div>
                                        <div class="notif-content">
                                            <p><strong>${item.retailer_name}</strong> placed a new order.</p>
                                            <span class="notif-time">${timeAgo} &middot; ₱${Number(item.total_amount).toFixed(2)}</span>
                                        </div>
                                    </a>
                                `;
                            } else {
                                list.innerHTML += `
                                    <a href="/php-web/public/drivers?search=${encodeURIComponent(item.driver_name)}" class="notif-item" style="${readStyle}" data-notif-id="${itemId}" onclick="markAsRead('${itemId}')">
                                        <div class="notif-icon" style="background: #15803d; border-radius: 50%;">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        </div>
                                        <div class="notif-content">
                                            <p>${item.action}</p>
                                            <span class="notif-time">${timeAgo} &middot; Click to view driver</span>
                                        </div>
                                    </a>
                                `;
                            }
                        });
                    }
                })
                .catch(err => console.error('Error fetching notifications:', err));
        }

        function markAsRead(itemId) {
            let readIds = JSON.parse(localStorage.getItem('readNotifIds') || '[]');
            if (!readIds.includes(itemId)) {
                readIds.push(itemId);
                localStorage.setItem('readNotifIds', JSON.stringify(readIds));
            }
        }

        checkNotifications();
        setInterval(checkNotifications, 15000);
            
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
<!-- SCROLL MEMORY -->
<script>
    if (sessionStorage.getItem('scrollPos')) { 
        document.documentElement.style.visibility = 'hidden'; 
    }
    window.addEventListener('load', function() {
        const savedPosition = sessionStorage.getItem('scrollPos');
        if (savedPosition) {
            window.scrollTo(0, parseInt(savedPosition));
            document.documentElement.style.visibility = 'visible';
            sessionStorage.removeItem('scrollPos');
        }
    });
    document.addEventListener('mousedown', function(event) {
        if (event.target.closest('th a') || 
            event.target.closest('.pagination a') || 
            event.target.closest('.filter-select') ||
            event.target.closest('.week-controls a') ||
            event.target.closest('button[type="submit"]')) {
            sessionStorage.setItem('scrollPos', window.scrollY);
        }
    });
        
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


<script>
    function togglePop(event, id) {
        event.stopPropagation();
        var pop = document.getElementById(id);
        if (!pop) return;
        
        // Hide all other popups
        var allPops = document.querySelectorAll('.pop');
        for (var i = 0; i < allPops.length; i++) {
            allPops[i].style.display = 'none';
            allPops[i].classList.remove('show');
        }

        // Toggle the clicked one
        if (pop.style.display === 'block') {
            pop.style.display = 'none';
            pop.classList.remove('show');
        } else {
            pop.style.display = 'block';
            pop.classList.add('show');
        }
    }

    // Close popup if clicking outside
    document.addEventListener('click', function(event) {
        if (!event.target.closest('.menu-wrap')) {
            var allPops = document.querySelectorAll('.pop');
            for (var i = 0; i < allPops.length; i++) {
                allPops[i].style.display = 'none';
                allPops[i].classList.remove('show');
            }
        }
    });
</script>
</body>
