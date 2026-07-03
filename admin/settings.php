<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$conn = db_connect();
$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare('SELECT * FROM users WHERE id = ?');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$timezones = DateTimeZone::listIdentifiers();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $timezone = trim($_POST['timezone'] ?? 'UTC');
        $password = trim($_POST['password'] ?? '');

        if (!$name) {
            $error = 'Name is required.';
        } else {
            if (!in_array($timezone, $timezones, true)) {
                $timezone = 'UTC';
            }
            if ($password) {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare('UPDATE users SET name = ?, timezone = ?, password = ? WHERE id = ?');
                $stmt->bind_param('sssi', $name, $timezone, $password_hash, $user_id);
            } else {
                $stmt = $conn->prepare('UPDATE users SET name = ?, timezone = ? WHERE id = ?');
                $stmt->bind_param('ssi', $name, $timezone, $user_id);
            }
            if ($stmt->execute()) {
                set_flash('success', 'Settings saved.');
                redirect('admin/settings.php');
            }
            $error = 'Could not update settings. Please try again.';
        }
    }
}

$page_title = 'Settings';
include '../includes/admin_header.php';
?>
<div class="admin-layout">
    <aside class="sidebar">
        <h2>MintBook</h2>
        <nav>
            <a class="btn btn-sm" href="dashboard.php">Dashboard</a>
            <a class="btn btn-sm" href="events.php">Events</a>
            <a class="btn btn-sm" href="availability.php">Availability</a>
            <a class="btn btn-sm" href="overrides.php">Overrides</a>
            <a class="btn btn-sm" href="bookings.php">Bookings</a>
            <a class="btn btn-sm btn-secondary" href="settings.php">Settings</a>
            <a class="btn btn-sm" href="logout.php">Logout</a>
        </nav>
    </aside>
    <main class="main-content">
        <?php if ($error): ?>
            <div class="alert alert-danger" style="background:#ffe3e3;color:#922; padding:1rem;border-radius:12px;margin-bottom:1rem;">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>
        <?php echo show_flash(); ?>
        <div class="card">
            <h1>Account Settings</h1>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <div class="form-group"><label>Name</label><input name="name" value="<?php echo e($user['name'] ?? ''); ?>" required></div>
                <div class="form-group"><label>Timezone</label>
                    <select name="timezone" required>
                        <?php foreach ($timezones as $zone): ?>
                            <option value="<?php echo e($zone); ?>" <?php echo ($user['timezone'] ?? 'UTC') === $zone ? 'selected' : ''; ?>><?php echo e($zone); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>New Password (leave blank to keep current)</label><input type="password" name="password"></div>
                <button type="submit" class="btn">Save Settings</button>
            </form>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>