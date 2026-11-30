<?php
// core/Input.php — shared input validation and output escaping helpers.

if (!function_exists('kimfresh_text')) {
    function kimfresh_text($value, int $maxLength = 255): string
    {
        if (is_array($value) || is_object($value) || $value === null) {
            return '';
        }
        $value = (string)$value;
        // Drop control characters (including NUL) but keep normal whitespace.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $value = trim($value);
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $maxLength, 'UTF-8');
        }
        return substr($value, 0, $maxLength);
    }
}

if (!function_exists('kimfresh_email')) {
    function kimfresh_email($value): string
    {
        $email = strtolower(kimfresh_text($value, 254));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }
}

if (!function_exists('kimfresh_phone')) {
    function kimfresh_phone($value): string
    {
        $phone = preg_replace('/[^0-9+()\-\s]/', '', (string)$value) ?? '';
        return kimfresh_text($phone, 30);
    }
}

if (!function_exists('kimfresh_valid_password')) {
    function kimfresh_valid_password($password): bool
    {
        if (!is_string($password)) {
            return false;
        }
        $length = strlen($password);
        return $length >= 8
            && $length <= 72
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1;
    }
}

if (!function_exists('kimfresh_json_body')) {
    function kimfresh_json_body(): array
    {
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > 1024 * 1024) {
            http_response_code(413);
            echo json_encode(['success' => false, 'message' => 'Request body is too large.']);
            exit;
        }

        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid JSON body.']);
            exit;
        }
        return $data;
    }
}

if (!function_exists('e')) {
    function e($value): string
    {
        if (is_array($value) || is_object($value)) {
            return '';
        }
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('kimfresh_otp_hash')) {
    function kimfresh_otp_hash(string $otp): string
    {
        return hash('sha256', 'kimfresh-otp|' . $otp);
    }
}

if (!function_exists('kimfresh_otp_matches')) {
    function kimfresh_otp_matches(?string $stored, string $provided): bool
    {
        if ($stored === null || $stored === '' || $provided === '') {
            return false;
        }
        // Accept hashed OTPs and legacy plaintext codes from existing accounts.
        return hash_equals($stored, kimfresh_otp_hash($provided))
            || hash_equals($stored, $provided);
    }
}
