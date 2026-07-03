<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$conn = db_connect();
$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid security token.');
        redirect('admin/overrides.php');
    }
    $date = trim($_POST['date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    if (!$date) {
        set_flash('error', 'Override date is required.');
    } else {
        $columns = [];
        $columnResult = $conn->query('SHOW COLUMNS FROM availability_overrides');
        if ($columnResult) {
            while ($col = $columnResult->fetch_assoc()) {
                $columns[$col['Field']] = true;
            }
        }

        $hasNotes = isset($columns['notes']);
        $hasBlocked = isset($columns['is_blocked']);
        $hasAvailable = isset($columns['is_available']);

        if ($hasNotes && $hasBlocked) {
            $sql = 'INSERT INTO availability_overrides (user_id, override_date, notes, is_blocked) VALUES (?, ?, ?, 1)';
            $types = 'iss';
            $params = [$user_id, $date, $notes];
        } elseif ($hasBlocked) {
            $sql = 'INSERT INTO availability_overrides (user_id, override_date, is_blocked) VALUES (?, ?, 1)';
            $types = 'is';
            $params = [$user_id, $date];
        } elseif ($hasNotes && $hasAvailable) {
            $sql = 'INSERT INTO availability_overrides (user_id, override_date, notes, is_available) VALUES (?, ?, ?, 0)';
            $types = 'iss';
            $params = [$user_id, $date, $notes];
        } elseif ($hasAvailable) {
            $sql = 'INSERT INTO availability_overrides (user_id, override_date, is_available) VALUES (?, ?, 0)';
            $types = 'is';
            $params = [$user_id, $date];
        } else {
            $sql = 'INSERT INTO availability_overrides (user_id, override_date) VALUES (?, ?)';
            $types = 'is';
            $params = [$user_id, $date];
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log('Override insert prepare failed: ' . $conn->error . ' SQL=' . $sql);
            set_flash('error', 'Could not save override.');
        } else {
            if ($types === 'iss') {
                $stmt->bind_param('iss', $user_id, $date, $notes);
            } else {
                $stmt->bind_param('is', $user_id, $date);
            }
            if ($stmt->execute()) {
                set_flash('success', 'Override saved.');
            } else {
                error_log('Override insert execute failed: ' . $stmt->error . ' SQL=' . $sql);
                set_flash('error', 'Could not save override.');
            }
        }
    }
    redirect('admin/overrides.php');
}

$stmt = $conn->prepare('SELECT * FROM availability_overrides WHERE user_id = ? ORDER BY override_date DESC');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

$page_title = 'Overrides';
include '../includes/admin_header.php';
?>
<div class="admin-layout">
    <aside class="sidebar">
        <h2>MintBook</h2>
        <nav>
            <a class="btn btn-sm" href="dashboard.php">Dashboard</a>
            <a class="btn btn-sm" href="events.php">Events</a>
            <a class="btn btn-sm" href="availability.php">Availability</a>
            <a class="btn btn-sm btn-secondary" href="overrides.php">Overrides</a>
            <a class="btn btn-sm" href="bookings.php">Bookings</a>
            <a class="btn btn-sm" href="settings.php">Settings</a>
            <a class="btn btn-sm" href="logout.php">Logout</a>
        </nav>
    </aside>
    <main class="main-content">
        <?php echo show_flash(); ?>
        <div class="card">
            <h1>Availability Overrides</h1>
            <form method="POST" style="margin-bottom:1.5rem;">
                <?php echo csrf_field(); ?>
                <div class="form-group"><label>Date</label><input type="date" name="date" required></div>
                <div class="form-group"><label>Notes</label><textarea name="notes"></textarea></div>
                <button type="submit" class="btn">Save Override</button>
            </form>
            <table class="data-table">
                <thead><tr><th>Date</th><th>Notes</th><th>Status</th></tr></thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo e($row['override_date']); ?></td>
                            <td><?php echo e($row['notes'] ?? ''); ?></td>
                            <td>
                                <?php
                                    if (isset($row['is_blocked'])) {
                                        echo $row['is_blocked'] ? 'Blocked' : 'Available';
                                    } elseif (isset($row['is_available'])) {
                                        echo $row['is_available'] ? 'Available' : 'Blocked';
                                    } else {
                                        echo 'Blocked';
                                    }
                                ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>