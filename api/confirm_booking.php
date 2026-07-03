<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (!check_rate_limit($ip, 'confirm_booking', 5, 3600)) {
    http_response_code(429);
    echo json_encode(['error' => 'Rate limit exceeded.']);
    exit;
}

start_secure_session();
$token = $_POST['csrf_token'] ?? '';
if (!validate_csrf_token($token)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token.']);
    exit;
}

$user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
$event_slug = trim($_POST['event_slug'] ?? '');
$utc_start = trim($_POST['utc_start'] ?? '');
$guest_name = validate_name($_POST['guest_name'] ?? '');
$guest_email = validate_email($_POST['guest_email'] ?? '');
$guest_phone = validate_phone($_POST['guest_phone'] ?? '');
$guest_timezone = validate_timezone(trim($_POST['guest_timezone'] ?? 'UTC'));
$notes = trim($_POST['notes'] ?? '');

if (!$user_id || !$event_slug || !$utc_start || !$guest_name || !$guest_email) {
    http_response_code(400);
    echo json_encode(['error' => 'All required fields must be completed.']);
    exit;
}

if (!DateTime::createFromFormat('Y-m-d H:i:s', $utc_start)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid booking time.']);
    exit;
}

$conn = db_connect();
$stmt = $conn->prepare("SELECT id, title, duration, location, description, buffer_before, buffer_after, min_notice_hours, max_days_ahead, price_cents FROM event_types WHERE user_id = ? AND slug = ? AND is_active = 1 LIMIT 1");
$stmt->bind_param('is', $user_id, $event_slug);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
if (!$event) {
    http_response_code(404);
    echo json_encode(['error' => 'Event type not found.']);
    exit;
}

if (isset($event['price_cents']) && (int)$event['price_cents'] > 0) {
    http_response_code(400);
    echo json_encode(['error' => 'This booking requires payment. Please use the checkout flow.']);
    exit;
}

$duration = (int)$event['duration'];
$buffer_before = (int)$event['buffer_before'];
$buffer_after = (int)$event['buffer_after'];
$event_id = (int)$event['id'];
$start_dt = new DateTime($utc_start, new DateTimeZone('UTC'));
$end_dt = (clone $start_dt)->modify("+{$duration} minutes");

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT start_datetime_utc, end_datetime_utc, buffer_before, buffer_after FROM bookings WHERE user_id = ? AND event_type_id = ? AND status IN ('confirmed','pending') AND NOT (end_datetime_utc <= ? OR start_datetime_utc >= ?)");
    $start_check = $start_dt->format('Y-m-d H:i:s');
    $end_check = $end_dt->format('Y-m-d H:i:s');
    $stmt->bind_param('iiss', $user_id, $event_id, $start_check, $end_check);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($existing as $booking) {
        $slot_start = $start_check;
        $slot_end = $end_check;
        $exists_start = $booking['start_datetime_utc'];
        $exists_end = $booking['end_datetime_utc'];
        if (overlaps($slot_start, $slot_end, $exists_start, $exists_end, $buffer_before, $buffer_after, (int)$booking['buffer_before'], (int)$booking['buffer_after'])) {
            throw new RuntimeException('The selected time slot is no longer available.');
        }
    }

    $ics_token = generate_token();
    $stmt = $conn->prepare("INSERT INTO bookings (event_type_id, user_id, guest_name, guest_email, guest_phone, start_datetime_utc, end_datetime_utc, guest_timezone, agent_timezone, status, payment_status, amount_cents, notes, ics_token, buffer_before, buffer_after) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed', 'paid', 0, ?, ?, ?, ?)");
    $agent_timezone = DEFAULT_TIMEZONE;
    $details = $start_dt->format('Y-m-d H:i:s');
    $end_details = $end_dt->format('Y-m-d H:i:s');
    $stmt->bind_param('iissssssssisii', $event_id, $user_id, $guest_name, $guest_email, $guest_phone, $details, $end_details, $guest_timezone, $agent_timezone, $notes, $ics_token, $buffer_before, $buffer_after);
    if (!$stmt->execute()) {
        throw new RuntimeException('Unable to save booking.');
    }

    $booking_id = $stmt->insert_id;
    $reminder24 = (clone $start_dt)->modify('-24 hours')->format('Y-m-d H:i:s');
    $stmt = $conn->prepare("INSERT INTO booking_reminders (booking_id, reminder_type, scheduled_at) VALUES (?, '24h', ?)");
    $stmt->bind_param('is', $booking_id, $reminder24);
    $stmt->execute();
    $reminder1 = (clone $start_dt)->modify('-1 hour')->format('Y-m-d H:i:s');
    $stmt = $conn->prepare("INSERT INTO booking_reminders (booking_id, reminder_type, scheduled_at) VALUES (?, '1h', ?)");
    $stmt->bind_param('is', $booking_id, $reminder1);
    $stmt->execute();

    $ics = generate_ics([
        'ics_token' => $ics_token,
        'start_utc' => $details,
        'end_utc' => $end_details,
        'title' => $event['title'],
        'description' => $event['description'],
        'location' => $event['location'],
        'guest_name' => $guest_name,
        'guest_email' => $guest_email,
        'notes' => $notes,
        'agent_name' => 'MintBook',
        'agent_email' => SMTP_FROM,
    ]);
    $ics_path = sys_get_temp_dir() . '/booking_' . $ics_token . '.ics';
    file_put_contents($ics_path, $ics);

    $email_sent = send_email($guest_email, $guest_name, 'Booking Confirmation', '<p>Your appointment is confirmed.</p>', 'Your appointment is confirmed.', [$ics_path => 'appointment.ics']);
    if (file_exists($ics_path)) {
        @unlink($ics_path);
    }

    if (!$email_sent) {
        throw new RuntimeException('Confirmation email could not be sent.');
    }

    $conn->commit();
    echo json_encode(['success' => true]);
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
    exit;
}

function overlaps(string $slotStart, string $slotEnd, string $existingStart, string $existingEnd, int $slotBefore, int $slotAfter, int $existingBefore, int $existingAfter): bool {
    $slotBegin = (new DateTime($slotStart, new DateTimeZone('UTC')))->modify("-{$slotBefore} minutes");
    $slotFinish = (new DateTime($slotEnd, new DateTimeZone('UTC')))->modify("+{$slotAfter} minutes");
    $existingBegin = (new DateTime($existingStart, new DateTimeZone('UTC')))->modify("-{$existingBefore} minutes");
    $existingFinish = (new DateTime($existingEnd, new DateTimeZone('UTC')))->modify("+{$existingAfter} minutes");
    return $slotBegin < $existingFinish && $slotFinish > $existingBegin;
}
