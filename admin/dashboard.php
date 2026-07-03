<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$conn = db_connect();
$user_id = $_SESSION['user_id'];

function fetch_user_count(mysqli $conn, string $sql, int $user_id): int {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('Dashboard count prepare failed: ' . $conn->error . ' SQL=' . $sql);
        return 0;
    }
    if (!$stmt->bind_param('i', $user_id)) {
        error_log('Dashboard count bind_param failed: ' . $stmt->error . ' SQL=' . $sql);
        return 0;
    }
    if (!$stmt->execute()) {
        error_log('Dashboard count execute failed: ' . $stmt->error . ' SQL=' . $sql);
        return 0;
    }
    $stmt->bind_result($total);
    if (!$stmt->fetch()) {
        return 0;
    }
    return intval($total);
}

$countBookings = fetch_user_count($conn, 'SELECT COUNT(*) AS total FROM bookings WHERE user_id = ?', $user_id);
$countEvents = fetch_user_count($conn, 'SELECT COUNT(*) AS total FROM event_types WHERE user_id = ?', $user_id);
$countOverrides = fetch_user_count($conn, 'SELECT COUNT(*) AS total FROM availability_overrides WHERE user_id = ?', $user_id);

$page_title = 'Dashboard';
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
            <a class="btn btn-sm" href="settings.php">Settings</a>
            <a class="btn btn-sm" href="logout.php">Logout</a>
        </nav>
    </aside>
    <main class="main-content">
        <?php echo show_flash(); ?>
        <div class="card">
            <h1>Welcome, <?php echo e($_SESSION['user_name']); ?></h1>
            <p style="margin-bottom: 1.5rem;">Quick summary of your MintBook account.</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;">
                <div class="card" style="background:var(--surface);">
                    <h3>Bookings</h3>
                    <p><?php echo intval($countBookings); ?></p>
                </div>
                <div class="card" style="background:var(--surface);">
                    <h3>Event types</h3>
                    <p><?php echo intval($countEvents); ?></p>
                </div>
                <div class="card" style="background:var(--surface);">
                    <h3>Overrides</h3>
                    <p><?php echo intval($countOverrides); ?></p>
                </div>
            </div>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>