<?php
// core/Auth.php — hardened admin session validation.

if (!function_exists('kimfresh_session_fingerprint')) {
    function kimfresh_session_fingerprint(): string
    {
        return hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
    }
}

if (!function_exists('kimfresh_destroy_session')) {
    function kimfresh_destroy_session(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?? '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => (bool)($params['secure'] ?? false),
                'httponly' => true,
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }
}

if (!function_exists('kimfresh_admin_session')) {
    function kimfresh_admin_session($conn): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['admin_id'])) {
            return null;
        }

        $now = time();
        $idleTimeout = max(300, (int)kimfresh_env('SESSION_IDLE_TIMEOUT', 3600));
        $maxLifetime = max($idleTimeout, (int)kimfresh_env('SESSION_MAX_LIFETIME', 43200));

        $fingerprint = kimfresh_session_fingerprint();
        if (!empty($_SESSION['admin_ua']) && !hash_equals((string)$_SESSION['admin_ua'], $fingerprint)) {
            kimfresh_destroy_session();
            return null;
        }

        if (!empty($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > $idleTimeout) {
            kimfresh_destroy_session();
            return null;
        }

        if (!empty($_SESSION['admin_login_time']) && ($now - (int)$_SESSION['admin_login_time']) > $maxLifetime) {
            kimfresh_destroy_session();
            return null;
        }

        $stmt = $conn->prepare("SELECT admin_id, name, email, is_superadmin, status
                                FROM admin WHERE admin_id = ? LIMIT 1");
        $adminId = (int)$_SESSION['admin_id'];
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || ($row['status'] ?? '') !== 'active') {
            kimfresh_destroy_session();
            return null;
        }

        // Trust the database, not a stale session copy, for identity and role.
        $_SESSION['admin_id'] = (int)$row['admin_id'];
        $_SESSION['admin_name'] = $row['name'];
        $_SESSION['admin_email'] = $row['email'];
        $_SESSION['is_superadmin'] = (int)$row['is_superadmin'];
        $_SESSION['admin_ua'] = $fingerprint;
        $_SESSION['last_activity'] = $now;
        if (empty($_SESSION['admin_login_time'])) {
            $_SESSION['admin_login_time'] = $now;
        }

        return $row;
    }
}

if (!function_exists('kimfresh_require_admin')) {
    function kimfresh_require_admin($conn, ?bool $superadminOnly = null): array
    {
        $admin = kimfresh_admin_session($conn);
        if (!$admin) {
            header('Location: /php-web/public/login');
            exit;
        }

        if ($superadminOnly === true && (int)$admin['is_superadmin'] !== 1) {
            http_response_code(403);
            echo '<h1>403 — Superadmin access required.</h1>';
            exit;
        }

        return $admin;
    }
}
