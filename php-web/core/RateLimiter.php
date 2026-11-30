<?php
// core/RateLimiter.php — database-backed fixed-window rate limiting.

require_once __DIR__ . '/Input.php';

if (!function_exists('kimfresh_client_ip')) {
    function kimfresh_client_ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (kimfresh_env_bool('TRUST_PROXY_HEADERS', false)) {
            $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
            if ($forwarded !== '') {
                $candidate = trim(explode(',', $forwarded)[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    $ip = $candidate;
                }
            }
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}

if (!function_exists('kimfresh_rate_limit')) {
    /**
     * Record a hit and report whether the caller is still within the limit.
     *
     * @return array{allowed:bool,retry_after:int,remaining:int}
     */
    function kimfresh_rate_limit($conn, string $bucket, string $identifier, int $max, int $windowSeconds): array
    {
        $max = max(1, $max);
        $windowSeconds = max(1, $windowSeconds);
        $identifier = substr(hash('sha256', $identifier), 0, 64);

        $sql = "INSERT INTO rate_limits (bucket, identifier, window_start, hits)
                VALUES (?, ?, NOW(), 1)
                ON DUPLICATE KEY UPDATE
                    hits = IF(window_start < (NOW() - INTERVAL {$windowSeconds} SECOND), 1, hits + 1),
                    window_start = IF(window_start < (NOW() - INTERVAL {$windowSeconds} SECOND), NOW(), window_start)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ss', $bucket, $identifier);
        $stmt->execute();
        $stmt->close();

        $check = $conn->prepare("SELECT hits, UNIX_TIMESTAMP(window_start) AS started_at
                                 FROM rate_limits WHERE bucket = ? AND identifier = ?");
        $check->bind_param('ss', $bucket, $identifier);
        $check->execute();
        $row = $check->get_result()->fetch_assoc();
        $check->close();

        $hits = (int)($row['hits'] ?? 1);
        $startedAt = (int)($row['started_at'] ?? time());
        $retryAfter = max(1, $startedAt + $windowSeconds - time());

        if (random_int(1, 50) === 1) {
            $conn->query("DELETE FROM rate_limits WHERE window_start < (NOW() - INTERVAL 1 DAY)");
        }

        return [
            'allowed'     => $hits <= $max,
            'retry_after' => $retryAfter,
            'remaining'   => max(0, $max - $hits),
        ];
    }
}

if (!function_exists('kimfresh_rate_limit_clear')) {
    function kimfresh_rate_limit_clear($conn, string $bucket, string $identifier): void
    {
        $identifier = substr(hash('sha256', $identifier), 0, 64);
        $stmt = $conn->prepare("DELETE FROM rate_limits WHERE bucket = ? AND identifier = ?");
        $stmt->bind_param('ss', $bucket, $identifier);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('kimfresh_rate_limit_or_fail')) {
    function kimfresh_rate_limit_or_fail($conn, string $bucket, int $max, int $windowSeconds, ?string $identifier = null): void
    {
        $identifier = $identifier ?? kimfresh_client_ip();
        $result = kimfresh_rate_limit($conn, $bucket, $identifier, $max, $windowSeconds);
        if (!$result['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . $result['retry_after']);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Too many requests. Please try again later.',
                'retry_after' => $result['retry_after'],
            ]);
            exit;
        }
    }
}
