<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$conn = db_connect();
$user_id = $_SESSION['user_id'];

$valid_statuses = array('all', 'pending', 'confirmed', 'cancelled', 'completed', 'no_show');
$status_filter = isset($_GET['status']) && in_array($_GET['status'], $valid_statuses)
    ? $_GET['status'] : 'all';

$sql = 'SELECT b.*, et.title FROM bookings b JOIN event_types et ON b.event_type_id = et.id WHERE b.user_id = ?';
$params = array($user_id);
$types = 'i';
if ($status_filter !== 'all') {
    $sql .= ' AND b.status = ?';
    $params[] = $status_filter;
    $types .= 's';
}
$sql .= ' ORDER BY b.start_datetime_utc DESC';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$page_title = 'Bookings';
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
            <a class="btn btn-sm btn-secondary" href="bookings.php">Bookings</a>
            <a class="btn btn-sm" href="settings.php">Settings</a>
            <a class="btn btn-sm" href="logout.php">Logout</a>
        </nav>
    </aside>
    <main class="main-content">
        <?php echo show_flash(); ?>
        <div class="card">
            <h1>Bookings</h1>
            <div style="margin-bottom:1rem;">
                <?php foreach ($valid_statuses as $s): ?>
                    <a class="btn btn-sm<?php echo $status_filter === $s ? ' btn-success' : ''; ?>" href="?status=<?php echo e($s); ?>"><?php echo ucfirst($s); ?></a>
                <?php endforeach; ?>
            </div>
            <table class="data-table">
                <thead>
                    <tr><th>Guest</th><th>Event</th><th>When</th><th>Amount</th><th>Payment</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo e($row['guest_name']); ?><br><small><?php echo e($row['guest_email']); ?></small></td>
                            <td><?php echo e($row['title']); ?></td>
                            <td><?php echo e(format_datetime_local($row['start_datetime_utc'], $row['guest_timezone'])); ?><br><small><?php echo e($row['guest_timezone']); ?></small></td>
                            <td><?php echo e('USD ' . number_format(intval($row['amount_cents']) / 100, 2)); ?></td>
                            <td><?php echo e($row['payment_status'] ?? 'n/a'); ?></td>
                            <td><span class="status-badge status-<?php echo e($row['status']); ?>"><?php echo e($row['status']); ?></span></td>
                            <td>
                                <?php if ($row['status'] === 'confirmed'): ?>
                                    <a class="btn btn-sm btn-danger" href="cancel_booking.php?id=<?php echo intval($row['id']); ?>">Cancel</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>