<?php
require_once '../config.php';
require_once '../functions.php';
require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    set_flash('error', 'Invalid booking ID');
    redirect('admin/bookings.php');
}

$conn = db_connect();
$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT b.*, et.title, et.location, u.name as agent_name, u.email as agent_email
    FROM bookings b
    JOIN event_types et ON b.event_type_id = et.id
    JOIN users u ON b.user_id = u.id
    WHERE b.id = ? AND b.user_id = ? AND b.status = 'confirmed'");
$stmt->bind_param('ii', $id, $user_id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
if (!$booking) {
    set_flash('error', 'Booking not found');
    redirect('admin/bookings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    $upd = $conn->prepare("UPDATE bookings SET status = 'cancelled', updated_at = NOW() WHERE id = ?");
    $upd->bind_param('i', $id);
    $upd->execute();

    $ics_data = array(
        'title' => $booking['title'],
        'description' => 'Cancelled: ' . $booking['title'],
        'location' => $booking['location'] ?? '',
        'agent_name' => $booking['agent_name'],
        'agent_email' => $booking['agent_email'],
        'guest_name' => $booking['guest_name'],
        'guest_email' => $booking['guest_email'],
        'start_utc' => $booking['start_datetime_utc'],
        'end_utc' => $booking['end_datetime_utc'],
        'ics_token' => $booking['ics_token'],
        'sequence' => 1,
    );
    $ics_content = generate_ics($ics_data, 'CANCEL', 'CANCELLED');
    $ics_temp = tempnam(sys_get_temp_dir(), 'ics_');
    file_put_contents($ics_temp, $ics_content);

    $html_body = '<p>Hello ' . e($booking['guest_name']) . ',</p>\n'
        . '<p>Your appointment has been cancelled by our team:</p>\n'
        . '<p><strong>' . e($booking['title']) . '</strong><br>'
        . e(format_datetime_local($booking['start_datetime_utc'], $booking['guest_timezone'])) . '</p>';

    send_email($booking['guest_email'], $booking['guest_name'],
        'Booking Cancelled: ' . $booking['title'], $html_body, strip_tags($html_body),
        array($ics_temp => 'cancellation.ics'), $booking['agent_email'], $booking['agent_name']);
    unlink($ics_temp);

    audit_log('admin_cancelled_booking', 'booking', $id);
    set_flash('success', 'Booking cancelled and guest notified');
    redirect('admin/bookings.php');
}

$page_title = 'Cancel Booking';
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
        <div class="card">
            <h1>Cancel Booking</h1>
            <div style="background:#f8f9fa;padding:20px;border-radius:12px;margin-bottom:20px;">
                <p><strong>Guest:</strong> <?php echo e($booking['guest_name']); ?> (<?php echo e($booking['guest_email']); ?>)</p>
                <p><strong>Event:</strong> <?php echo e($booking['title']); ?></p>
                <p><strong>When:</strong> <?php echo e(format_datetime_local($booking['start_datetime_utc'], $booking['guest_timezone'])); ?></p>
            </div>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <p>This will cancel the booking and email the guest. Continue?</p>
                <button type="submit" class="btn btn-danger">Yes, Cancel Booking</button>
                <a class="btn btn-secondary" href="bookings.php">No, Back to Bookings</a>
            </form>
        </div>
    </main>
</div>
<?php include '../includes/admin_footer.php'; ?>