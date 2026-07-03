<?php
declare(strict_types=1);
require_once 'functions.php';

$page_title = 'Payment Confirmation';
$session_id = trim($_GET['session_id'] ?? '');
$message = '';
$status = 'error';

if (!$session_id) {
    $message = 'Missing payment session information.';
} else {
    $session = stripe_api_request('checkout/sessions/' . urlencode($session_id), [], 'GET');
    if (!empty($session['error'])) {
        $message = 'Payment verification failed: ' . e($session['error']);
    } elseif (empty($session['id']) || $session['payment_status'] !== 'paid') {
        $message = 'Payment has not completed yet. Please return to the booking page.';
    } else {
        $booking_id = isset($session['metadata']['booking_id']) ? (int)$session['metadata']['booking_id'] : 0;
        if (!$booking_id) {
            $message = 'Unable to find booking for this payment session.';
        } else {
            $conn = db_connect();
            $stmt = $conn->prepare('SELECT b.*, et.title, et.description, et.location, u.name AS agent_name, u.email AS agent_email FROM bookings b JOIN event_types et ON b.event_type_id = et.id JOIN users u ON b.user_id = u.id WHERE b.id = ? AND b.payment_reference = ? LIMIT 1');
            $stmt->bind_param('is', $booking_id, $session_id);
            $stmt->execute();
            $booking = $stmt->get_result()->fetch_assoc();
            if (!$booking) {
                $message = 'Booking record not found or payment information does not match.';
            } else {
                if ($booking['status'] !== 'confirmed') {
                    $update = $conn->prepare("UPDATE bookings SET status = 'confirmed', payment_status = 'paid', updated_at = NOW() WHERE id = ?");
                    $update->bind_param('i', $booking_id);
                    $update->execute();

                    $start_dt = new DateTime($booking['start_datetime_utc'], new DateTimeZone('UTC'));
                    $reminder24 = (clone $start_dt)->modify('-24 hours')->format('Y-m-d H:i:s');
                    $reminder1 = (clone $start_dt)->modify('-1 hour')->format('Y-m-d H:i:s');
                    $stmt = $conn->prepare("INSERT INTO booking_reminders (booking_id, reminder_type, scheduled_at) VALUES (?, '24h', ?)");
                    $stmt->bind_param('is', $booking_id, $reminder24);
                    $stmt->execute();
                    $stmt = $conn->prepare("INSERT INTO booking_reminders (booking_id, reminder_type, scheduled_at) VALUES (?, '1h', ?)");
                    $stmt->bind_param('is', $booking_id, $reminder1);
                    $stmt->execute();
                }

                $ics = generate_ics([
                    'ics_token' => $booking['ics_token'],
                    'start_utc' => $booking['start_datetime_utc'],
                    'end_utc' => $booking['end_datetime_utc'],
                    'title' => $booking['title'],
                    'description' => $booking['description'],
                    'location' => $booking['location'],
                    'guest_name' => $booking['guest_name'],
                    'guest_email' => $booking['guest_email'],
                    'notes' => $booking['notes'] ?? '',
                    'agent_name' => $booking['agent_name'],
                    'agent_email' => $booking['agent_email'],
                ]);
                $ics_path = sys_get_temp_dir() . '/booking_' . $booking['ics_token'] . '.ics';
                file_put_contents($ics_path, $ics);

                $email_sent = send_email(
                    $booking['guest_email'],
                    $booking['guest_name'],
                    'Booking Confirmed',
                    '<p>Your payment has been received and your appointment is confirmed.</p>',
                    'Your payment has been received and your appointment is confirmed.',
                    [$ics_path => 'appointment.ics']
                );

                if (file_exists($ics_path)) {
                    @unlink($ics_path);
                }

                $status = 'success';
                $message = 'Thank you! Your payment was successful and your appointment is confirmed.';
                if (!$email_sent) {
                    $message .= ' We could not send the confirmation email right now, but your booking is confirmed.';
                }
            }
        }
    }
}
?>
<?php include 'includes/header.php'; ?>
<section class="booking-page">
    <div class="card">
        <h1><?php echo $status === 'success' ? 'Payment Confirmed' : 'Payment Error'; ?></h1>
        <p><?php echo e($message); ?></p>
        <?php if ($status === 'success'): ?>
            <p><a href="<?php echo e(url('')); ?>">Return to home</a></p>
        <?php else: ?>
            <p><a href="<?php echo e(url('book.php?u=' . urlencode((string)($_GET['u'] ?? '')) . '&e=' . urlencode($_GET['e'] ?? ''))); ?>">Return to booking page</a></p>
        <?php endif; ?>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
