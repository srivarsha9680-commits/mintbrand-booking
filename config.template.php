<?php
/**
 * MintBook Configuration Template
 * DO NOT EDIT MANUALLY – run install.php instead
 */

define('DB_HOST', '{{DB_HOST}}');
define('DB_USER', '{{DB_USER}}');
define('DB_PASS', '{{DB_PASS}}');
define('DB_NAME', '{{DB_NAME}}');

define('SMTP_HOST', '{{SMTP_HOST}}');
define('SMTP_PORT', 587);
define('SMTP_USER', '{{SMTP_USER}}');
define('SMTP_PASS', '{{SMTP_PASS}}');
define('BREVO_API_KEY', '{{BREVO_API_KEY}}');
define('SMTP_FROM', 'no-reply@example.com');
define('SMTP_FROM_NAME', 'MintBook');

define('STRIPE_SECRET_KEY', '{{STRIPE_SECRET_KEY}}');
define('STRIPE_PUBLISHABLE_KEY', '{{STRIPE_PUBLISHABLE_KEY}}');
define('CURRENCY_CODE', 'USD');

define('BASE_URL', '{{BASE_URL}}');
define('DEFAULT_TIMEZONE', 'UTC');
define('APP_NAME', 'MintBook');

define('CSRF_TOKEN_LIFETIME', 3600);
define('SESSION_LIFETIME', 3600);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_MINUTES', 15);
define('MAX_BOOKING_ATTEMPTS', 5);
define('RATE_LIMIT_WINDOW', 3600);

error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', dirname(__FILE__) . '/logs/php_errors.log');
ini_set('display_errors', 0);

date_default_timezone_set(DEFAULT_TIMEZONE);

ob_start();
?>