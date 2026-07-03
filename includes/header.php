<?php
if (!defined('BASE_URL')) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

// Security headers (if not already set by web server)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff', true);
    header('X-XSS-Protection: 1; mode=block', true);
    header('X-Frame-Options: SAMEORIGIN', true);
    header('Referrer-Policy: strict-origin-when-cross-origin', true);
    // Note: Content-Security-Policy is set in .htaccess/nginx.conf for all responses
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Professional booking system">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) . ' | MintBook' : 'MintBook'; ?></title>
    <link rel="stylesheet" href="<?php echo url('assets/css/style.css'); ?>">
    <script src="<?php echo url('assets/js/theme.js'); ?>" defer></script>
</head>
<body>
<div class="container">
