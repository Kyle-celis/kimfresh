<?php
// app/helpers/mailer.php
// Sends KimFresh verification / password-reset codes over SMTP.
// Works with Gmail, Brevo, Mailjet, or any standard SMTP relay.

function kimfresh_mail_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $config = require __DIR__ . '/../../config/mail.php';
    if (!is_array($config)) {
        $config = [];
    }

    // Optional local overrides (git-ignored). Keeps credentials out of source.
    $localConfig = __DIR__ . '/../../config/mail.local.php';
    if (is_file($localConfig)) {
        $overrides = require $localConfig;
        if (is_array($overrides)) {
            $config = array_replace($config, $overrides);
        }
    }

    return $config;
}

function kimfresh_last_mail_error(): string
{
    return (string)($GLOBALS['kimfresh_last_mail_error'] ?? '');
}

function kimfresh_mime_header(string $value): string
{
    $value = trim(preg_replace('/[\r\n]+/', ' ', $value));
    return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
}

/**
 * Send a 6-digit OTP email.
 *
 * @return bool true when the SMTP server accepted the message.
 */
function sendOTPEmail($toEmail, $name, $otp, $role = 'User'): bool
{
    $GLOBALS['kimfresh_last_mail_error'] = '';

    $config     = kimfresh_mail_config();
    $host       = trim((string)($config['host'] ?? ''));
    $port       = (int)($config['port'] ?? 587);
    $encryption = strtolower(trim((string)($config['encryption'] ?? 'tls')));
    $username   = trim((string)($config['username'] ?? ''));
    $password   = (string)($config['password'] ?? '');
    $fromEmail  = trim((string)($config['from_email'] ?? ''));
    $fromName   = trim((string)($config['from_name'] ?? 'KimFresh'));
    $timeout    = max(5, (int)($config['timeout'] ?? 15));

    $toEmail = trim((string)$toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        $GLOBALS['kimfresh_last_mail_error'] = 'Invalid recipient email address.';
        return false;
    }

    if ($fromEmail === '') {
        $fromEmail = $username;
    }
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $GLOBALS['kimfresh_last_mail_error'] = 'No valid sender email is configured.';
        return false;
    }
    if ($host === '' || $username === '' || $password === '') {
        $GLOBALS['kimfresh_last_mail_error'] = 'SMTP host, username, or password is not configured.';
        error_log('[KimFresh mail] ' . $GLOBALS['kimfresh_last_mail_error'] . ' See config/mail.local.php.');
        return false;
    }

    $safeName = trim(preg_replace('/[\r\n]+/', ' ', (string)$name));
    if ($safeName === '') {
        $safeName = 'there';
    }
    $roleLabel = preg_replace('/[^A-Za-z ]/', '', (string)$role) ?: 'KimFresh';

    // Keep the code visually separate so mail clients do not auto-link it.
    $displayOtp = trim(chunk_split((string)$otp, 3, ' '));
    $subject    = 'Your KimFresh verification code';

    $textBody = "Hello {$safeName},\r\n\r\n"
        . "Your KimFresh {$roleLabel} verification code is:\r\n\r\n"
        . "    {$otp}\r\n\r\n"
        . "This code expires in 10 minutes. Do not share it with anyone.\r\n\r\n"
        . "If you did not request this code, you can ignore this email.\r\n\r\n"
        . "KimFresh";

    $htmlBody = '<!doctype html><html><body style="margin:0;padding:0;background:#f4f6f4;font-family:Arial,Helvetica,sans-serif;color:#1f2933;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f4;padding:28px 12px;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:14px;padding:32px;">'
        . '<tr><td align="center" style="font-size:24px;font-weight:700;color:#1f7a3d;padding-bottom:8px;">KimFresh</td></tr>'
        . '<tr><td align="center" style="font-size:15px;color:#52606d;padding-bottom:24px;">Verification code</td></tr>'
        . '<tr><td style="font-size:15px;line-height:1.6;color:#1f2933;">Hello ' . htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8') . ',</td></tr>'
        . '<tr><td style="font-size:15px;line-height:1.6;color:#52606d;padding-top:10px;">Use this code to continue your KimFresh ' . htmlspecialchars(strtolower($roleLabel), ENT_QUOTES, 'UTF-8') . ' account:</td></tr>'
        . '<tr><td align="center" style="padding:24px 0;">'
        . '<div style="display:inline-block;background:#e8f5ec;border:1px solid #b7dfc4;border-radius:10px;padding:16px 22px;font-size:32px;letter-spacing:8px;font-weight:700;color:#155d31;">'
        . htmlspecialchars($displayOtp, ENT_QUOTES, 'UTF-8')
        . '</div></td></tr>'
        . '<tr><td style="font-size:14px;line-height:1.6;color:#52606d;">This code expires in <strong>10 minutes</strong>. Do not share it with anyone.</td></tr>'
        . '<tr><td style="font-size:13px;line-height:1.6;color:#7b8794;padding-top:24px;border-top:1px solid #e4e7eb;margin-top:20px;">If you did not request this code, you can ignore this email.</td></tr>'
        . '</table></td></tr></table></body></html>';

    $boundary = '=_KimFresh_' . bin2hex(random_bytes(16));
    $domain   = substr(strrchr($fromEmail, '@'), 1) ?: 'kimfresh.local';

    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: ' . kimfresh_mime_header($fromName) . ' <' . $fromEmail . '>',
        'To: <' . $toEmail . '>',
        'Subject: ' . kimfresh_mime_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'X-Mailer: KimFresh',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    $data = implode("\r\n", $headers) . "\r\n\r\n";
    $data .= "--{$boundary}\r\n";
    $data .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $data .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $data .= $textBody . "\r\n\r\n";
    $data .= "--{$boundary}\r\n";
    $data .= "Content-Type: text/html; charset=UTF-8\r\n";
    $data .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $data .= $htmlBody . "\r\n\r\n";
    $data .= "--{$boundary}--\r\n";

    $socket = null;
    try {
        $transport = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        $socket = @stream_socket_client(
            $transport . $host . ':' . $port,
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );
        if (!$socket) {
            throw new RuntimeException("Could not connect to {$host}:{$port} ({$errno} {$errstr}).");
        }
        stream_set_timeout($socket, $timeout);

        kimfresh_smtp_expect($socket, [220], 'server greeting');

        $ehloHost = 'kimfresh.local';
        kimfresh_smtp_command($socket, 'EHLO ' . $ehloHost, [250], 'EHLO');

        if ($encryption === 'tls') {
            kimfresh_smtp_command($socket, 'STARTTLS', [220], 'STARTTLS');
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Could not start TLS encryption.');
            }
            kimfresh_smtp_command($socket, 'EHLO ' . $ehloHost, [250], 'EHLO after STARTTLS');
        }

        kimfresh_smtp_command($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN');
        kimfresh_smtp_command($socket, base64_encode($username), [334], 'SMTP username');
        kimfresh_smtp_command($socket, base64_encode($password), [235], 'SMTP password');

        kimfresh_smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250], 'MAIL FROM');
        kimfresh_smtp_command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251], 'RCPT TO');
        kimfresh_smtp_command($socket, 'DATA', [354], 'DATA');

        // Dot-stuff lines beginning with "." per RFC 5321.
        $payload = preg_replace('/^\./m', '..', $data);
        if (!str_ends_with($payload, "\r\n")) {
            $payload .= "\r\n";
        }
        fwrite($socket, $payload . ".\r\n");
        kimfresh_smtp_expect($socket, [250], 'message body');

        @fwrite($socket, "QUIT\r\n");
        @fclose($socket);
        return true;
    } catch (Throwable $e) {
        if (is_resource($socket)) {
            @fwrite($socket, "QUIT\r\n");
            @fclose($socket);
        }
        $GLOBALS['kimfresh_last_mail_error'] = $e->getMessage();
        error_log('[KimFresh mail] ' . $e->getMessage());
        return false;
    }
}

function kimfresh_smtp_command($socket, string $command, array $expectedCodes, string $context): void
{
    if (@fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException("Could not send {$context} to the mail server.");
    }
    kimfresh_smtp_expect($socket, $expectedCodes, $context);
}

function kimfresh_smtp_expect($socket, array $expectedCodes, string $context): void
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        // A hyphen after the status code means more lines follow.
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;
        }
    }

    if ($response === '') {
        throw new RuntimeException("No response from the mail server during {$context}.");
    }

    $code = (int)substr($response, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        $clean = trim(preg_replace('/\s+/', ' ', $response));
        throw new RuntimeException("Mail server rejected {$context}: {$clean}");
    }
}
