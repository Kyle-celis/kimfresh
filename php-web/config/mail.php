<?php
// config/mail.php
// SMTP settings for OTP email delivery.
//
// Do not put real passwords in this file. Create config/mail.local.php
// (git-ignored) with your credentials, or set the environment variables below.
//
// Gmail example:
//   host       smtp.gmail.com
//   port       587
//   encryption tls
//   username   your-sender@gmail.com
//   password   a 16-character Gmail App Password (not your normal password)
//   from_email your-sender@gmail.com
//
// Brevo example:
//   host       smtp-relay.brevo.com
//   port       587
//   encryption tls
//   username   your Brevo SMTP login
//   password   your Brevo SMTP key
//   from_email the sender address you verified in Brevo

return [
    'host'       => getenv('KIMFRESH_SMTP_HOST') ?: 'smtp.gmail.com',
    'port'       => (int)(getenv('KIMFRESH_SMTP_PORT') ?: 587),
    'encryption' => getenv('KIMFRESH_SMTP_ENCRYPTION') ?: 'tls', // tls, ssl, or none
    'username'   => getenv('KIMFRESH_SMTP_USERNAME') ?: '',
    'password'   => getenv('KIMFRESH_SMTP_PASSWORD') ?: '',
    'from_email' => getenv('KIMFRESH_MAIL_FROM') ?: '',
    'from_name'  => getenv('KIMFRESH_MAIL_FROM_NAME') ?: 'KimFresh',
    'timeout'    => (int)(getenv('KIMFRESH_SMTP_TIMEOUT') ?: 15),
];
