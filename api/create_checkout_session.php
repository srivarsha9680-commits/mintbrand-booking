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
if (!check_rate_limit($ip, 'create_checkout', 10, 3600)) {
    http_response_code(429);
    echo json_encode(['error' => 'Rate limit exceeded. Try again later.']);
    exit;
}

start_secure_session();
if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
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
$stmt = $conn->prepare("SELECT id, title, duration, description, location, buffer_before, buffer_after, price_cents FROM event_types WHERE user_id = ? AND slug = ? AND is_active = 1 LIMIT 1");
$stmt->bind_param('is', $user_id, $event_slug);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
if (!$event) {
    http_response_code(404);
    echo json_encode(['error' => 'Event type not found.']);
    exit;
}

$price_cents = intval($event['price_cents']);
if ($price_cents <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'This booking is not configured for paid checkout.']);
    exit;
}

$duration = (int)$event['duration'];
$end_dt = (new DateTime($utc_start, new DateTimeZone('UTC')))->modify("+{$duration} minutes");

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT start_datetime_utc, end_datetime_utc, buffer_before, buffer_after FROM bookings WHERE user_id = ? AND event_type_id = ? AND status IN ('confirmed','pending') AND NOT (end_datetime_utc <= ? OR start_datetime_utc >= ?)");
    $start_check = $utc_start;
    $end_check = $end_dt->format('Y-m-d H:i:s');
    $stmt->bind_param('iiss', $user_id, $event['id'], $start_check, $end_check);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($existing as $booking) {
        if (overlaps($start_check, $end_check, $booking['start_datetime_utc'], $booking['end_datetime_utc'], (int)$event['buffer_before'], (int)$event['buffer_after'], (int)$booking['buffer_before'], (int)$booking['buffer_after'])) {
            throw new RuntimeException('The selected time slot is no longer available.');
        }
    }

    $ics_token = generate_token();
    $stmt = $conn->prepare("INSERT INTO bookings (event_type_id, user_id, guest_name, guest_email, guest_phone, start_datetime_utc, end_datetime_utc, guest_timezone, agent_timezone, status, payment_status, payment_provider, amount_cents, notes, ics_token, buffer_before, buffer_after) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', 'stripe', ?, ?, ?, ?, ?)");
    $agent_timezone = DEFAULT_TIMEZONE;
    $details = $utc_start;
    $end_details = $end_dt->format('Y-m-d H:i:s');
    $stmt->bind_param('iissssssssisii', $event['id'], $user_id, $guest_name, $guest_email, $guest_phone, $details, $end_details, $guest_timezone, $agent_timezone, $price_cents, $notes, $ics_token, (int)$event['buffer_before'], (int)$event['buffer_after']);
    if (!$stmt->execute()) {
        throw new RuntimeException('Unable to create booking reservation.');
    }

    $booking_id = $stmt->insert_id;

    $success_url = url('payment_success.php?session_id={CHECKOUT_SESSION_ID}');
    $cancel_url = url('book.php?u=' . urlencode((string)$user_id) . '&e=' . urlencode($event_slug));

    $price_description = trim($event['description'] ?? '') ?: $event['title'];
    $session = stripe_api_request('checkout/sessions', [
        'payment_method_types[]' => 'card',
        'mode' => 'payment',
        'line_items[0][price_data][currency]' => CURRENCY_CODE,
        'line_items[0][price_data][product_data][name]' => $event['title'],
        'line_items[0][price_data][product_data][description]' => substr($price_description, 0, 255),
        'line_items[0][price_data][unit_amount]' => $price_cents,
        'line_items[0][quantity]' => 1,
        'customer_email' => $guest_email,
        'success_url' => $success_url,
        'cancel_url' => $cancel_url,
        'metadata[booking_id]' => $booking_id,
    ]);

    if (!empty($session['error'])) {
        throw new RuntimeException($session['error']);
    }
    if (empty($session['id'])) {
        throw new RuntimeException('Stripe session creation failed.');
    }

    $session_id = $session['id'];
    $update = $conn->prepare('UPDATE bookings SET payment_reference = ? WHERE id = ?');
    $update->bind_param('si', $session_id, $booking_id);
    $update->execute();

    $conn->commit();
    echo json_encode(['success' => true, 'session_id' => $session_id, 'publishable_key' => STRIPE_PUBLISHABLE_KEY]);
    exit;
} catch (Throwable $e) {
    if ($conn->in_transaction) {
        $conn->rollback();
    }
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
