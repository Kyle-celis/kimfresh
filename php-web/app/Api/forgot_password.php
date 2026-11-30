<?php
// Legacy endpoint path kept for older clients.
// Delegate to the shared implementation so OTPs are emailed, never logged.
require __DIR__ . '/../../public/api/forgot_password.php';
