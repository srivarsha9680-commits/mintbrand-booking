<?php
/**
 * Configuration with Environment Variable Support
 * 
 * This file loads environment variables from .env file if available.
 * In production, use your hosting provider's environment variable system.
 * 
 * PRODUCTION CHECKLIST:
 * ✓ Set all environment variables in your hosting control panel
 * ✓ Remove or secure .env file (use hosting provider's environment system)
 * ✓ Set ENVIRONMENT=production
 * ✓ Disable error_reporting to prevent info disclosure
 * ✓ Ensure logs directory is writable but not web-accessible
 */

// Load .env file if it exists (development only)
$env_file = dirname(__FILE__) . '/.env';
if (file_exists($env_file) && is_readable($env_file)) {
    $env_lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($env_lines as $line) {
        // Skip comments
        if (strpos(trim($line), '#') === 0) continue;
        
        // Parse KEY=VALUE
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, '\'" ');
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

// Helper function to get environment variables with fallback
function env(string $key, string $default = ''): string {
    return getenv($key) ?: $_ENV[$key] ?? $default;
}

// Database Configuration
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_USER', env('DB_USER', ''));
define('DB_PASS', env('DB_PASS', ''));
define('DB_NAME', env('DB_NAME', ''));

// SMTP Configuration
define('SMTP_HOST', env('SMTP_HOST', ''));
define('SMTP_PORT', (int)env('SMTP_PORT', '587'));
define('SMTP_USER', env('SMTP_USER', ''));
define('SMTP_PASS', env('SMTP_PASS', ''));
define('BREVO_API_KEY', env('BREVO_API_KEY', ''));
define('SMTP_FROM', env('SMTP_FROM', 'noreply@example.com'));
define('SMTP_FROM_NAME', env('SMTP_FROM_NAME', 'MintBook'));

// Payment Configuration
define('STRIPE_SECRET_KEY', env('STRIPE_SECRET_KEY', ''));
define('STRIPE_PUBLISHABLE_KEY', env('STRIPE_PUBLISHABLE_KEY', ''));
define('CURRENCY_CODE', env('CURRENCY_CODE', 'USD'));

// Application Configuration
define('BASE_URL', env('BASE_URL', 'https://example.com/booking'));
define('DEFAULT_TIMEZONE', env('DEFAULT_TIMEZONE', 'UTC'));
define('APP_NAME', env('APP_NAME', 'MintBook'));

// Security Configuration
define('CSRF_TOKEN_LIFETIME', (int)env('CSRF_TOKEN_LIFETIME', '3600'));
define('SESSION_LIFETIME', (int)env('SESSION_LIFETIME', '3600'));
define('MAX_LOGIN_ATTEMPTS', (int)env('MAX_LOGIN_ATTEMPTS', '5'));
define('LOGIN_LOCKOUT_MINUTES', (int)env('LOGIN_LOCKOUT_MINUTES', '15'));
define('MAX_BOOKING_ATTEMPTS', (int)env('MAX_BOOKING_ATTEMPTS', '5'));
define('RATE_LIMIT_WINDOW', (int)env('RATE_LIMIT_WINDOW', '3600'));

// Environment Mode
$is_production = env('ENVIRONMENT', 'production') === 'production';

// Error Reporting & Logging Configuration
if ($is_production) {
    // Production: Log errors but don't display them
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('error_log', dirname(__FILE__) . '/logs/php_errors.log');
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
} else {
    // Development: Show errors for debugging
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('error_log', dirname(__FILE__) . '/logs/php_errors.log');
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
}

// Set timezone
date_default_timezone_set(DEFAULT_TIMEZONE);

// Start output buffering for security headers
ob_start();

// Security: Prevent accessing this file directly
// Add this check at the start of sensitive files
if (!defined('MINTBOOK_LOADED')) {
    define('MINTBOOK_LOADED', true);
}

// Validate critical configuration in production
if ($is_production) {
    $missing = [];
    if (empty(DB_HOST)) $missing[] = 'DB_HOST';
    if (empty(DB_USER)) $missing[] = 'DB_USER';
    if (empty(DB_NAME)) $missing[] = 'DB_NAME';
    if (empty(BASE_URL)) $missing[] = 'BASE_URL';
    
    if (!empty($missing)) {
        error_log('CONFIGURATION ERROR: Missing required environment variables: ' . implode(', ', $missing));
        die('Application configuration error. Please contact system administrator.');
    }
}

// Optional: Log startup in debug mode
if (!$is_production) {
    error_log('Application started. Environment: development');
}
?>