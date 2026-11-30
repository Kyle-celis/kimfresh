<?php
// core/ApiAuth.php — opaque bearer-token authentication for the mobile API.

require_once __DIR__ . '/Input.php';

class ApiAuth
{
    public static function tokenFromRequest(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($header === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $header = $value;
                    break;
                }
            }
        }

        if (preg_match('/^Bearer\s+([A-Za-z0-9]{40,128})$/', trim((string)$header), $m)) {
            return $m[1];
        }
        return null;
    }

    public static function issue($conn, string $role, int $userId): string
    {
        $role = strtolower($role);
        if (!in_array($role, ['admin', 'driver', 'retailer'], true) || $userId <= 0) {
            throw new InvalidArgumentException('Invalid token identity.');
        }

        $days = max(1, (int)kimfresh_env('API_TOKEN_TTL_DAYS', 30));
        $expiresAt = date('Y-m-d H:i:s', time() + ($days * 86400));
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        $conn->query("DELETE FROM api_tokens WHERE expires_at < NOW()");
        $stmt = $conn->prepare("INSERT INTO api_tokens (role, user_id, token_hash, expires_at)
                                VALUES (?, ?, ?, ?)");
        $stmt->bind_param('siss', $role, $userId, $hash, $expiresAt);
        $stmt->execute();
        $stmt->close();

        return $token;
    }

    public static function authenticate($conn): ?array
    {
        $token = self::tokenFromRequest();
        if ($token === null) {
            return null;
        }

        $hash = hash('sha256', $token);
        $stmt = $conn->prepare("SELECT token_id, role, user_id, expires_at, last_used_at
                                FROM api_tokens WHERE token_hash = ? LIMIT 1");
        $stmt->bind_param('s', $hash);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || strtotime($row['expires_at']) < time()) {
            if ($row) {
                $del = $conn->prepare("DELETE FROM api_tokens WHERE token_id = ?");
                $del->bind_param('i', $row['token_id']);
                $del->execute();
            }
            return null;
        }

        $role = (string)$row['role'];
        $userId = (int)$row['user_id'];
        $status = null;

        if ($role === 'driver') {
            $check = $conn->prepare("SELECT account_status FROM driver WHERE driver_id = ?");
        } elseif ($role === 'retailer') {
            $check = $conn->prepare("SELECT account_status FROM retailer WHERE retailer_id = ?");
        } elseif ($role === 'admin') {
            $check = $conn->prepare("SELECT status AS account_status FROM admin WHERE admin_id = ?");
        } else {
            return null;
        }

        $check->bind_param('i', $userId);
        $check->execute();
        $account = $check->get_result()->fetch_assoc();
        $check->close();
        $status = $account['account_status'] ?? null;

        if ($status !== 'approved' && $status !== 'active') {
            $del = $conn->prepare("DELETE FROM api_tokens WHERE token_id = ?");
            $del->bind_param('i', $row['token_id']);
            $del->execute();
            return null;
        }

        // Avoid a write on every request; a refresh every 15 minutes is plenty.
        if (empty($row['last_used_at']) || strtotime($row['last_used_at']) < time() - 900) {
            $touch = $conn->prepare("UPDATE api_tokens SET last_used_at = NOW() WHERE token_id = ?");
            $touch->bind_param('i', $row['token_id']);
            $touch->execute();
            $touch->close();
        }

        return [
            'token_id' => (int)$row['token_id'],
            'role'     => $role,
            'id'       => $userId,
        ];
    }

    public static function require($conn, ?string $role = null): array
    {
        $identity = self::authenticate($conn);
        if ($identity === null) {
            http_response_code(401);
            header('WWW-Authenticate: Bearer realm="KimFresh API"');
            echo json_encode(['success' => false, 'message' => 'Authentication required.']);
            exit;
        }

        if ($role !== null && $identity['role'] !== $role) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have access to this resource.']);
            exit;
        }

        return $identity;
    }

    public static function optional($conn): ?array
    {
        return self::authenticate($conn);
    }

    public static function revokeAllFor($conn, string $role, int $userId): void
    {
        $stmt = $conn->prepare("DELETE FROM api_tokens WHERE role = ? AND user_id = ?");
        $stmt->bind_param('si', $role, $userId);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('api_json')) {
    function api_json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        // JSON_INVALID_UTF8_SUBSTITUTE keeps one malformed byte in a DB row from
        // turning the whole reply into an empty 200 body (json_encode returns
        // false). If encoding still fails, fail loudly with a JSON error.
        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($json === false) {
            error_log('[KimFresh API] json_encode failed: ' . json_last_error_msg());
            http_response_code(500);
            $json = '{"success":false,"message":"Response could not be encoded."}';
        }

        echo $json;
        exit;
    }
}

if (!function_exists('api_fail')) {
    function api_fail(string $message, int $status = 400): void
    {
        api_json(['success' => false, 'message' => $message], $status);
    }
}
