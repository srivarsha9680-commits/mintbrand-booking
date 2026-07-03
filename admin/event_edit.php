<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$conn = db_connect();
$user_id = $_SESSION['user_id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$event = array(
    'slug' => '',
    'title' => '',
    'duration' => 30,
    'price_cents' => 49,
    'description' => '',
    'location' => '',
    'color' => '#0066cc',
    'buffer_before' => 0,
    'buffer_after' => 0,
    'min_notice_hours' => 24,
    'max_days_ahead' => 30,
    'is_active' => 1,
);

if ($id) {
    $stmt = $conn->prepare('SELECT * FROM event_types WHERE id = ? AND user_id = ?');
    $stmt->bind_param('ii', $id, $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        $event = $row;
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token.';
    } else {
        $event['slug'] = trim($_POST['slug']);
        $event['title'] = trim($_POST['title']);
        $event['duration'] = intval($_POST['duration']);
        $event['price_cents'] = intval(round(floatval(str_replace(',', '.', $_POST['price_cents'] ?? '0')) * 100));
        $event['description'] = trim($_POST['description']);
        $event['location'] = trim($_POST['location']);
        $event['color'] = trim($_POST['color']);
        $event['buffer_before'] = intval($_POST['buffer_before']);
        $event['buffer_after'] = intval($_POST['buffer_after']);
        $event['min_notice_hours'] = intval($_POST['min_notice_hours']);
        $event['max_days_ahead'] = intval($_POST['max_days_ahead']);
        $event['is_active'] = isset($_POST['is_active']) ? 1 : 0;

        if (!$event['title']) {
            $error = 'Title is required.';
        } else {
            if (!$event['slug']) {
                $event['slug'] = slugify($event['title']);
            }
            if ($id) {
                $stmt = $conn->prepare('UPDATE event_types SET slug = ?, title = ?, duration = ?, price_cents = ?, description = ?, location = ?, color = ?, buffer_before = ?, buffer_after = ?, min_notice_hours = ?, max_days_ahead = ?, is_active = ? WHERE id = ? AND user_id = ?');
                $stmt->bind_param('ssisssiiiiiiii', $event['slug'], $event['title'], $event['duration'], $event['price_cents'], $event['description'], $event['location'], $event['color'], $event['buffer_before'], $event['buffer_after'], $event['min_notice_hours'], $event['max_days_ahead'], $event['is_active'], $id, $user_id);
            } else {
                $stmt = $conn->prepare('INSERT INTO event_types (user_id, slug, title, duration, price_cents, description, location, color, buffer_before, buffer_after, min_notice_hours, max_days_ahead, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('ississiisiiii', $user_id, $event['slug'], $event['title'], $event['duration'], $event['price_cents'], $event['description'], $event['location'], $event['color'], $event['buffer_before'], $event['buffer_after'], $event['min_notice_hours'], $event['max_days_ahead'], $event['is_active']);
            }
            if ($stmt->execute()) {
                set_flash('success', 'Event saved successfully.');
                redirect('admin/events.php');
            }
            $error = 'Unable to save event. Please try again.';
        }
    }
}

$page_title = $id ? 'Edit Event' : 'New Event';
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
        <?php if ($error): ?>
            <div class="alert alert-danger" style="background:#ffe3e3;color:#922; padding:1rem;border-radius:12px;margin-bottom:1rem;">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>
        <div class="card">
            <h1><?php echo $id ? 'Edit Event' : 'New Event'; ?></h1>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <div class="form-group"><label>Slug</label><input name="slug" value="<?php echo e($event['slug']); ?>"></div>
                <div class="form-group"><label>Title</label><input name="title" value="<?php echo e($event['title']); ?>" required></div>
                <div class="form-group"><label>Duration (minutes)</label><input type="number" name="duration" value="<?php echo intval($event['duration']); ?>" required></div>
                <div class="form-group"><label>Price (USD)</label><input type="text" name="price_cents" value="<?php echo number_format($event['price_cents'] / 100, 2, '.', ''); ?>" required></div>
                <div class="form-group"><label>Description</label><textarea name="description"><?php echo e($event['description']); ?></textarea></div>
                <div class="form-group"><label>Location</label><input name="location" value="<?php echo e($event['location']); ?>"></div>
                <div class="form-group"><label>Color</label><input type="color" name="color" value="<?php echo e($event['color']); ?>"></div>
                <div class="form-group"><label>Buffer Before (minutes)</label><input type="number" name="buffer_before" value="<?php echo intval($event['buffer_before']); ?>"></div>
                <div class="form-group"><label>Buffer After (minutes)</label><input type="number" name="buffer_after" value="<?php echo intval($event['buffer_after']); ?>"></div>
                <div class="form-group"><label>Minimum Notice Hours</label><input type="number" name="min_notice_hours" value="<?php echo intval($event['min_notice_hours']); ?>"></div>
                <div class="form-group"><label>Max Days Ahead</label><input type="number" name="max_days_ahead" value="<?php echo intval($event['max_days_ahead']); ?>"></div>
                <div class="form-group"><label><input type="checkbox" name="is_active" <?php echo $event['is_active'] ? 'checked' : ''; ?>> Active</label></div>
                <button type="submit" class="btn">Save Event</button>
            </form>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>