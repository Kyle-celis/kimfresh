<?php /* Superadmin view &mdash; vars from SuperAdminController::index() */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Superadmin - Manage Admins</title>
    <link rel="stylesheet" href="/php-web/public/css/theme.css">
    <style>
        :root { --primary: #C34200; --primary-dark: #9a3400; }
        
        body { font-family: 'Nunito Sans', Arial, sans-serif; background: #F5F6FA; margin: 0; padding: 0; }
        
                .top-bar { background: #C34200; padding: 15px 40px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .top-bar h2 { margin: 0; font-size: 18px; color: white; }
        .top-bar .user-name { font-weight: 700; font-size: 14px; color: white; }
        .top-bar .user-info { display: flex; align-items: center; gap: 15px; }
        .logout-btn { background: white; color: #C34200; text-decoration: none; padding: 8px 16px; border-radius: 8px; font-weight: bold; font-size: 13px; }

        .container { max-width: 1000px; margin: 40px auto; padding: 0 20px; }
        
        .page-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .page-head h1 { margin: 0; font-size: 28px; color: #333; }
        .page-head p { margin: 5px 0 0 0; color: #777; font-size: 14px; }
        .btn-add { background: #C34200; color: white; padding: 10px 20px; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; transition: 0.2s; }
        .btn-add:hover { background: #9a3400; }
        
        .table-section { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 15px; font-size: 13px; color: #666; border-bottom: 1px solid #eee; font-weight: 700; background: #f8f9fa; }
        td { padding: 15px; border-bottom: 1px solid #f5f5f5; font-size: 13px; vertical-align: middle; }
        
        .status { padding: 4px 12px; font-size: 11px; font-weight: 700; border-radius: 20px; }
        .status.active { color: #15803d; background: #dcfce7; }
        .status.inactive { color: #666; background: #eee; }
        .status.superadmin { color: #800020; background: #fdf2f4; }

        .actions { display: flex; gap: 8px; align-items: center; }
        .btn-edit { padding: 7px 16px; font-size: 12px; font-weight: 700; color: #333; background: #fff; border: 1px solid #ddd; border-radius: 8px; cursor: pointer; }
        .btn-hide { padding: 7px 16px; font-size: 12px; font-weight: 700; color: #C34200; background: #fff; border: 1px solid #C34200; border-radius: 8px; cursor: pointer; }
        .btn-restore { padding: 7px 16px; font-size: 12px; font-weight: 700; color: #fff; background: #C34200; border: 1px solid #C34200; border-radius: 8px; cursor: pointer; }
        
        .log-btn { padding: 7px 16px; font-size: 12px; font-weight: 700; color: #333; background: #f8f9fa; border: 1px solid #ddd; border-radius: 8px; cursor: pointer; }
        .admin-log-row td { background: #fdfaf8; padding: 0; }
        .log-container { padding: 15px 20px; border-left: 3px solid #C34200; margin: 10px 0; background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
        .log-container h4 { margin: 0 0 10px 0; font-size: 13px; color: #C34200; }
        .log-container ul { list-style: none; padding: 0; margin: 0; font-size: 12px; }
        .log-container li { padding: 6px 0; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; }
        .log-container li:last-child { border-bottom: none; }

        .alert { padding: 12px; border-radius: 8px; margin-bottom: 20px; font-weight: bold; }
        .alert.error { background: #fee2e2; color: #991b1b; border: 1px solid #f87171; }
        .alert.success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }

        dialog { width: 90%; max-width: 400px; margin: auto; padding: 28px; border: none; border-radius: 18px; box-shadow: 0 20px 60px rgba(0,0,0,0.35); }
        dialog::backdrop { background: rgba(0,0,0,0.55); }
        dialog label { display: block; margin-bottom: 5px; font-size: 12px; font-weight: 700; color: #555;}
        dialog input { width: 100%; height: 40px; margin-bottom: 15px; padding: 0 14px; font-size: 13px; border: 1px solid #ddd; border-radius: 8px; outline: none; box-sizing: border-box; }
        dialog .name-row { display: flex; gap: 10px; }
        dialog .name-row input { flex: 1; }
        dialog .dialog-buttons { display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; }
        dialog .cancel-btn { padding: 10px 20px; background: #eee; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; }
        dialog .primary-btn { padding: 10px 20px; background: #C34200; color: white; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; }
    </style>
</head>
<body>

    <div class="top-bar">
        <div style="display: flex; align-items: center; gap: 15px;">
            <img src="/php-web/public/logo.png" alt="KimFresh" style="height: 35px;">
            <h2>Superadmin Portal</h2>
        </div>
        <div class="user-info">
            <span class="user-name"><?php echo htmlspecialchars($_SESSION['admin_name']); ?></span>
            <form method="POST" action="/php-web/public/logout" style="margin:0;"><?= csrf_field() ?><button type="submit" class="logout-btn" style="border:0;cursor:pointer;">Logout</button></form>
        </div>
    </div>

    <div class="container">
        <div class="page-head">
            <div>
                <h1>Manage Admins</h1>
                <p>View, edit, deactivate, and audit other admin accounts.</p>
            </div>
            <button class="btn-add" onclick="openCreateModal()">+ Add Admin</button>
        </div>

        <?php if(!empty($error_msg)): ?>
            <div class="alert error"><?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if(!empty($success_msg)): ?>
            <div class="alert success"><?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <section class="table-section">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $admins->fetch_assoc()): 
                        $isSuper = ($row['is_superadmin'] == 1);
                        $isActive = !isset($row['status']) || $row['status'] == 'active'; 
                    ?>
                        <tr>
                            <td><?php echo $row['admin_id']; ?></td>
                            <td><strong><?php echo htmlspecialchars($row['name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td>
                                <?php if($isSuper): ?>
                                    <span class="status superadmin">Superadmin</span>
                                <?php elseif($isActive): ?>
                                    <span class="status active">Active</span>
                                <?php else: ?>
                                    <span class="status inactive">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <button class="btn-edit" onclick='openAdminModal(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>)'>Edit</button>
                                    
                                    <?php if(!$isSuper): ?>
                                        <?php if($isActive): ?>
                                            <form method='POST' style='margin:0;'>
                                                <?= csrf_field() ?>
                                                <input type='hidden' name='target_admin' value='<?php echo $row['admin_id']; ?>'>
                                                <input type='hidden' name='new_status' value='inactive'>
                                                <button type='submit' name='toggle_status' class='btn-hide'>Deactivate</button>
                                            </form>
                                        <?php else: ?>
                                            <form method='POST' style='margin:0;'>
                                                <?= csrf_field() ?>
                                                <input type='hidden' name='target_admin' value='<?php echo $row['admin_id']; ?>'>
                                                <input type='hidden' name='new_status' value='active'>
                                                <button type='submit' name='toggle_status' class='btn-restore'>Activate</button>
                                            </form>
                                        <?php endif; ?>

                                        <button class="log-btn" onclick="toggleLogs(<?php echo $row['admin_id']; ?>)">Activity Logs</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>

                        <tr id="log-row-<?php echo $row['admin_id']; ?>" class="admin-log-row" style="display: none;">
                            <td colspan="5">
                                <div class="log-container">
                                    <h4>Recent Activity for <?php echo htmlspecialchars($row['name']); ?></h4>
                                    <?php
                                        $target_id = (int)$row['admin_id'];
                                        $logs = $logsByAdmin[$target_id] ?? [];
                                        if (!empty($logs)) {
                                            echo "<ul>";
                                            foreach ($logs as $log) {
                                                echo "<li><span>" . htmlspecialchars($log['action']) . "</span> <span style='color:#888;'>" . date('M d, g:i A', strtotime($log['timestamp'])) . "</span></li>";
                                            }
                                            echo "</ul>";
                                        } else {
                                            echo "<p style='font-size:12px; color:#777;'>No activity logs recorded for this admin yet.</p>";
                                        }
                                    ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </section>
    </div>

    <!-- CREATE ADMIN MODAL -->
    <dialog id="createModal">
        <h2 style="margin-bottom: 15px;">Add New Admin</h2>
        <form method="POST">
            <?= csrf_field() ?>
            <label>Full Name</label>
            <div class="name-row">
                <input type="text" name="first_name" placeholder="First Name" required>
                <input type="text" name="last_name" placeholder="Last Name" required>
            </div>
            
            <label>Email</label>
            <input type="email" name="new_email" placeholder="admin@kimfresh.com" required>
            
            <label>Password</label>
            <input type="password" name="new_password" placeholder="Create a strong password" required>
            
            <div class="dialog-buttons">
                <button type="button" class="cancel-btn" onclick="closeCreateModal()">Cancel</button>
                <button type="submit" name="create_admin" class="primary-btn">Create Admin</button>
            </div>
        </form>
    </dialog>

    <!-- EDIT ADMIN MODAL -->
    <dialog id="adminModal">
        <h2 style="margin-bottom: 15px;">Edit Admin</h2>
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="admin_id" id="form_admin_id">
            
            <label>Full Name</label>
            <input type="text" name="name" id="form_name" maxlength="50" required>
            
            <label>Email</label>
            <input type="email" name="email" id="form_email" maxlength="50" required>
            
            <div class="dialog-buttons">
                <button type="button" class="cancel-btn" onclick="closeAdminModal()">Cancel</button>
                <button type="submit" name="save_admin" class="primary-btn">Save Changes</button>
            </div>
        </form>
    </dialog>

    <script>
        function openCreateModal() {
            document.getElementById('createModal').showModal();
        }
        function closeCreateModal() {
            document.getElementById('createModal').close();
        }

        function openAdminModal(admin) {
            document.getElementById('form_admin_id').value = admin.admin_id;
            document.getElementById('form_name').value = admin.name;
            document.getElementById('form_email').value = admin.email;
            document.getElementById('adminModal').showModal();
        }

        function closeAdminModal() {
            document.getElementById('adminModal').close();
        }

        function toggleLogs(adminId) {
            const row = document.getElementById('log-row-' + adminId);
            if (row.style.display === 'none') {
                row.style.display = 'table-row';
            } else {
                row.style.display = 'none';
            }
        }
            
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
</body>
</html>


