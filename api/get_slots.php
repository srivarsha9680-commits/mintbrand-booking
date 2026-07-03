<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../functions.php';

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (!check_rate_limit($ip, 'get_slots', 30, 60)) {
    http_response_code(429);
    echo json_encode(['error' => 'Rate limit exceeded. Try again later.']);
    exit;
}

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$event_slug = trim($_GET['event_slug'] ?? '');
$date = trim($_GET['date'] ?? '');
$guest_timezone = validate_timezone(trim($_GET['timezone'] ?? 'UTC'));

if (!$user_id || !$event_slug || !$date) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required parameters.']);
    exit;
}

if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $date)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date format.']);
    exit;
}

$conn = db_connect();
$stmt = $conn->prepare("SELECT id, duration, title, buffer_before, buffer_after, min_notice_hours, max_days_ahead FROM event_types WHERE user_id = ? AND slug = ? AND is_active = 1 LIMIT 1");
$stmt->bind_param('is', $user_id, $event_slug);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
if (!$event) {
    http_response_code(404);
    echo json_encode(['error' => 'Event type not found.']);
    exit;
}

$event_id = (int)$event['id'];
$duration = (int)$event['duration'];
$buffer_before = (int)$event['buffer_before'];
$buffer_after = (int)$event['buffer_after'];
$min_notice = (int)$event['min_notice_hours'];
$max_days = (int)$event['max_days_ahead'];

$event_timezone = DEFAULT_TIMEZONE;
$booking_date = DateTime::createFromFormat('Y-m-d', $date, new DateTimeZone($event_timezone));
if (!$booking_date) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request date.']);
    exit;
}

$today = new DateTime('now', new DateTimeZone($event_timezone));
if ($booking_date < $today->modify("+{$min_notice} hours")) {
    echo json_encode(['slots' => []]);
    exit;
}

$zone = new DateTimeZone($event_timezone);
$workStart = (clone $booking_date)->setTime(9, 0);
$workEnd   = (clone $booking_date)->setTime(17, 0);

$slots = [];
$current = clone $workStart;
while ($current < $workEnd) {
    $slots[] = clone $current;
    $current->modify('+15 minutes');
}

// fetch existing bookings on the requested date
$rangeStart = (clone $booking_date)->setTime(0, 0);
$rangeEnd = (clone $booking_date)->setTime(23, 59, 59);
$rangeStartUtc = local_to_utc($rangeStart->format('Y-m-d H:i:s'), $event_timezone);
$rangeEndUtc = local_to_utc($rangeEnd->format('Y-m-d H:i:s'), $event_timezone);

$stmt = $conn->prepare("SELECT start_datetime_utc, end_datetime_utc, buffer_before, buffer_after FROM bookings WHERE user_id = ? AND event_type_id = ? AND status IN ('confirmed','pending') AND start_datetime_utc BETWEEN ? AND ?");
$stmt->bind_param('iiss', $user_id, $event_id, $rangeStartUtc, $rangeEndUtc);
$stmt->execute();
$existing = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

function overlaps(string $slotStart, string $slotEnd, string $existingStart, string $existingEnd, int $slotBefore, int $slotAfter, int $existingBefore, int $existingAfter): bool {
    $slotBegin = (new DateTime($slotStart, new DateTimeZone('UTC')))->modify("-{$slotBefore} minutes");
    $slotFinish = (new DateTime($slotEnd, new DateTimeZone('UTC')))->modify("+{$slotAfter} minutes");
    $existingBegin = (new DateTime($existingStart, new DateTimeZone('UTC')))->modify("-{$existingBefore} minutes");
    $existingFinish = (new DateTime($existingEnd, new DateTimeZone('UTC')))->modify("+{$existingAfter} minutes");
    return $slotBegin < $existingFinish && $slotFinish > $existingBegin;
}

$available = [];
foreach ($slots as $slot) {
    $slotStartUtc = local_to_utc($slot->format('Y-m-d H:i:s'), $event_timezone);
    $slotEndUtc = (clone $slot)->modify("+{$duration} minutes");
    $slotEndUtc = local_to_utc($slotEndUtc->format('Y-m-d H:i:s'), $event_timezone);

    if (!$slotStartUtc || !$slotEndUtc) {
        continue;
    }

    $conflict = false;
    foreach ($existing as $booking) {
        if (overlaps($slotStartUtc, $slotEndUtc, $booking['start_datetime_utc'], $booking['end_datetime_utc'], $buffer_before, $buffer_after, (int)$booking['buffer_before'], (int)$booking['buffer_after'])) {
            $conflict = true;
            break;
        }
    }
    if ($conflict) {
        continue;
    }

    $local = utc_to_local($slotStartUtc, $guest_timezone);
    if (!$local) {
        continue;
    }
    $available[] = [
        'utc_start' => $slotStartUtc,
        'local_display' => $local->format('l, F j, Y g:i A'),
    ];
}

echo json_encode(['slots' => $available]);
