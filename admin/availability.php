<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$conn = db_connect();
$user_id = $_SESSION['user_id'];

$dayNames = array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid security token.');
        redirect('admin/availability.php');
    }
    $day = intval($_POST['day_of_week']);
    $start_time = validate_time($_POST['start_time'] ?? '');
    $end_time = validate_time($_POST['end_time'] ?? '');
    if ($day < 0 || $day > 6 || !$start_time || !$end_time) {
        set_flash('error', 'All availability fields are required.');
    } else {
        $stmt = $conn->prepare('INSERT INTO availability (user_id, day_of_week, start_time, end_time, is_available) VALUES (?, ?, ?, ?, 1)');
        $stmt->bind_param('isss', $user_id, $day, $start_time, $end_time);
        if ($stmt->execute()) {
            set_flash('success', 'Availability added.');
        } else {
            set_flash('error', 'Could not add availability.');
        }
    }
    redirect('admin/availability.php');
}

$stmt = $conn->prepare('SELECT * FROM availability WHERE user_id = ? ORDER BY day_of_week, start_time');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

$page_title = 'Availability';
include '../includes/admin_header.php';
?>
<div class="admin-layout">
    <aside class="sidebar">
        <h2>MintBook</h2>
        <nav>
            <a class="btn btn-sm" href="dashboard.php">Dashboard</a>
            <a class="btn btn-sm" href="events.php">Events</a>
            <a class="btn btn-sm btn-secondary" href="availability.php">Availability</a>
            <a class="btn btn-sm" href="overrides.php">Overrides</a>
            <a class="btn btn-sm" href="bookings.php">Bookings</a>
            <a class="btn btn-sm" href="settings.php">Settings</a>
            <a class="btn btn-sm" href="logout.php">Logout</a>
        </nav>
    </aside>
    <main class="main-content">
        <?php echo show_flash(); ?>
        <div class="card">
            <h1>Weekly Availability</h1>
            <form method="POST" style="margin-bottom:1.5rem;">
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label>Day of Week</label>
                    <select name="day_of_week">
                        <?php foreach ($dayNames as $idx => $label): ?>
                            <option value="<?php echo $idx; ?>"><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Start Time</label><input type="time" name="start_time" required></div>
                <div class="form-group"><label>End Time</label><input type="time" name="end_time" required></div>
                <button type="submit" class="btn">Add Availability</button>
            </form>
            <table class="data-table">
                <thead><tr><th>Day</th><th>Start</th><th>End</th></tr></thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo e($dayNames[$row['day_of_week']]); ?></td>
                            <td><?php echo e($row['start_time']); ?></td>
                            <td><?php echo e($row['end_time']); ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>