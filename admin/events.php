<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$conn = db_connect();
$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare('SELECT * FROM event_types WHERE user_id = ? ORDER BY title');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

$page_title = 'Events';
include '../includes/admin_header.php';
?>
<div class="admin-layout">
    <aside class="sidebar">
        <h2>MintBook</h2>
        <nav>
            <a class="btn btn-sm" href="dashboard.php">Dashboard</a>
            <a class="btn btn-sm btn-secondary" href="events.php">Events</a>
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
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
                <h1>Event Types</h1>
                <a class="btn" href="event_edit.php">New Event</a>
            </div>
            <table class="data-table">
                <thead>
                    <tr><th>Title</th><th>Duration</th><th>Price</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo e($row['title']); ?><br><small><?php echo e($row['slug']); ?></small></td>
                            <td><?php echo intval($row['duration']); ?> min</td>
                            <td><?php echo e('USD ' . number_format(intval($row['price_cents']) / 100, 2)); ?></td>
                            <td><?php echo $row['is_active'] ? 'Active' : 'Inactive'; ?></td>
                            <td><a class="btn btn-sm" href="event_edit.php?id=<?php echo intval($row['id']); ?>">Edit</a></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>