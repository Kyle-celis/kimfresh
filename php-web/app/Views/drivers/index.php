<?php /* Drivers view */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KimFresh - Drivers</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/php-web/public/css/theme.css">
    <link rel="stylesheet" href="/php-web/public/css/dashboard.css">
    <link rel="stylesheet" href="/php-web/public/css/drivers.css">
    <link rel="stylesheet" href="/php-web/public/css/responsive.css">
    <style>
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
        :root { --primary: #C34200; --primary-dark: #9a3400; --primary-soft: #fdf0e6; }
        body { margin: 0 !important; padding: 0 !important; background: #f4f6fa; font-family: 'Nunito Sans', sans-serif; }

        /* ---------- Layout (same as Products) ---------- */
        .main-area { margin-left: 270px !important; width: calc(100% - 270px) !important; display: flex; flex-direction: column; min-height: 100vh; }
        .top-header { width: 100% !important; background: #fff !important; padding: 30px 50px !important; border-bottom: 1px solid #f0f0f0 !important; border-radius: 0 !important; margin: 0 !important; box-shadow: 0 2px 10px rgba(0,0,0,0.02) !important; display: flex !important; justify-content: flex-end !important; align-items: center !important; gap: 30px; box-sizing: border-box !important; position: sticky; top: 0; z-index: 999; }
        .main-content { padding: 24px 40px 40px !important; flex-grow: 1 !important; }
        .overview-label { margin: 0 0 2px; color: var(--primary); font-weight: 800; font-size: 18px; }
        .main-content h1 { margin: 0 0 18px; font-size: 32px; font-weight: 800; color: #111; }
        @media print { .sidebar, .top-header { width: 100% !important; background: #fff !important; padding: 30px 50px !important; border-bottom: 1px solid #f0f0f0 !important; border-radius: 0 !important; margin: 0 !important; box-shadow: 0 2px 10px rgba(0,0,0,0.02) !important; display: flex !important; justify-content: flex-end !important; align-items: center !important; gap: 30px; box-sizing: border-box !important; position: sticky; top: 0; z-index: 999; } .main-area { margin-left: 0 !important; width: 100% !important; } }

        /* --- FILTER TABS (same as Orders) --- */
        .toolbar { margin: 0 0 18px; }
        .tabs { display: flex; gap: 8px; flex-wrap: wrap; }
        .tab { padding: 8px 16px; background: #fff; border: 1px solid #ddd; border-radius: 999px; font-size: 13px; font-weight: 700; color: #555; text-decoration: none; display: flex; align-items: center; gap: 6px; transition: 0.2s; }
        .tab:hover { background: #fdf0e6; border-color: #C34200; color: #C34200; }
        .tab.active { background: #C34200; border-color: #C34200; color: #fff; }
        .tab span { background: #f1f2f6; color: #333; padding: 2px 8px; border-radius: 999px; font-size: 11px; }
        .tab.active span { background: rgba(255,255,255,0.3); color: #fff; }

        /* --- PROFILE & NOTIFICATIONS --- */
        .profile-menu { position: relative; }
        .profile-trigger { display: flex; align-items: center; gap: 10px; background: transparent; border: none; cursor: pointer; padding: 8px; border-radius: 10px; }
        .profile-trigger:hover { background: #fdf0e6; }
        .profile-dropdown { position: absolute; top: 100%; right: 0; background: white; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); width: 200px; padding: 8px; display: none; z-index: 100; border: 1px solid #eee; }
        .profile-dropdown.show { display: block; }
        .dropdown-account { padding: 12px; border-bottom: 1px solid #eee; margin-bottom: 8px; }
        .dropdown-item { display: flex; padding: 10px; text-decoration: none; color: #333; font-size: 13px; font-weight: 600; border-radius: 8px; }
        .dropdown-item:hover { background: #fdf0e6; color: #C34200; }
        
        .notification-container { position: relative; margin-right: 15px; }
        .notification-bell { position: relative; display: flex; align-items: center; justify-content: center; width: 48px; height: 48px; border-radius: 50%; background: var(--primary); cursor: pointer; }
        .notification-bell:hover { background: #f0f0f0; }
        .notif-badge { position: absolute; top: -6px; right: -8px; background: #dc2626; color: #fff; font-size: 11px; font-weight: 800; min-width: 20px; height: 20px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 2px solid #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .notif-dropdown { position: absolute; top: 55px; right: 0; width: 320px; background: white; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); display: none; z-index: 1000; overflow: hidden; }
        .notif-dropdown.show { display: block; }
        .notif-header { display: flex; justify-content: space-between; padding: 15px; border-bottom: 1px solid #eee; }
        .notif-list { max-height: 350px; overflow-y: auto; }
        .notif-item { display: flex; gap: 12px; padding: 12px 15px; border-bottom: 1px solid #f5f5f5; text-decoration: none; color: #333; }
        .notif-icon { width: 45px; height: 45px; border-radius: 50%; background: #C34200; color: white; display: flex; align-items: center; justify-content: center; font-weight: bold; }
        .notif-content p { margin: 0 0 4px 0; font-size: 13px; color: #444; }
        .notif-time { color: #888; font-size: 11px; }

        /* --- DRIVER CARDS --- */
        .driver-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
        .driver-card { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); display: flex; flex-direction: column; gap: 15px; }
        .driver-top { display: flex; align-items: center; gap: 12px; }
        .driver-avatar { width: 45px; height: 45px; border-radius: 50%; background: #C34200; color: white; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 18px; }
        .driver-title { flex: 1; }
        .driver-name { font-weight: 800; font-size: 16px; color: #333; }
        .driver-license { font-size: 12px; color: #777; }
        /* --- AUTO-ASSIGN LINE STRIP --- */
        .line-strip { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin: 0 0 12px; font-size: 12.5px; color: #666; }
        .line-strip-label { background: #C34200; color: #fff; font-size: 10px; font-weight: 800; letter-spacing: .4px; text-transform: uppercase; padding: 4px 10px; border-radius: 999px; }
        .line-strip strong { color: #8a2f00; }
        .line-strip-hint { color: #999; }
        .guide-link { margin-left: auto; font-weight: 800; color: #C34200; text-decoration: none; white-space: nowrap; }
        .guide-link:hover { text-decoration: underline; }
        .status { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; }
        .status.available { color: #15803d; background: #dcfce7; }
        .status.assigned { color: #1d4ed8; background: #dbeafe; }
        .status.on-delivery { color: #b45309; background: #fef3c7; }
        .status.inactive { color: #666; background: #eee; }
        .status.offline { color: #991b1b; background: #fee2e2; }
        .trip-box { border: 1px solid #ffedd5; background: #fffaf5; border-radius: 12px; padding: 10px 12px; }
        .trip-head { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
        .trip-badge { background: #C34200; color: #fff; font-size: 10px; font-weight: 800; padding: 3px 8px; border-radius: 999px; text-transform: uppercase; letter-spacing: .3px; }
        .trip-head strong { font-size: 12px; color: #8a2f00; }
        .trip-link { margin-left: auto; font-size: 11px; font-weight: 800; color: #C34200; text-decoration: none; white-space: nowrap; }
        .trip-link:hover { text-decoration: underline; }
        .trip-orders { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; }
        .trip-orders li { display: flex; align-items: center; gap: 8px; font-size: 12px; color: #444; }
        .trip-orders a { font-weight: 800; color: #C34200; text-decoration: none; }
        .trip-orders a:hover { text-decoration: underline; }
        .trip-store { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .trip-status { font-size: 9px; font-weight: 800; color: #c2410c; background: #ffedd5; padding: 2px 6px; border-radius: 999px; white-space: nowrap; }
        .driver-contact { font-size: 13px; color: #555; }
        .driver-contact p { margin: 2px 0; }
        .driver-section { border-top: 1px solid #eee; padding-top: 10px; }
        .driver-section h4 { margin: 0; font-size: 14px; color: #333; }
        .done-count { font-size: 12px; color: #777; margin: 4px 0 0 0; }
        .history-btn { padding: 8px 16px; font-size: 12px; font-weight: 700; color: #fff; background: #C34200; border: none; border-radius: 8px; cursor: pointer; width: 100%; }
        .history-btn:disabled { background: #ccc; cursor: not-allowed; }
        .btn-deactivate { padding: 8px 16px; font-size: 12px; font-weight: 700; color: #fff; background: #dc2626; border: none; border-radius: 8px; cursor: pointer; width: 100%; }
        .btn-activate { padding: 8px 16px; font-size: 12px; font-weight: 700; color: #fff; background: #15803d; border: none; border-radius: 8px; cursor: pointer; width: 100%; }

        /* --- DRIVER TABLE (Orders-page styling) --- */
        .drivers-box { background: #fff; border-radius: 16px; padding: 16px 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); overflow-x: auto; }
        .drivers-table { width: 100%; border-collapse: collapse; min-width: 960px; }
        .drivers-table thead tr { background: #f1f2f6; }
        .drivers-table th { text-align: center; padding: 14px 10px; font-size: 13px; font-weight: 700; color: #222; text-transform: uppercase; letter-spacing: .4px; white-space: nowrap; }
        .drivers-table td { padding: 14px 10px; border-bottom: 1px solid #eee; vertical-align: middle; font-size: 13.5px; color: #222; text-align: center; }
        .drivers-table tbody tr:hover { background: #fffaf6; }
        .drivers-table tbody tr.is-next-row { background: #fff7f1; }
        .queue-no { display: inline-flex; align-items: center; justify-content: center; min-width: 22px; height: 22px; padding: 0 6px; border-radius: 999px; background: #eef0f4; color: #555; font-size: 11px; font-weight: 800; }
        .queue-no.is-next { background: #C34200; color: #fff; }
        .queue-no.is-busy { background: #f1f2f6; color: #a0a5ad; }
        .driver-identity { display: flex; align-items: center; gap: 9px; min-width: 185px; }
        .driver-identity .driver-avatar { width: 30px; height: 30px; font-size: 12px; flex-shrink: 0; }
        .driver-identity .driver-name { font-size: 13.5px; font-weight: 800; line-height: 1.25; }
        .driver-identity .driver-license { font-size: 11px; color: #8b8b8b; line-height: 1.35; }
        .drivers-table td.contact-cell, .drivers-table td.driver-cell { text-align: left; }
        .contact-cell p { margin: 0; font-size: 12.5px; color: #666; line-height: 1.5; white-space: nowrap; }
        .orders-cell strong { font-size: 13px; color: #222; }
        .orders-cell span { font-size: 12px; color: #888; }
        .driver-badges { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 5px; }
        .driver-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 9.5px; font-weight: 800; letter-spacing: .4px; text-transform: uppercase; padding: 2px 7px; border-radius: 999px; border: 1px solid transparent; white-space: nowrap; }
        .driver-badge .dot { width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
        .driver-badge.pref-solo { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .driver-badge.pref-group { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
        .driver-badge.live-on { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .driver-badge.live-off { background: #f3f4f6; color: #6b7280; border-color: #e5e7eb; }
        .trip-cell { min-width: 200px; }
        .trip-cell .trip-box { padding: 6px 8px; }
        .trip-cell .trip-head { gap: 6px; margin-bottom: 4px; }
        .trip-cell .trip-head strong { font-size: 11px; }
        .trip-cell .trip-orders li { font-size: 11px; gap: 6px; }
        .trip-cell .trip-orders { gap: 2px; }
        .trip-cell .trip-badge { font-size: 9px; padding: 2px 6px; }
        .trip-cell .trip-status { font-size: 8.5px; padding: 1px 5px; }
        .trip-cell .trip-link { font-size: 10.5px; }
        .actions-cell { width: 210px; min-width: 210px; }
        .actions-cell form { margin: 0; }
        .action-group { display: flex; gap: 6px; justify-content: center; align-items: center; flex-wrap: nowrap; }
        .btn-assign { background: #15803d; color: #fff; padding: 6px 14px; font-size: 12px; font-weight: 700; border: none; border-radius: 6px; cursor: pointer; transition: 0.2s; white-space: nowrap; }
        .btn-assign:hover { background: #166534; }
        .btn-history { background: #fff; color: #333; padding: 6px 14px; font-size: 12px; font-weight: 700; border: 1px solid #ddd; border-radius: 6px; cursor: pointer; transition: 0.2s; white-space: nowrap; }
        .btn-history:hover { background: #f8f9fa; border-color: #C34200; color: #C34200; }
        .btn-deactivate { background: #dc2626; color: #fff; padding: 6px 14px; font-size: 12px; font-weight: 700; border: none; border-radius: 6px; cursor: pointer; transition: 0.2s; white-space: nowrap; }
        .btn-deactivate:hover { background: #b91c1c; }
        .btn-activate { background: #15803d; color: #fff; padding: 6px 14px; font-size: 12px; font-weight: 700; border: none; border-radius: 6px; cursor: pointer; transition: 0.2s; white-space: nowrap; }
        .btn-activate:hover { background: #166534; }
        .alert-success { background: #dcfce7; color: #166534; padding: 12px; border-radius: 8px; margin-bottom: 18px; font-weight: 700; border: 1px solid #bbf7d0; }
        .alert-error { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 8px; margin-bottom: 18px; font-weight: 700; border: 1px solid #f87171; }

        /* --- ACTION DIALOG (same as Orders) --- */
        dialog.action-dialog { width: 90%; max-width: 420px; border: none; border-radius: 12px; padding: 24px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); margin: auto; }
        dialog.action-dialog::backdrop { background: rgba(0,0,0,0.5); }
        dialog.action-dialog h2 { margin: 0 0 4px; font-size: 20px; font-weight: 800; color: #333; }
        dialog.action-dialog .dialog-sub { margin: 0 0 16px; font-size: 13px; color: #666; }
        dialog.action-dialog label { display: block; font-size: 13px; font-weight: 700; color: #333; margin-bottom: 6px; }
        dialog.action-dialog select { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #ddd; border-radius: 8px; font-family: inherit; font-size: 14px; background: #fff; color: #222; }
        .dialog-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        .dialog-actions button { padding: 10px 20px; border: none; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; }
        .dialog-actions .cancel { background: #eee; color: #333; }
        .dialog-actions .confirm { background: #15803d; color: #fff; }
        .muted { color: #aaa; }
        .empty-row { text-align: center; padding: 24px !important; color: #777; }

        /* --- ASSIGN DIALOG --- */
        dialog.assign-dialog { max-width: 560px; }
        .assign-step-title { display: block; font-size: 13px; font-weight: 700; color: #333; margin-bottom: 8px; }
        .assign-trip-heading { margin: 6px 0 0; font-size: 11.5px; font-weight: 700; color: #8a2f00; }
        .assign-badge { display: inline-block; font-size: 10px; font-weight: 800; letter-spacing: .4px; text-transform: uppercase; padding: 3px 8px; border-radius: 999px; background: #f1f2f6; color: #666; margin-bottom: 10px; }
        .assign-badge.group { background: #ffedd5; color: #c2410c; }
        .rec-head { display: flex; align-items: center; justify-content: space-between; margin: 16px 0 2px; font-size: 13px; font-weight: 800; color: #333; }
        .rec-count { font-size: 11px; font-weight: 800; color: #9a3400; background: #fdf0e6; padding: 2px 8px; border-radius: 999px; }
        .rec-head-right { display: flex; align-items: center; gap: 7px; }
        .rec-select-all { font-size: 10.5px; font-weight: 800; color: #15803d; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 999px; padding: 3px 9px; cursor: pointer; transition: 0.15s; }
        .rec-select-all:hover { background: #dcfce7; }
        .rec-dist { margin-left: auto; font-size: 10.5px; font-weight: 800; color: #1d4ed8; background: #dbeafe; border-radius: 999px; padding: 2px 8px; white-space: nowrap; }
        .rec-dist.unknown { color: #666; background: #eef0f4; }
        .rec-hint { margin: 0 0 10px; font-size: 11.5px; color: #888; }
        .rec-list { display: flex; flex-direction: column; gap: 8px; max-height: 240px; overflow-y: auto; padding-right: 2px; }
        .rec-card { display: flex; gap: 10px; align-items: flex-start; border: 1px solid #e8e8e8; border-radius: 10px; padding: 10px 12px; cursor: pointer; background: #fff; transition: 0.15s; }
        .rec-card:hover { border-color: #C34200; background: #fffaf6; }
        .rec-card:has(input:checked) { border-color: #15803d; background: #f0fdf4; }
        .rec-card input { margin-top: 3px; accent-color: #15803d; width: 15px; height: 15px; flex-shrink: 0; cursor: pointer; }
        .rec-body { flex: 1; min-width: 0; }
        .rec-top { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .rec-top strong { font-size: 13px; font-weight: 800; color: #222; }
        .rec-meta { font-size: 11.5px; color: #777; margin-top: 1px; }
        .rec-products { font-size: 11.5px; color: #555; margin-top: 3px; }
        .rec-tags { display: flex; gap: 5px; flex-wrap: wrap; margin-top: 5px; }
        .rec-tag { font-size: 10px; font-weight: 800; padding: 2px 7px; border-radius: 999px; background: #eef0f4; color: #555; }
        .rec-tag.match { background: #dcfce7; color: #15803d; }
        .rec-tag.near { background: #dbeafe; color: #1d4ed8; }
        .rec-empty { margin: 0; font-size: 12px; color: #888; background: #f8f9fa; border: 1px dashed #ddd; border-radius: 10px; padding: 12px; }
        .trip-summary { display: flex; gap: 8px; margin-top: 10px; }
        .trip-summary > div { flex: 1; background: #f8f9fa; border: 1px solid #eee; border-radius: 10px; padding: 8px 12px; }
        .trip-label { display: block; font-size: 10px; font-weight: 800; letter-spacing: .4px; text-transform: uppercase; color: #888; }
        .trip-summary strong { font-size: 15px; font-weight: 800; color: #C34200; }
        .solo-note { margin: 12px 0 0; font-size: 12px; color: #666; background: #f8f9fa; border-radius: 8px; padding: 10px 12px; }
        .assign-trip-now { margin: 0 0 16px; border: 1px solid #ffedd5; background: #fffaf5; border-radius: 10px; padding: 10px 12px; }
        .assign-trip-now .assign-step-title { margin-bottom: 6px; display: block; }
        .assign-trip-now ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; }
        .assign-trip-now li { display: flex; align-items: center; gap: 8px; font-size: 12px; color: #444; }
        .assign-trip-now li a { font-weight: 800; color: #C34200; text-decoration: none; }
        .assign-trip-now .trip-store { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .assign-trip-now .trip-status { font-size: 9px; font-weight: 800; color: #c2410c; background: #ffedd5; padding: 2px 6px; border-radius: 999px; white-space: nowrap; }
        .dialog-actions button[hidden] { display: none; }

        /* --- MODAL --- */
        .modal-backdrop { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); display: none; align-items: center; justify-content: center; z-index: 1000; }
        .modal-backdrop.open { display: flex; }
        .modal { background: white; border-radius: 12px; padding: 24px; width: 90%; max-width: 400px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        .modal-wide { max-width: 800px; }
        .modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px; }
        .modal-actions button { padding: 10px 20px; border-radius: 8px; font-weight: bold; cursor: pointer; border: none; }
        .modal-actions .cancel { background: #eee; color: #333; }
        .history-table { width: 100%; border-collapse: collapse; }
        .history-table th { text-align: left; padding: 12px; font-size: 12px; color: #666; border-bottom: 1px solid #eee; background: #f8f9fa; }
        .history-table td { padding: 12px; font-size: 13px; border-bottom: 1px solid #eee; }
        .status-pill { padding: 4px 10px; font-size: 11px; font-weight: 700; border-radius: 20px; }
        .status-pill.pending { background: #fef3c7; color: #b45309; }
        .status-pill.approved, .status-pill.delivered { background: #dcfce7; color: #15803d; }
        .status-pill.rejected, .status-pill.cancelled { background: #fee2e2; color: #b91c1c; }
        .status-pill.in_transit, .status-pill.waiting_for_pickup { background: #ffedd5; color: #c2410c; }
    
        /* ---------- Sidebar typography (same on all pages) ---------- */
        .sidebar, .sidebar * { font-family: 'Nunito Sans', sans-serif !important; }
        .sidebar .sidebar-brand .logo { width: 120px !important; max-width: 100% !important; height: auto !important; }
        .sidebar .sidebar-brand p { font-size: 13px !important; font-weight: 600 !important; color: #fff !important; opacity: .95 !important; }
        .sidebar .menu a { font-size: 17px !important; font-weight: 800 !important; }
    </style>
<link rel="stylesheet" href="/php-web/public/css/app-shell.css?v=1">
        <style>
        .menu-wrap { position: relative; display: inline-block; }
        .pill-btn.solid { height: 42px; padding: 0 16px; font-size: 18px; font-weight: 900; letter-spacing: 1px; min-width: 42px; justify-content: center; background: #C34200; color: #fff; border: 1px solid #C34200; border-radius: 999px; cursor: pointer; display: inline-flex; align-items: center; }
        .pop { position: absolute; top: 46px; right: 0; min-width: 190px; background: #fff; border: 1px solid #eee; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); padding: 8px; display: none; z-index: 100; }
        .pop.show { display: block; }
        .pop a { display: block; width: 100%; text-align: left; padding: 9px 12px; font-size: 13px; font-weight: 600; color: #333; text-decoration: none; border-radius: 8px; }
        .pop a:hover { background: #fdf0e6; color: #C34200; }
        </style>
</head>
<body>
    <script>
        document.addEventListener('click', function() {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            if (ctx.state === 'suspended') ctx.resume();
        }, { once: true });
            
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
                <a href="/php-web/public/drivers" class="active">
                    <svg viewBox="0 0 24 24"><path d="M12 2a4 4 0 0 1 4 4v1h1a2 2 0 0 1 2 2v3a7 7 0 0 1-14 0V9a2 2 0 0 1 2-2h1V6a4 4 0 0 1 4-4zM5 20h14v2H5v-2z"/></svg>
                    Drivers
                </a>
                
                <!-- ADDED ANALYTICS LINK -->
                <a href="/php-web/public/analytics">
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
                            <strong><?= htmlspecialchars($_SESSION['admin_name']) ?></strong>
                            <span style="font-size:12px; color:#777;"><?= htmlspecialchars($_SESSION['admin_email'] ?? 'admin@kimfresh.com') ?></span>
                        </div>
                        <a href="/php-web/public/settings" class="dropdown-item">Settings</a>
                        <a href="/php-web/public/logs" class="dropdown-item">Activity Logs</a>
                        <a href="/php-web/public/logout" class="dropdown-item" style="color: #C34200;">Logout</a>
                    </div>
                </div>
            </header>

            <main class="main-content">
                <?php if (isset($_GET['error']) && $_GET['error'] === 'active_order'): ?>
                    <div class="alert-error">
                        Error: This driver is currently on an active delivery. You cannot deactivate them until the order is completed or rejected.
                    </div>
                <?php endif; ?>
                <?php $flash = flash_get(); ?>
                <?php if ($flash): ?>
                    <div class="<?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
                        <?= htmlspecialchars($flash['message']) ?>
                    </div>
                <?php endif; ?>
                <div class="page-head" style="display:flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                    <div>
                        <p class="overview-label">Manage</p>
                        <h1 style="margin:0;">Drivers</h1>
                        <p style="margin-top:5px; color: #666;">Dispatch line: whoever is #1 receives the next order automatically.</p>
                    </div>
                    <div class="menu-wrap">
    <button type="button" class="pill-btn solid" onclick="togglePop(event, 'exportPopOrder')" style="padding: 0 16px; font-size: 18px; font-weight: 900; letter-spacing: 1px; min-width: 42px; justify-content: center;" title="Options">&#8942;</button>
    <div class="pop" id="exportPopOrder">
        <a href="/php-web/public/drivers/export_pdf">Export PDF</a>
        <a href="/php-web/public/drivers/export_csv">Export CSV</a>
    </div>
</div>
<script>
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
document.addEventListener('click', function(event) {
    if (!event.target.closest('.menu-wrap')) {
        document.querySelectorAll('.pop.show').forEach(p => p.classList.remove('show'));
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
                </div>

                <div class="toolbar no-print">
                    <div class="tabs">
                        <a href="?filter=all"         class="tab <?= $filter === 'all'         ? 'active' : '' ?>">All <span><?= $total_drivers ?></span></a>
                        <a href="?filter=available"   class="tab <?= $filter === 'available'   ? 'active' : '' ?>">Available <span><?= $available_drivers ?></span></a>
                        <a href="?filter=on_delivery" class="tab <?= ($filter === 'on_delivery' || $filter === 'assigned') ? 'active' : '' ?>">On Delivery <span><?= $on_delivery ?></span></a>
                        <a href="?filter=offline"     class="tab <?= $filter === 'offline'     ? 'active' : '' ?>">Offline <span><?= $offline_count ?></span></a>
                        <a href="?filter=inactive"    class="tab <?= $filter === 'inactive'    ? 'active' : '' ?>">Inactive <span><?= $inactive_count ?></span></a>
                    </div>
                </div>

                <div class="line-strip no-print">
                    <span class="line-strip-label">Auto-assign line</span>
                    <?php if (!empty($autoAssignQueue)): ?>
                        <span>Next up: <strong><?= htmlspecialchars($autoAssignQueue[0]['name']) ?></strong> &middot; drivers already on a trip wait at the back of the line.</span>
                    <?php else: ?>
                        <span>No available approved drivers right now &mdash; the next order waits for a manual assignment. Drivers on a trip wait at the back of the line.</span>
                    <?php endif; ?>
                    <a class="guide-link" href="/php-web/public/guide">How assignment works &rarr;</a>
                </div>

                <?php
                    // Data the assign dialog uses to recommend orders for a grouped trip.
                    $assignPicker = [];
                    foreach ($unassignedOrders as $uo) {
                        $oid = (int)$uo['order_id'];
                        $assignPicker[$oid] = [
                            'retailer' => $uo['retailer_name'] ?? '',
                            'store'    => $uo['store_name'] ?? ($uo['retailer_name'] ?? ''),
                            'address'  => $uo['address'] ?? '',
                            'lat'      => isset($uo['lat']) && $uo['lat'] !== null ? (float)$uo['lat'] : null,
                            'lng'      => isset($uo['lng']) && $uo['lng'] !== null ? (float)$uo['lng'] : null,
                            'products' => array_values(array_unique($orderItems[$oid] ?? [])),
                        ];
                    }
                    $assignTrips = [];
                    foreach ($activeBatches as $batchDriverId => $batchRows) {
                        foreach ($batchRows as $batchRow) {
                            $assignTrips[(int)$batchDriverId][] = [
                                'order_id' => (int)$batchRow['order_id'],
                                'store'    => $batchRow['store_name'] ?? '',
                                                            'status'   => strtoupper(str_replace('_', ' ', $batchRow['delivery_status'] ?? '')),

                            // This stop was already placed on the driver's trip by the
                            // auto-assign step, so the dialog treats it as the trip's
                            // anchor instead of asking the admin to pick a first order.
                            'alreadyAssigned' => true,

                            ];

                        }
                    }
                ?>
                <div class="drivers-box">
                    <table class="drivers-table">
                        <thead>
                            <tr>
                                <th style="width: 44px;">#</th>
                                <th>Driver</th>
                                <th>Contact</th>
                                <th>Status</th>
                                <th>Orders</th>
                                <th>Grouped trip</th>
                                <th class="no-print">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $driverTemplates = []; ?>
                            <?php if (!empty($driverRows)): foreach ($driverRows as $row): ?>
                                <?php
                                    $activeCount    = (int)$row['active_orders'];
                                    $deliveryStatus = $row['active_delivery_status'];
                                    $isInactive     = $row['status'] === 'hidden' || ($row['account_status'] ?? '') === 'hidden';

                                    if ($isInactive) {
                                        $statusClass = 'inactive'; $statusLabel = 'Inactive';
                                    } elseif ($row['status'] === 'offline') {
                                        $statusClass = 'offline'; $statusLabel = 'Offline (On Break)';
                                    } elseif ($row['status'] === 'assigned') {
                                        $statusClass = 'assigned'; $statusLabel = 'Awaiting Accept';
                                    } elseif ($row['status'] === 'on_delivery' || $activeCount > 0) {
                                        $statusClass = 'on-delivery'; $statusLabel = 'On Delivery';
                                    } else {
                                        $statusClass = 'available'; $statusLabel = 'Available';
                                    }

                                    $initial    = strtoupper(substr($row['name'], 0, 1));
                                    $driverId   = (int)$row['driver_id'];
                                    $driverPast = $histories[$driverId] ?? [];
                                    $driverBatch = $activeBatches[$driverId] ?? [];
                                    $driverTemplates[$driverId] = $driverPast;
                                    $lineNo     = $linePositions[$driverId] ?? null;

                                    // Badges for the driver cell: the trip preference the driver
                                    // set in the mobile app, plus how long they have been online.
                                    $prefersSolo = ($row['order_preference'] ?? 'both') === 'solo';
                                    $isOffline   = $row['status'] === 'offline';
                                    $onlineLabel = 'Offline';
                                    if (!$isOffline) {
                                        $onlineLabel = 'Online';
                                        if (!empty($row['online_since'])) {
                                            $mins = (int)floor((time() - strtotime($row['online_since'])) / 60);
                                            $onlineLabel .= ' ' . ($mins >= 60 ? floor($mins / 60) . 'h' : max(0, $mins) . 'm');
                                        }
                                    }
                                    $isNext     = ($assignQueue[$driverId] ?? 0) === 1;
                                    $inLine     = isset($assignQueue[$driverId]);
                                ?>
                                <tr class="<?= $isNext ? 'is-next-row' : '' ?>">
                                    <td>
                                        <?php if ($lineNo === null): ?>
                                            <span class="muted">&mdash;</span>
                                        <?php else: ?>
                                            <span class="queue-no <?= $isNext ? 'is-next' : ($inLine ? '' : 'is-busy') ?>" title="#<?= $lineNo ?> in the auto-assign line"><?= $lineNo ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="driver-cell">
                                        <div class="driver-identity">
                                            <div class="driver-avatar"><?= $initial ?></div>
                                            <div>
                                                <div class="driver-name"><?= htmlspecialchars($row['name']) ?></div>
                                                <div class="driver-license"><?= htmlspecialchars($row['license_number'] ?? 'No license') ?><?= $isNext ? ' &middot; next up' : '' ?></div>
                                                <div class="driver-badges">
                                                    <span class="driver-badge <?= $prefersSolo ? 'pref-solo' : 'pref-group' ?>" title="Order preference set by the driver"><?= $prefersSolo ? 'Solo only' : 'Group OK' ?></span>
                                                    <?php if (!$isInactive): ?>
                                                        <span class="driver-badge <?= $isOffline ? 'live-off' : 'live-on' ?>" title="Availability"><span class="dot"></span><?= $onlineLabel ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="contact-cell">
                                        <p><?= htmlspecialchars($row['email'] ?? 'No email') ?></p>
                                        <p><?= htmlspecialchars($row['phone'] ?? 'No phone') ?></p>
                                    </td>
                                    <td><span class="status <?= $statusClass ?>"><?= $statusLabel ?></span></td>
                                    <td class="orders-cell">
                                        <strong><?= $activeCount ?> active</strong>
                                        <span>&middot; <?= count($driverPast) ?> past</span>
                                    </td>
                                    <td class="trip-cell">
                                        <?php if (count($driverBatch) > 1): ?>
                                            <div class="trip-box">
                                                <div class="trip-head">
                                                    <span class="trip-badge">Grouped trip</span>
                                                    <strong><?= count($driverBatch) ?> orders</strong>
                                                    <a class="trip-link" href="/php-web/public/drivers/batch?driver_id=<?= $driverId ?>">View &rarr;</a>
                                                </div>
                                                <ul class="trip-orders">
                                                    <?php foreach ($driverBatch as $tb): ?>
                                                        <li>
                                                            <a href="/php-web/public/orders/view?id=<?= (int)$tb['order_id'] ?>">#<?= (int)$tb['order_id'] ?></a>
                                                            <span class="trip-store"><?= htmlspecialchars($tb['store_name'] ?? '') ?></span>
                                                            <span class="trip-status"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', $tb['delivery_status']))) ?></span>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </div>
                                        <?php else: ?>
                                            <span class="muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="actions-cell no-print">
                                        <div class="action-group">
                                            <?php
                                            // Solo-only drivers are never hand-assigned; dispatch gives them one order at a time.
                                            // A driver whose trip already holds the maximum number of orders has no
                                            // room for another stop, so the Assign button is hidden entirely.
                                            $tripFull = count($driverBatch) >= AUTO_TRIP_MAX_ORDERS;
                                            if (!$isInactive && !$isOffline && !$prefersSolo && !$tripFull && !empty($unassignedOrders)): ?>
                                                <button class="btn-assign" type="button"
                                                        data-driver-id="<?= $driverId ?>"
                                                        data-driver-name="<?= htmlspecialchars($row['name'], ENT_QUOTES) ?>"
                                                        data-driver-pref="<?= htmlspecialchars($row['order_preference'] ?? 'both', ENT_QUOTES) ?>"
                                                        onclick="openAssignModal(this)">Assign</button>
                                            <?php endif; ?>

                                            <button class="btn-history" type="button" data-driver-id="<?= $driverId ?>" data-driver-name="<?= htmlspecialchars($row['name'], ENT_QUOTES) ?>" onclick="openHistoryModal(this)">History</button>

                                            <?php if ($isInactive): ?>
                                                <form method="POST">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="driver_id" value="<?= $driverId ?>">
                                                    <input type="hidden" name="new_status" value="offline">
                                                    <button type="submit" name="toggle_status" class="btn-activate">Activate</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="driver_id" value="<?= $driverId ?>">
                                                    <input type="hidden" name="new_status" value="hidden">
                                                    <button type="submit" name="toggle_status" class="btn-deactivate">Deactivate</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="7" class="empty-row">No drivers found matching your filter.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <?php foreach ($driverTemplates as $tplId => $tplPast): ?>
                        <template id="history-tpl-<?= $tplId ?>">
                            <?php if (!empty($tplPast)): ?>
                                <table class="history-table">
                                    <thead><tr><th>Order</th><th>Retailer</th><th>Items</th><th>Total</th><th>Status</th><th>Delivery</th><th>Date</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($tplPast as $h): ?>
                                        <tr>
                                            <td><span class="order-no">#<?= (int)$h['order_id'] ?></span></td>
                                            <td><?= htmlspecialchars($h['retailer_name'] ?? '-') ?></td>
                                            <td><?= (int)($h['total_items'] ?? 0) ?></td>
                                            <td>₱<?= number_format((float)$h['total_amount'], 2) ?></td>
                                            <td><span class="status-pill <?= strtolower($h['order_status']) ?>"><?= strtoupper($h['order_status']) ?></span></td>
                                            <td><?= strtoupper($h['delivery_status']) ?></td>
                                            <td><?= date('M d, Y', strtotime($h['assigned_at'] ?? $h['order_date'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <p class="empty-note">This driver has no past deliveries yet.</p>
                            <?php endif; ?>
                        </template>
                    <?php endforeach; ?>
                </div>
            </main>
        </div>
    </div>

    <dialog id="assignModal" class="action-dialog assign-dialog no-print">
        <h2>Assign an order</h2>
        <p class="dialog-sub" id="assignDriverName"></p>
        <form method="POST" action="/php-web/public/drivers" id="assignForm">
            <?= csrf_field() ?>
            <input type="hidden" name="driver_id" id="assignDriverId" value="">
            <input type="hidden" name="assign_mode" id="assignMode" value="group">

            <div class="assign-trip-now" id="assignTripNow" hidden>
                <span class="assign-step-title">Already on this trip</span>
                <ul id="assignTripList"></ul>
                <div id="assignTripHeading" class="assign-trip-heading" hidden></div>
            </div>

            <div id="assignOrderStep">
                    <span class="assign-badge group" id="assignModeBadge">Group trip</span>
                    <label for="assignOrderSelect" id="assignOrderLabel">First order</label>
                    <select name="order_id" id="assignOrderSelect" required>
                        <option value="">Select an order...</option>
                        <?php foreach ($unassignedOrders as $uo): ?>
                            <option value="<?= (int)$uo['order_id'] ?>">#<?= (int)$uo['order_id'] ?> - <?= htmlspecialchars($uo['retailer_name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <div id="assignRecommendations" hidden>
                        <div class="rec-head">
                            <span>Recommended stops</span>
                            <span class="rec-head-right">
                                <button type="button" class="rec-select-all" id="recSelectAll" hidden>Select all</button>
                                <span class="rec-count" id="recCount"></span>
                            </span>
                        </div>
                        <p class="rec-hint">Nearest store first &middot; same product or within 1.5 km.</p>
                        <div class="rec-list" id="recList"></div>
                        <div class="trip-summary" id="tripSummary" hidden>
                            <div><span class="trip-label">Stops</span><strong id="tripStops">1</strong></div>
                            <div><span class="trip-label">Trip distance</span><strong id="tripDistance">&mdash;</strong></div>
                        </div>
                    </div>

                <p class="solo-note" id="soloNote" hidden>This driver only accepts solo trips, so they get just this order.</p>
            </div>

            <div class="dialog-actions" id="assignActions">
                <button type="button" class="cancel" onclick="document.getElementById('assignModal').close()">Cancel</button>
                <span class="assign-limit-note" id="assignLimitNote" hidden></span>
                <button type="submit" name="assign_order" class="confirm" id="assignSubmit">Assign trip</button>
            </div>
        </form>
    </dialog>

    <div class="modal-backdrop no-print" id="historyModal">
        <div class="modal modal-wide">
            <h3 style="margin-top:0; color: #C34200;">Order History: <span id="historyDriverName"></span></h3>
            <div id="historyBody" style="max-height: 60vh; overflow: auto; margin-top: 14px;"></div>
            <div class="modal-actions">
                <button type="button" class="cancel" onclick="document.getElementById('historyModal').classList.remove('open')">Close</button>
            </div>
        </div>
    </div>

    <script>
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
            if (menu && !menu.contains(event.target)) document.getElementById('profileDropdown').classList.remove('show');
        });

        /* ---------- ASSIGN DIALOG: Solo / Group ---------- */
        const ASSIGN_ORDERS = <?= json_encode($assignPicker, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        // Orders already on each driver's trip, so the dialog shows the stops
        // that trip already carries before more are added.
                const ASSIGN_TRIPS = <?= json_encode($assignTrips, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        // Existing-trip anchors that live in delivery (absent from ASSIGN_ORDERS,
        // which is built only from unassigned orders) so the recommend step can
        // still use them as a base when computing nearby / shared-product matches.
        const ASSIGN_EXISTING = <?= json_encode($assignExisting, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        // Keep in sync with AUTO_TRIP_MAX_ORDERS in config/db.php.
        const TRIP_MAX_ORDERS = 3;

        let assignMode = '';
        let assignDriverTrip = [];

        function assignEsc(value) {
            return String(value == null ? '' : value).replace(/[&<>"']/g, c => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[c]));
        }

        function haversineKm(lat1, lng1, lat2, lng2) {
            const R = 6371, rad = x => x * Math.PI / 180;
            const dLat = rad(lat2 - lat1), dLng = rad(lng2 - lng1);
            const h = Math.sin(dLat / 2) ** 2 +
                      Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLng / 2) ** 2;
            return 2 * R * Math.asin(Math.sqrt(h));
        }

                // Other unassigned orders that belong with the first order: they share
        // a product with it, or their store is within 1.5 km of its store.
        // When the trip already has an auto-assigned stop, treat that stop (and
        // any other anchor) as the base instead of a newly selected first order.
        function recommendOrders(baseIds) {
            if (!baseIds.length) return [];
            const bases = baseIds.map(function (id) { return ASSIGN_ORDERS[id] || ASSIGN_EXISTING[id]; }).filter(Boolean);
            const baseProducts = new Set();
            bases.forEach(function (b) { (b.products || []).forEach(function (p) { baseProducts.add(p); }); });
            const taken = new Set(baseIds.concat(assignDriverTrip.map(function (s) { return s.order_id; })));
            const out = [];

            Object.keys(ASSIGN_ORDERS).forEach(function (key) {
                const id = Number(key);
                if (taken.has(id)) return;
                const other = ASSIGN_ORDERS[key];
                const shared = Array.from(new Set(other.products || [])).filter(p => baseProducts.has(p));
                let dist = null;
                bases.forEach(function (base) {
                    if (base.lat == null || base.lng == null || other.lat == null || other.lng == null) return;
                    const d = haversineKm(base.lat, base.lng, other.lat, other.lng);
                    if (dist === null || d < dist) dist = d;
                });
                if (shared.length === 0 && (dist === null || dist > 1.5)) return;
                out.push({ id: id, data: other, shared: shared, dist: dist });
            });

            // Nearest to the first order first, which is how dispatch reads the
            // list. Stores without a map pin can only match on products, so they
            // sit at the bottom.
            out.sort(function (a, b) {
                const da = a.dist === null ? Infinity : a.dist;
                const db = b.dist === null ? Infinity : b.dist;
                return da - db || b.shared.length - a.shared.length || a.id - b.id;
            });
            return out;
        }

                function renderAssignRecommendations() {
            const baseIds = groupBaseOrderIds();

            const box = document.getElementById('assignRecommendations');
            const list = document.getElementById('recList');
            list.innerHTML = '';

            if (assignMode !== 'group' || !baseIds.length) {
                box.hidden = true;
                document.getElementById('recCount').textContent = '';
                updateAssignButton();
                return;
            }

                                            const slots = remainingTripSlots();
                    const recs = recommendOrders(baseIds);
                    const shown = recs.slice(0, Math.max(0, slots));
            document.getElementById('recCount').textContent = shown.length
                ? shown.length + (shown.length === 1 ? ' suggestion' : ' suggestions')
                : '';
            document.getElementById('recSelectAll').hidden = shown.length === 0;

            if (!shown.length) {
                list.innerHTML = slots === 0
                    ? '<p class="rec-empty">Trip is full (' + TRIP_MAX_ORDERS + ' orders).</p>'
                    : '<p class="rec-empty">No nearby order shares a product or a store.</p>';
                updateAssignButton();
                return;
            }

            shown.forEach(function (rec) {
                const d = rec.data;
                const tags = [];
                if (rec.shared.length) {
                    tags.push('<span class="rec-tag match">' + rec.shared.length + ' same product' + (rec.shared.length > 1 ? 's' : '') + '</span>');
                }
                const distChip = rec.dist !== null
                    ? '<span class="rec-dist" title="Distance to the nearest stop on the trip">' + rec.dist.toFixed(1) + ' km</span>'
                    : '<span class="rec-dist unknown" title="Store has no map pin">no pin</span>';
                const products = (d.products || []).join(', ');
                list.insertAdjacentHTML('beforeend',
                    '<label class="rec-card">' +
                        '<input type="checkbox" name="group_order_ids[]" value="' + rec.id + '">' +
                        '<div class="rec-body">' +
                            '<div class="rec-top"><strong>#' + rec.id + ' &middot; ' + assignEsc(d.store) + '</strong>' + distChip + '</div>' +
                            '<div class="rec-meta">' + assignEsc(d.retailer) + (d.address ? ' &middot; ' + assignEsc(d.address) : '') + '</div>' +
                            (products ? '<div class="rec-products">' + assignEsc(products) + '</div>' : '') +
                            '<div class="rec-tags">' + tags.join('') + '</div>' +
                        '</div>' +
                    '</label>');
            });

            box.hidden = false;
            updateAssignButton();
        }

        // Route length for the trip: start at the first order's store, then always
        // hop to the nearest remaining stop (nearest neighbour). Null when any
        // stop has no coordinates, so the UI can show a dash instead of a guess.
        function tripDistanceKm(points) {
            const located = points.filter(p => p.lat != null && p.lng != null);
            if (located.length !== points.length || located.length < 2) return null;
            const remaining = located.slice(1);
            let total = 0, current = located[0];
            while (remaining.length) {
                let best = 0, bestDist = Infinity;
                remaining.forEach(function (p, i) {
                    const d = haversineKm(current.lat, current.lng, p.lat, p.lng);
                    if (d < bestDist) { bestDist = d; best = i; }
                });
                total += bestDist;
                current = remaining.splice(best, 1)[0];
            }
            return total;
        }

                function renderTripSummary() {
            const box = document.getElementById('tripSummary');
            const baseIds = groupBaseOrderIds();
            const baseRecs = baseIds.map(function (id) { return ASSIGN_ORDERS[id]; });
            if (assignMode !== 'group' || !baseIds.length) { box.hidden = true; return; }

            const points = baseRecs.filter(Boolean).slice();
            // Count the auto-assigned anchor stop and any already-checked stops that are part of the trip.
            assignDriverTrip.forEach(function (stop) {
                if (stop.alreadyAssigned) {
                    const info = assignDriverTripInfo(stop.order_id);
                    if (info) points.push(info);
                }
            });
            document.querySelectorAll('#recList input[type="checkbox"]:checked').forEach(function (cb) {
                const rec = ASSIGN_ORDERS[cb.value];
                if (rec) points.push(rec);
            });

            document.getElementById('tripStops').textContent = points.length + (points.length === 1 ? ' stop' : ' stops');
            const km = tripDistanceKm(points);
            document.getElementById('tripDistance').textContent = km === null ? '—' : '≈ ' + km.toFixed(1) + ' km';
            box.hidden = false;
        }

        function assignDriverTripInfo(orderId) {
            const stop = assignDriverTrip.find(function (s) { return s.order_id === orderId; });
            if (!stop) return null;
            const picker = ASSIGN_ORDERS[orderId] || ASSIGN_EXISTING[orderId];
            if (picker) return picker;
            return {
                lat: stop.lat || null, lng: stop.lng || null,
                products: stop.products || [],
                store: stop.store || '', retailer: stop.retailer || '', address: stop.address || '',
                lat_2: stop.lat_2 || null, lng_2: stop.lng_2 || null, products_2: stop.products_2 || []
            };
        }

        function groupBaseOrderIds() {
            // The 'base' is what the recommendations list is built around. When the
            // driver already has an auto-assigned trip, the base is all of those
            // anchor stops, so the list is the recommended follow-on stops for
            // the existing trip. Otherwise, the base is the newly selected first
            // order (if any) so the list is the recommended stops for that order.
            if (assignMode === 'group' && assignDriverTrip.length) {
                return assignDriverTrip.filter(function (s) { return s.alreadyAssigned; })
                    .map(function (s) { return s.order_id; });
            }
            const sel = document.getElementById('assignOrderSelect').value;
            return sel ? [Number(sel)] : [];
        }

        // How many more stops the trip can take. The first order picked in the
        // dialog counts towards the limit when it is not already on the trip.
        function remainingTripSlots() {
            const baseIds = groupBaseOrderIds();
            const baseInTrip = baseIds.length > 0 && baseIds.every(function (id) {
                return assignDriverTrip.some(function (s) { return s.order_id === id; });
            });
            return Math.max(0, TRIP_MAX_ORDERS - assignDriverTrip.length - (baseInTrip ? 0 : baseIds.length));
        }

        function renderInlineLimitNote(msg) {
            const note = document.getElementById('assignLimitNote');
            if (!msg) { note.hidden = true; note.textContent = ''; return; }
            note.hidden = false;
            note.textContent = msg;
        }

        function updateAssignButton() {
            const btn = document.getElementById('assignSubmit');
            renderTripSummary();

            const baseIds = groupBaseOrderIds();
            const hasBase = baseIds.length > 0;
            const checkedCount = document.querySelectorAll('#recList input[type="checkbox"]:checked').length;

            if (assignMode !== 'group') {
                btn.disabled = !document.getElementById('assignOrderSelect').value;
                btn.textContent = 'Assign order';
                                renderInlineLimitNote(null);
                return;
            }

            if (!hasBase) {
                btn.textContent = 'Assign trip';
                btn.disabled = true;
                renderInlineLimitNote(null);
                return;
            }

            // The first order picked in the dialog counts towards the limit unless
            // it is already one of the driver's assigned stops.
            const baseInTrip = baseIds.every(function (id) {
                return assignDriverTrip.some(function (s) { return s.order_id === id; });
            });
            const addCount = checkedCount + (baseInTrip ? 0 : baseIds.length);
            const total = assignDriverTrip.length + addCount;

            if (baseInTrip) {
                // The trip already exists, so the button only adds the ticked stops.
                btn.textContent = addCount
                    ? 'Add ' + addCount + (addCount === 1 ? ' stop' : ' stops')
                    : 'Pick a stop to add';
                btn.disabled = addCount === 0;
            } else {
                btn.textContent = 'Assign trip (' + total + ' order' + (total === 1 ? '' : 's') + ')';
                btn.disabled = false;
            }

            if (total > TRIP_MAX_ORDERS) {
                btn.disabled = true;
                renderInlineLimitNote('Trip would exceed the ' + TRIP_MAX_ORDERS + '-order limit. Uncheck a stop.');
            } else {
                renderInlineLimitNote(null);
            }
        }

        // The Assign button opens straight on this step: one order, or the trip
        // the driver already has plus its nearest recommendations.
        function beginAssign(mode) {
            assignMode = mode;
            document.getElementById('assignMode').value = mode;
            document.getElementById('assignOrderStep').hidden = false;

            const badge = document.getElementById('assignModeBadge');
            badge.textContent = mode === 'group' ? 'Group trip' : 'Solo trip';
            badge.classList.toggle('group', mode === 'group');
            document.getElementById('soloNote').hidden = mode === 'group';

            const select = document.getElementById('assignOrderSelect');
            const selectLabel = document.getElementById('assignOrderLabel');
            const recsBox = document.getElementById('assignRecommendations');
            const recList = document.getElementById('recList');

            if (mode === 'group' && assignDriverTrip.length) {
                // The trip already exists, so the recommendations are built from
                // its stops and there is no first order to pick.
                select.hidden = true;
                select.required = false;
                selectLabel.hidden = true;
                recsBox.hidden = false;
                renderAssignRecommendations();
                document.getElementById('recSelectAll').focus();
            } else {
                select.hidden = false;
                select.required = true;
                selectLabel.hidden = false;
                selectLabel.textContent = 'First order';
                if (mode === 'group') {
                    recsBox.hidden = false;
                    renderAssignRecommendations();
                } else {
                    recsBox.hidden = true;
                    recList.innerHTML = '';
                }
                select.focus();
            }
            updateAssignButton();
        }

        // Tick every suggested stop in one click (and clear them again),
        // respecting the trip's remaining slot count.
        document.getElementById('recSelectAll').addEventListener('click', function () {
            if (assignMode !== 'group') return;
            const boxes = Array.from(document.querySelectorAll('#recList input[type="checkbox"]'));
            if (!boxes.length) return;
            const remaining = remainingTripSlots();
            const allChecked = boxes.length > 0 && boxes.every(b => b.checked);
            const wantAll = !allChecked;
            boxes.forEach(function (b) {
                b.checked = wantAll && boxes.indexOf(b) < remaining;
            });
            updateAssignButton();
        });

                    document.getElementById('assignOrderSelect').addEventListener('change', function () {
                if (!this.hidden) renderAssignRecommendations();
                updateAssignButton();
            });
            document.getElementById('recList').addEventListener('change', function (e) {
                            if (assignMode !== 'group') return;
                if (assignDriverTrip.length && e.target.type === 'checkbox') {
                    const limit = remainingTripSlots();
                    const boxes = Array.from(document.querySelectorAll('#recList input[type="checkbox"]'));
                    const checkedCount = boxes.filter(function (b) { return b.checked; }).length;
                    if (e.target.checked && checkedCount > limit) {
                        e.preventDefault();
                        e.stopPropagation();
                        e.target.checked = false;
                        updateAssignButton();
                        return;
                    }
                    updateAssignButton();
                    return;
                }
                updateAssignButton();
            });
                // Stops the driver's trip already has, so the admin sees the orders the
        // new ones will be grouped with instead of an empty dialog.
        function renderAssignTrip() {
            const box = document.getElementById('assignTripNow');
            const list = document.getElementById('assignTripList');
            list.innerHTML = '';
            if (!assignDriverTrip.length) {
                box.hidden = true;
                return;
            }
            const autoAssignedIds = new Set();
            // Identify the stop first assigned automatically (the one the
            // admin is about to build a group trip around).
            assignDriverTrip.forEach(function (stop) {
                if (stop.alreadyAssigned) autoAssignedIds.add(stop.order_id);
            });
            assignDriverTrip.forEach(function (stop) {
                const li = document.createElement('li');
                li.innerHTML = '<a href="/php-web/public/orders/view?id=' + stop.order_id + '">#' + stop.order_id + '</a>' +
                    '<span class="trip-store">' + assignEsc(stop.store) + '</span>' +
                    '<span class="trip-status">' + assignEsc(stop.status) + '</span>' +
                    (autoAssignedIds.has(stop.order_id) ? '<span class="trip-anchor-tag">auto-assigned</span>' : '');
                list.appendChild(li);
            });
            box.hidden = false;
        }

                function openAssignModal(btn) {
            document.getElementById('assignDriverId').value = btn.dataset.driverId;
            document.getElementById('assignDriverName').textContent = 'Driver: ' + btn.dataset.driverName;
            assignDriverTrip = ASSIGN_TRIPS[btn.dataset.driverId] || [];
            renderAssignTrip();

            // Respect the preference the driver set in the mobile app.
            const prefersSolo = btn.dataset.driverPref === 'solo';

            document.getElementById('assignOrderSelect').value = '';
            document.getElementById('assignRecommendations').hidden = true;
            document.getElementById('tripSummary').hidden = true;
            document.getElementById('recList').innerHTML = '';
            renderInlineLimitNote(null);

            const heading = document.getElementById('assignTripHeading');
            if (assignDriverTrip.length) {
                const remaining = Math.max(0, TRIP_MAX_ORDERS - assignDriverTrip.length);
                heading.hidden = false;
                heading.textContent = remaining > 0
                    ? 'Room for ' + remaining + (remaining === 1 ? ' more stop.' : ' more stops.')
                    : 'This trip is already at the ' + TRIP_MAX_ORDERS + '-order limit.';
            } else {
                heading.hidden = true;
                heading.textContent = '';
            }

            beginAssign(prefersSolo ? 'solo' : 'group');
            document.getElementById('assignModal').showModal();
        }

        function openHistoryModal(btn) {
            const id = btn.dataset.driverId;
            const name = btn.dataset.driverName;
            const tpl = document.getElementById('history-tpl-' + id);
            if (!tpl) { alert('No history template found.'); return; }
            document.getElementById('historyDriverName').textContent = name;
            const body = document.getElementById('historyBody');
            body.innerHTML = '';
            body.appendChild(tpl.content.cloneNode(true));
            document.getElementById('historyModal').classList.add('open');
        }
        document.addEventListener('click', function(event) {
            const modal = document.getElementById('historyModal');
            if (modal && event.target === modal) modal.classList.remove('open');
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('historyModal');
                if (modal) modal.classList.remove('open');
            }
        });

        let lastNotifCount = 0;
        function playBeep() {
            try {
                let ctx = new (window.AudioContext || window.webkitAudioContext)();
                let osc = ctx.createOscillator();
                osc.frequency.value = 800;
                osc.connect(ctx.destination);
                osc.start(); osc.stop(ctx.currentTime + 0.15);
            } catch(e) {}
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
            const c = document.getElementById('notifContainer');
            if (c && !c.contains(event.target)) {
                const d = document.getElementById('notifDropdown');
                if (d) d.classList.remove('show');
            }
        });
        function checkNotifications() {
            fetch('/php-web/public/notifications', { credentials: 'same-origin' })
                .then(r => r.json())
                .then(data => {
                    const badge = document.getElementById('notif-badge');
                    const list = document.getElementById('notifList');
                    if (!badge || !list) return;
                    let readIds = JSON.parse(localStorage.getItem('readNotifIds') || '[]');
                    let unread = 0;
                    data.orders.forEach(i => {
                        const id = i.type === 'order' ? 'order-' + i.order_id : 'log-' + i.log_id;
                        if (!readIds.includes(id)) unread++;
                    });
                    if (unread > 0) {
                        badge.style.display = 'flex'; badge.textContent = unread;
                        if (unread > lastNotifCount) playBeep();
                    } else {
                        badge.style.display = 'none';
                    }
                    lastNotifCount = unread;
                    list.innerHTML = '';
                    data.orders.forEach(i => {
                        const date = new Date(i.type === 'order' ? i.order_date : i.timestamp);
                        const t = date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
                        const id = i.type === 'order' ? 'order-' + i.order_id : 'log-' + i.log_id;
                        if (i.type === 'order') {
                            list.innerHTML += `<a href="/php-web/public/orders/view?id=${i.order_id}" class="notif-item" onclick="markAsRead('${id}')"><div class="notif-icon">#${i.order_id}</div><div class="notif-content"><p><strong>${i.retailer_name}</strong> placed a new order.</p><span class="notif-time">${t} &middot; ₱${Number(i.total_amount).toFixed(2)}</span></div></a>`;
                        } else {
                            list.innerHTML += `<a href="/php-web/public/drivers" class="notif-item" onclick="markAsRead('${id}')"><div class="notif-icon" style="background:#15803d;"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg></div><div class="notif-content"><p>${i.action}</p><span class="notif-time">${t}</span></div></a>`;
                        }
                    });
                }).catch(()=>{});
        }
        function markAsRead(id) {
            let r = JSON.parse(localStorage.getItem('readNotifIds') || '[]');
            if (!r.includes(id)) { r.push(id); localStorage.setItem('readNotifIds', JSON.stringify(r)); }
        }
        checkNotifications();
        setInterval(checkNotifications, 15000);
            
        // --- AUTO REFRESH 15s ---
        // Pause auto-refresh if a modal is open so the admin doesn't get interrupted
        let autoRefreshTimer = setInterval(function() {
            const modal = document.getElementById('historyModal');
            const assign = document.getElementById('assignModal');
            const modalOpen = (modal && modal.classList.contains('open')) || (assign && assign.open);
            if (!modalOpen) {
                location.reload();
            }
        }, 15000);        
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