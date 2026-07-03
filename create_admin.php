<?php
/**
 * create_admin.php
 * Small helper to create an admin user when installer cannot run.
 * Upload to your booking directory, run once in browser, then delete.
 */

if (php_sapi_name() === 'cli') {
    echo "Please run this script from the browser.\n";
    exit;
}

if (!file_exists('config.php')) {
    die('config.php not found. Create or upload config.php first.');
}

require_once 'config.php';

function connect() {
    $mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($mysqli->connect_errno) {
        die('DB connect error: ' . htmlspecialchars($mysqli->connect_error));
    }
    return $mysqli;
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $name = trim($_POST['name'] ?? 'Administrator');
    $password = $_POST['password'] ?? '';

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Provide a valid email address.';
    } else {
        if (!$password) {
            $password = bin2hex(random_bytes(6)); // 12-char random
        }
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        $conn = connect();
        $stmt = $conn->prepare('INSERT INTO users (email, password_hash, name, role, timezone, is_active) VALUES (?, ?, ?, "admin", ?, 1)');
        if (!$stmt) {
            $message = 'Prepare failed: ' . htmlspecialchars($conn->error);
        } else {
            $tz = defined('DEFAULT_TIMEZONE') ? DEFAULT_TIMEZONE : 'UTC';
            $stmt->bind_param('ssss', $email, $hash, $name, $tz);
            if ($stmt->execute()) {
                $message = 'Admin created. Email: ' . htmlspecialchars($email) . ' Password: ' . htmlspecialchars($password) . '\nPlease delete create_admin.php after confirming login.';
            } else {
                $message = 'Execute failed: ' . htmlspecialchars($stmt->error);
            }
            $stmt->close();
        }
        $conn->close();
    }
}

?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Create Admin</title>
<style>body{font-family:system-ui,Segoe UI,Roboto,Arial;background:#111;color:#eee;padding:2rem}form{max-width:480px;background:#0f0f0f;padding:1.25rem;border-radius:10px;border:1px solid #222}label{display:block;margin:0.5rem 0 0.25rem}input[type=text],input[type=password]{width:100%;padding:0.5rem;background:#0a0a0a;border:1px solid #222;color:#eee;border-radius:6px}</style>
</head>
<body>
<h1>Create Admin</h1>
<?php if ($message): ?>
<pre style="background:#111;border:1px solid #333;padding:0.75rem;color:#cfc"><?= nl2br(htmlspecialchars($message)) ?></pre>
<?php endif; ?>
<form method="post">
    <label for="email">Admin email</label>
    <input id="email" name="email" type="text" required>
    <label for="name">Name</label>
    <input id="name" name="name" type="text" value="Administrator">
    <label for="password">Password (leave blank to auto-generate)</label>
    <input id="password" name="password" type="password">
    <div style="margin-top:1rem"><button type="submit">Create Admin</button></div>
</form>
</body>
</html>