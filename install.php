<?php
/**
 * MintBook Installer
 * Run once, script deletes itself after successful installation
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (error_reporting() === 0) {
        return true; // Respect the @ error suppression operator.
    }
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

function safe_unlink($path) {
    if (file_exists($path)) {
        @unlink($path);
    }
}

function connect_db($db_host, $db_user, $db_pass, $db_name, &$connect_error) {
    $connect_error = '';
    $socket = null;
    $attempts = [$db_host];
    $normalizedHost = strtolower($db_host);
    if ($normalizedHost === 'localhost') {
        $attempts[] = '127.0.0.1';
    } elseif ($normalizedHost === '127.0.0.1') {
        $attempts[] = 'localhost';
    }
    if (!preg_match('/:\d+$/', $db_host)) {
        $attempts[] = $db_host . ':3306';
        if ($normalizedHost === 'localhost') {
            $attempts[] = '127.0.0.1:3306';
        } elseif ($normalizedHost === '127.0.0.1') {
            $attempts[] = 'localhost:3306';
        }
    }
    $attempts = array_unique($attempts);

    $errors = [];
    mysqli_report(MYSQLI_REPORT_OFF);
    foreach ($attempts as $attemptHost) {
        $host = $attemptHost;
        $port = null;
        if (preg_match('/^([^:]+):(\d+)$/', $attemptHost, $matches)) {
            $host = $matches[1];
            $port = (int) $matches[2];
        }
        $mysqli = @mysqli_connect($host, $db_user, $db_pass, $db_name, $port, $socket);
        if ($mysqli) {
            return $mysqli;
        }
        $errors[$attemptHost] = mysqli_connect_error();
    }

    $error_lines = [];
    foreach ($errors as $host => $message) {
        $error_lines[] = "$host -> $message";
    }
    $connect_error = "Connection failed for the following host attempts:\n" . implode("\n", $error_lines) . "\n\nUse the database host value provided by your hosting control panel (often not 'localhost').";
    return null;
}

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error !== null) {
        echo '<pre style="color:#ff4444;background:#111;padding:1rem;border:1px solid #ff4444;">';
        echo 'PHP Fatal Error: ' . htmlspecialchars($error['message']) . "\n";
        echo 'File: ' . htmlspecialchars($error['file']) . "\n";
        echo 'Line: ' . htmlspecialchars($error['line']) . "\n";
        echo '</pre>';
    }
});

session_start();

$error = '';
$success = false;
$admin_password = '';
$admin_email = '';

// Check if already installed
if (file_exists('config.php') && filesize('config.php') > 100 && !isset($_GET['force'])) {
    die('MintBook is already installed. Delete config.php if you want to reinstall.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['install'])) {
    // Get form inputs
    $db_host              = trim($_POST['db_host']);
    $db_user              = trim($_POST['db_user']);
    $db_pass              = $_POST['db_pass'];
    $db_name              = trim($_POST['db_name']);
    $smtp_host            = trim($_POST['smtp_host']);
    $smtp_user            = trim($_POST['smtp_user']);
    $smtp_pass            = $_POST['smtp_pass'];
    $brevo_api_key        = trim($_POST['brevo_api_key'] ?? '');
    $stripe_secret_key    = trim($_POST['stripe_secret_key'] ?? '');
    $stripe_publishable_key = trim($_POST['stripe_publishable_key'] ?? '');
    $base_url             = rtrim(trim($_POST['base_url']), '/');
    $admin_email          = trim($_POST['admin_email']);
    $admin_name           = trim($_POST['admin_name']);

    // Basic validation
    if (!$db_host || !$db_user || !$db_name || !$smtp_host || !$smtp_user || !$smtp_pass || !$base_url || !$admin_email || !$admin_name) {
        $error = 'All fields except Brevo API key are required.';
    } elseif (!filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid admin email address.';
    } elseif (stripos($base_url, 'https://') !== 0) {
        $error = 'Base URL must start with https://.';
    } else {
        // Check required files
        if (!file_exists('config.template.php')) {
            $error = 'FATAL: config.template.php not found. Upload all files to server.';
        } elseif (!file_exists('functions.php')) {
            $error = 'FATAL: functions.php not found. Upload all files to server.';
        } else {
            // Read template
            $template = @file_get_contents('config.template.php');
            if (!$template) {
                $error = 'Could not read config.template.php. Check permissions.';
            } else {
                // Replace placeholders
                $config_content = str_replace(
                    ['{{DB_HOST}}', '{{DB_USER}}', '{{DB_PASS}}', '{{DB_NAME}}', 
                     '{{SMTP_HOST}}', '{{SMTP_USER}}', '{{SMTP_PASS}}', '{{BREVO_API_KEY}}', '{{STRIPE_SECRET_KEY}}', '{{STRIPE_PUBLISHABLE_KEY}}', '{{BASE_URL}}'],
                    [$db_host, $db_user, addcslashes($db_pass, "'\\"), $db_name, 
                     $smtp_host, $smtp_user, addcslashes($smtp_pass, "'\\"), $brevo_api_key, $stripe_secret_key, $stripe_publishable_key, $base_url],
                    $template
                );

                // Validate database connection before writing config.php
                $conn = connect_db($db_host, $db_user, $db_pass, $db_name, $connect_error);
                if (!$conn) {
                    $try_host = strtolower($db_host);
                    if ($try_host === 'localhost' || $try_host === '127.0.0.1') {
                        $alt_host = $try_host === 'localhost' ? '127.0.0.1' : 'localhost';
                        $conn = connect_db($alt_host, $db_user, $db_pass, $db_name, $connect_error);
                        if ($conn) {
                            $config_content = str_replace("'{$db_host}'", "'{$alt_host}'", $config_content);
                        }
                    }
                }

                if (!$conn instanceof mysqli || $conn->connect_errno) {
                    $error = 'Database connection failed: ' . ($connect_error ?: ($conn instanceof mysqli ? $conn->connect_error : 'Unknown error'));
                    safe_unlink('config.php');
                } else {
                    if (file_put_contents('config.php', $config_content) === false) {
                        $error = 'Could not write config.php. Check folder permissions.';
                    } else {
                        chmod('config.php', 0640);

                        // Load config and functions
                        require_once 'config.php';
                        require_once 'functions.php';

                        // Create schema
                        $schema_sql = "
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    name VARCHAR(100) NOT NULL,
    timezone VARCHAR(50) DEFAULT 'UTC',
    role ENUM('admin','agent') DEFAULT 'agent',
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS event_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    slug VARCHAR(50) NOT NULL UNIQUE,
    title VARCHAR(100) NOT NULL,
    duration INT NOT NULL,
    price_cents INT NOT NULL DEFAULT 0,
    description TEXT,
    location VARCHAR(255),
    color VARCHAR(7) DEFAULT '#0066cc',
    buffer_before INT DEFAULT 0,
    buffer_after INT DEFAULT 0,
    min_notice_hours INT DEFAULT 24,
    max_days_ahead INT DEFAULT 30,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_slug (slug),
    INDEX idx_user_active (user_id, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS availability (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    day_of_week TINYINT NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    is_available TINYINT(1) DEFAULT 1,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_day (user_id, day_of_week)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS availability_overrides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    override_date DATE NOT NULL,
    notes TEXT,
    start_time TIME,
    end_time TIME,
    is_blocked TINYINT(1) DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_date (user_id, override_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_type_id INT NOT NULL,
    user_id INT NOT NULL,
    guest_name VARCHAR(100) NOT NULL,
    guest_email VARCHAR(255) NOT NULL,
    guest_phone VARCHAR(20),
    start_datetime_utc DATETIME NOT NULL,
    end_datetime_utc DATETIME NOT NULL,
    guest_timezone VARCHAR(50) DEFAULT 'UTC',
    agent_timezone VARCHAR(50) DEFAULT 'UTC',
    status ENUM('pending','confirmed','cancelled','completed','no_show') DEFAULT 'confirmed',
    payment_status ENUM('pending','paid','failed') DEFAULT 'pending',
    payment_provider VARCHAR(50) DEFAULT NULL,
    payment_reference VARCHAR(255) DEFAULT NULL,
    amount_cents INT NOT NULL DEFAULT 0,
    notes TEXT,
    ics_token VARCHAR(64) UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (event_type_id) REFERENCES event_types(id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_lookup (user_id, start_datetime_utc, status),
    INDEX idx_token (ics_token),
    INDEX idx_guest_email (guest_email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_reminders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    reminder_type ENUM('24h','1h','15m','custom') NOT NULL,
    scheduled_at DATETIME NOT NULL,
    sent_at DATETIME,
    status ENUM('pending','sent','failed') DEFAULT 'pending',
    retry_count INT DEFAULT 0,
    FOREIGN KEY (booking_id) REFERENCES bookings(id),
    INDEX idx_pending (status, scheduled_at),
    INDEX idx_booking (booking_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS email_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT,
    reminder_id INT,
    email_type ENUM('confirmation','reminder','cancellation','reschedule') NOT NULL,
    sent_to VARCHAR(255),
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(50),
    error_message TEXT,
    INDEX idx_booking (booking_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rate_limits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45) NOT NULL,
    action VARCHAR(50) NOT NULL,
    attempt_count INT DEFAULT 1,
    first_attempt DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_attempt DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY idx_ip_action (ip_address, action),
    INDEX idx_cleanup (last_attempt)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(50),
    entity_id INT,
    old_values TEXT,
    new_values TEXT,
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    INDEX idx_entity (entity_type, entity_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_token (token_hash),
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB;
";

                        // Execute schema
                        if (!$conn->multi_query($schema_sql)) {
                            $error = 'Schema creation failed: ' . $conn->error;
                            safe_unlink('config.php');
                        } else {
                            // Consume all results safely
                            do {
                                if ($result = $conn->store_result()) {
                                    $result->free();
                                }
                            } while ($conn->more_results() && $conn->next_result());

                            // Create admin user
                            $admin_password = generate_token();
                            $admin_hash = hash_password($admin_password);
                            $tz = defined('DEFAULT_TIMEZONE') ? DEFAULT_TIMEZONE : 'UTC';

                            $stmt = $conn->prepare("INSERT INTO users (email, password_hash, name, role, timezone) VALUES (?, ?, ?, 'admin', ?)");
                            if (!$stmt) {
                                $error = 'Prepare failed: ' . $conn->error;
                                safe_unlink('config.php');
                            } else {
                                $stmt->bind_param("ssss", $admin_email, $admin_hash, $admin_name, $tz);
                                if (!$stmt->execute()) {
                                    $error = 'Failed to create admin user: ' . $conn->error;
                                    safe_unlink('config.php');
                                } else {
                                    $user_id = $stmt->insert_id;

                                    // Add default availability (Mon-Fri, 9-5)
                                    $avail_stmt = $conn->prepare("INSERT INTO availability (user_id, day_of_week, start_time, end_time, is_available) VALUES (?, ?, '09:00:00', '17:00:00', 1)");
                                    if ($avail_stmt) {
                                        for ($day = 1; $day <= 5; $day++) {
                                            $avail_stmt->bind_param("ii", $user_id, $day);
                                            $avail_stmt->execute();
                                        }
                                        $avail_stmt->close();
                                    }

                                    // Add sample event type
                                    $event_stmt = $conn->prepare("INSERT INTO event_types (user_id, slug, title, duration, price_cents, description, location) VALUES (?, 'customer-chat', 'Customer Chat', 30, 0, 'A 30-minute chat to discuss your needs.', 'https://zoom.us/j/your-meeting-id')");
                                    if ($event_stmt) {
                                        $event_stmt->bind_param("i", $user_id);
                                        $event_stmt->execute();
                                        $event_stmt->close();
                                    }

                                    $success = true;
                                }
                                $stmt->close();
                            }

                            if (!$success && isset($conn)) {
                                $conn->close();
                            } else {
                                register_shutdown_function(function () {
                                    safe_unlink(__FILE__);
                                });
                            }
                        }
                    }
                }
            }
        }
    }

    if (!$success) {
        safe_unlink('config.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MintBook Installer</title>
    <style>
        * { box-sizing: border-box; }
        body {
            background: #0d0d0d;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            color: #e0e0e0;
            padding: 2rem;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }
        .installer-card {
            max-width: 600px;
            width: 100%;
            background: #111;
            border: 1px solid #1e3a2f;
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 20px 35px -10px rgba(0,0,0,0.5);
        }
        h1 { color: #00ff88; font-size: 1.6rem; margin-top: 0; }
        p { color: #aaa; margin-bottom: 1.5rem; font-size: 0.95rem; }
        label { display: block; margin-top: 1rem; font-weight: 500; font-size: 0.9rem; }
        input, select {
            width: 100%;
            padding: 0.75rem;
            margin-top: 0.3rem;
            background: #0d0d0d;
            border: 1px solid #2a2a2a;
            border-radius: 8px;
            color: #fff;
            font-family: inherit;
        }
        input:focus, select:focus { outline: none; border-color: #00ff88; }
        button {
            margin-top: 1.5rem;
            background: #00ff88;
            color: #0d0d0d;
            border: none;
            border-radius: 40px;
            padding: 0.8rem 1.5rem;
            font-weight: bold;
            cursor: pointer;
            width: 100%;
            font-size: 1rem;
        }
        button:hover { background: #00dd77; }
        .error { background: #3a1010; border-left: 4px solid #ff4444; padding: 0.8rem; margin-bottom: 1rem; border-radius: 8px; font-size: 0.95rem; }
        .success { background: #103a1a; border-left: 4px solid #00ff88; padding: 0.8rem; margin-bottom: 1rem; border-radius: 8px; }
        pre { background: #0d0d0d; padding: 0.8rem; border-radius: 8px; overflow-x: auto; font-size: 0.8rem; color: #00ff88; margin: 0.5rem 0; }
        hr { border-color: #1e3a2f; margin: 1.5rem 0; }
        .note { font-size: 0.8rem; text-align: center; margin-top: 1.5rem; color: #666; }
    </style>
</head>
<body>
<div class="installer-card">
    <h1>🚀 MintBook Setup</h1>
    <p>Enter your database and email details to install MintBook.</p>

    <?php if ($error): ?>
        <div class="error"><strong>Error:</strong> <?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success">
            <strong>✅ Installation Complete!</strong>
            <p>Your admin account has been created. Save these credentials:</p>
            <pre>Email: <?php echo htmlspecialchars($admin_email); ?>
Password: <?php echo htmlspecialchars($admin_password); ?></pre>
            <p style="color: #aaa; font-size: 0.85rem;">This file will delete itself for security. Redirecting to admin panel...</p>
        </div>
        <script>
            setTimeout(function() {
                window.location.href = 'admin/';
            }, 3000);
        </script>
    <?php else: ?>
        <form method="POST" action="">
            <label>Database Host</label>
            <input type="text" name="db_host" value="sdb-l.hosting.stackcp.net" required>

            <label>Database Username</label>
            <input type="text" name="db_user" required>

            <label>Database Password</label>
            <input type="password" name="db_pass">

            <label>Database Name</label>
            <input type="text" name="db_name" required>

            <hr>

            <label>SMTP Host</label>
            <input type="text" name="smtp_host" placeholder="smtp-relay.brevo.com" value="smtp-relay.brevo.com" required>

            <label>SMTP Username</label>
            <input type="text" name="smtp_user" placeholder="e.g. your-email@domain.com" required>

            <label>SMTP Password</label>
            <input type="password" name="smtp_pass" required>

            <label>Brevo API Key (optional)</label>
            <input type="text" name="brevo_api_key" placeholder="Leave blank to use SMTP only">

            <label>Stripe Secret Key (optional)</label>
            <input type="text" name="stripe_secret_key" placeholder="sk_live_... or leave blank to configure later">

            <label>Stripe Publishable Key (optional)</label>
            <input type="text" name="stripe_publishable_key" placeholder="pk_live_... or leave blank to configure later">

            <hr>

            <label>Base URL</label>
            <input type="url" name="base_url" placeholder="https://mintbrand.buzz/booking" required>

            <label>Admin Email</label>
            <input type="email" name="admin_email" required>

            <label>Admin Name</label>
            <input type="text" name="admin_name" value="Administrator" required>

            <button type="submit" name="install">Install MintBook</button>

            <div class="note">
                After installation, this file will be deleted for security.<br>
                Installation creates database schema and your admin account.
            </div>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
