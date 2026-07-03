<?php
/**
 * Reminder Cron Job with lock protection
 */
require_once dirname(__FILE__) . '/../config.php';
require_once dirname(__FILE__) . '/../functions.php';

if (!cron_lock('mintbook_reminders')) {
    error_log('Reminder cron already running – exiting.');
    exit;
}

$conn = db_connect();

$stmt = $conn->prepare("SELECT br.*, b.guest_name, b.guest_email, b.guest_timezone,
    b.start_datetime_utc, b.status as booking_status,
    et.title, et.location, u.name as agent_name, u.email as agent_email
    FROM booking_reminders br
    JOIN bookings b ON br.booking_id = b.id
    JOIN event_types et ON b.event_type_id = et.id
    JOIN users u ON b.user_id = u.id
    WHERE br.status = 'pending'
    AND br.scheduled_at <= NOW()
    AND b.status = 'confirmed'
    ORDER BY br.scheduled_at
    LIMIT 50");
$stmt->execute();
$result = $stmt->get_result();

while ($r = $result->fetch_assoc()) {
    $display_time = format_datetime_local($r['start_datetime_utc'], $r['guest_timezone']);
    $html_body = '<p>Hello ' . e($r['guest_name']) . ',</p>\n'
        . '<p>Reminder for your upcoming appointment:</p>\n'
        . '<p><strong>' . e($r['title']) . '</strong><br>' . e($display_time) . '<br>Location: ' . e($r['location']) . '</p>';

    $sent = send_email($r['guest_email'], $r['guest_name'],
        'Reminder: ' . $r['title'] . ' — ' . $display_time,
        $html_body, strip_tags($html_body), array(),
        $r['agent_email'], $r['agent_name']);

    if ($sent) {
        $upd = $conn->prepare("UPDATE booking_reminders SET status = 'sent', sent_at = NOW() WHERE id = ?");
        $upd->bind_param("i", $r['id']);
        $upd->execute();
    } else {
        if ($r['retry_count'] >= 2) {
            $upd = $conn->prepare("UPDATE booking_reminders SET status = 'failed', retry_count = retry_count + 1 WHERE id = ?");
            $upd->bind_param("i", $r['id']);
            $upd->execute();
        } else {
            $upd = $conn->prepare("UPDATE booking_reminders SET retry_count = retry_count + 1, scheduled_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?");
            $upd->bind_param("i", $r['id']);
            $upd->execute();
        }
    }

    $log = $conn->prepare("INSERT INTO email_log (booking_id, reminder_id, email_type, sent_to, status) VALUES (?, ?, 'reminder', ?, ?)");
    $ls = $sent ? 'sent' : 'failed';
    $log->bind_param("iiss", $r['booking_id'], $r['id'], $r['guest_email'], $ls);
    $log->execute();
}
?>