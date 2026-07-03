<?php
declare(strict_types=1);

require_once 'config.php';

function db_connect(): mysqli {
    static $conn;
    if (!isset($conn)) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            error_log('Database connection failed: ' . $conn->connect_error);
            die('Service temporarily unavailable. Please try again later.');
        }
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone = '+00:00'");
        ensure_database_schema($conn);
    }
    return $conn;
}

function ensure_database_schema(mysqli $conn): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $schema_changes = [
        'event_types' => [
            'price_cents' => "INT NOT NULL DEFAULT 0",
        ],
        'bookings' => [
            'payment_status' => "ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending'",
            'payment_provider' => "VARCHAR(50) DEFAULT NULL",
            'payment_reference' => "VARCHAR(255) DEFAULT NULL",
            'amount_cents' => "INT NOT NULL DEFAULT 0",
        ],
    ];

    foreach ($schema_changes as $table => $columns) {
        foreach ($columns as $column => $definition) {
            $exists_result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            if ($exists_result && $exists_result->num_rows === 0) {
                $conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
            if ($exists_result instanceof mysqli_result) {
                $exists_result->free();
            }
        }
    }
}

function stripe_api_request(string $endpoint, array $params = [], string $method = 'POST'): array {
    if (empty(STRIPE_SECRET_KEY)) {
        return ['error' => 'Stripe is not configured.'];
    }

    $url = 'https://api.stripe.com/v1/' . ltrim($endpoint, '/');
    $headers = [
        'Authorization: Bearer ' . STRIPE_SECRET_KEY,
        'Content-Type: application/x-www-form-urlencoded',
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        error_log('Stripe request failed: ' . $error);
        return ['error' => 'Unable to reach Stripe API.'];
    }

    $result = json_decode($response, true);
    if (!is_array($result)) {
        return ['error' => 'Invalid response from Stripe.'];
    }
    return $result;
}

function format_currency(int $amount_cents, string $currency = CURRENCY_CODE): string {
    $amount = number_format($amount_cents / 100, 2);
    return strtoupper($currency) . ' ' . $amount;
}

function validate_currency(string $currency): string {
    $currency = strtoupper(trim($currency));
    return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : CURRENCY_CODE;
}

function validate_email(?string $email): ?string {
    $email = filter_var(trim($email ?? ''), FILTER_VALIDATE_EMAIL);
    return $email !== false ? $email : null;
}

function validate_date(?string $date): ?string {
    if (empty($date)) return null;
    $d = DateTime::createFromFormat('Y-m-d', trim($date));
    return ($d && $d->format('Y-m-d') === trim($date)) ? $d->format('Y-m-d') : null;
}

function validate_time(?string $time): ?string {
    if (empty($time)) return null;
    $t = DateTime::createFromFormat('H:i:s', trim($time));
    if (!$t) $t = DateTime::createFromFormat('H:i', trim($time));
    return $t ? $t->format('H:i:s') : null;
}

function validate_name(?string $name): ?string {
    $name = trim($name ?? '');
    return (strlen($name) >= 2 && strlen($name) <= 100) ? $name : null;
}

function validate_phone(?string $phone): ?string {
    if (empty($phone)) return '';
    $phone = preg_replace('/[^0-9+\-\s\(\)]/', '', trim($phone ?? ''));
    return strlen($phone) <= 20 ? $phone : null;
}

function validate_timezone(string $tz): string {
    return in_array($tz, DateTimeZone::listIdentifiers()) ? $tz : 'UTC';
}

function e(?string $string): string {
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

function generate_token(): string {
    return bin2hex(random_bytes(32));
}

function hash_password(string $password): string {
    return password_hash($password, PASSWORD_ARGON2ID);
}

function verify_password(string $password, string $hash): bool {
    if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
        $new_hash = password_hash($password, PASSWORD_ARGON2ID);
        if (password_verify($password, $hash)) {
            $_SESSION['rehash_needed'] = $new_hash;
        }
    }
    return password_verify($password, $hash);
}

function generate_csrf_token(): string {
    start_secure_session();
    if (empty($_SESSION['csrf_token']) ||
        empty($_SESSION['csrf_token_time']) ||
        time() - $_SESSION['csrf_token_time'] > CSRF_TOKEN_LIFETIME) {
        $_SESSION['csrf_token'] = generate_token();
        $_SESSION['csrf_token_time'] = time();
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf_token(?string $token): bool {
    start_secure_session();
    if (empty($token) || empty($_SESSION['csrf_token'])) return false;
    return hash_equals($_SESSION['csrf_token'], $token ?? '');
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}

function start_secure_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', '1');
        ini_set('session.use_only_cookies', '1');
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
            ini_set('session.cookie_secure', '1');
        }
        ini_set('session.cookie_samesite', 'Strict');
        ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
        session_start();
    }
    if (!isset($_SESSION['created'])) {
        $_SESSION['created'] = time();
        $_SESSION['last_activity'] = time();
    } else {
        if (time() - $_SESSION['created'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['created'] = time();
        }
        if (time() - $_SESSION['last_activity'] > SESSION_LIFETIME) {
            session_destroy();
            header('Location: ' . BASE_URL . '/admin/');
            exit;
        }
        $_SESSION['last_activity'] = time();
    }
}

function require_auth(): void {
    start_secure_session();
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/admin/');
        exit;
    }
}

function require_admin(): void {
    require_auth();
    if (empty($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
        header('HTTP/1.1 403 Forbidden');
        die('Access denied.');
    }
}

function is_logged_in(): bool {
    start_secure_session();
    return !empty($_SESSION['user_id']);
}

function check_rate_limit(string $ip, string $action, ?int $max_attempts = null, ?int $window = null): bool {
    $max_attempts = $max_attempts ?? MAX_BOOKING_ATTEMPTS;
    $window = $window ?? RATE_LIMIT_WINDOW;
    $conn = db_connect();
    $clean = $conn->prepare("DELETE FROM rate_limits WHERE last_attempt < DATE_SUB(NOW(), INTERVAL ? SECOND)");
    $clean->bind_param("i", $window);
    $clean->execute();
    $stmt = $conn->prepare("SELECT attempt_count FROM rate_limits WHERE ip_address = ? AND action = ?");
    $stmt->bind_param("ss", $ip, $action);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        if ($row['attempt_count'] >= $max_attempts) return false;
        $upd = $conn->prepare("UPDATE rate_limits SET attempt_count = attempt_count + 1 WHERE ip_address = ? AND action = ?");
        $upd->bind_param("ss", $ip, $action);
        $upd->execute();
    } else {
        $ins = $conn->prepare("INSERT INTO rate_limits (ip_address, action) VALUES (?, ?)");
        $ins->bind_param("ss", $ip, $action);
        $ins->execute();
    }
    return true;
}

function local_to_utc(string $datetime_local, string $timezone): ?string {
    try {
        $dt = new DateTime($datetime_local, new DateTimeZone($timezone));
        $dt->setTimezone(new DateTimeZone('UTC'));
        return $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        error_log('Timezone conversion failed: ' . $e->getMessage());
        return null;
    }
}

function utc_to_local(string $datetime_utc, string $timezone): ?DateTime {
    try {
        $dt = new DateTime($datetime_utc, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone($timezone));
        return $dt;
    } catch (Exception $e) {
        error_log('Timezone conversion failed: ' . $e->getMessage());
        return null;
    }
}

function format_datetime_local(string $datetime_utc, string $timezone, string $format = 'l, F j, Y \\a\\t g:i A'): string {
    $dt = utc_to_local($datetime_utc, $timezone);
    return $dt ? $dt->format($format) : $datetime_utc;
}

function audit_log(string $action, ?string $entity_type = null, ?int $entity_id = null, ?string $old_values = null, ?string $new_values = null): void {
    $conn    = db_connect();
    $user_id = $_SESSION['user_id'] ?? null;
    $ip      = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua      = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
    $stmt = $conn->prepare("INSERT INTO audit_log
        (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ississss", $user_id, $action, $entity_type, $entity_id,
        $old_values, $new_values, $ip, $ua);
    $stmt->execute();
}

function cron_lock(string $name = 'mintbook', int $timeout = 3600): bool {
    $lock_file = sys_get_temp_dir() . '/' . $name . '.lock';
    $fp = fopen($lock_file, 'w');
    if (!$fp) {
        return false;
    }
    if (!flock($fp, LOCK_EX | LOCK_NB)) {
        fclose($fp);
        return false;
    }
    register_shutdown_function(function() use ($fp, $lock_file) {
        flock($fp, LOCK_UN);
        fclose($fp);
        @unlink($lock_file);
    });
    return true;
}

function ics_escape(string $str): string {
    $str = str_replace('\\', '\\\\', $str);
    $str = str_replace(',',  '\\,',  $str);
    $str = str_replace(';',  '\\;',  $str);
    $str = str_replace("\r\n", "\n", $str);
    $str = str_replace("\r",    "\n", $str);
    $str = str_replace("\n",    '\\n', $str);
    return $str;
}

function ics_fold(string $line): string {
    $line = rtrim($line);
    if (strlen($line) <= 75) return $line;
    $lines = [];
    while (strlen($line) > 75) {
        $lines[] = substr($line, 0, 75);
        $line = ' ' . substr($line, 75);
    }
    $lines[] = $line;
    return implode("\r\n", $lines);
}

function generate_ics(array $data, string $method = 'REQUEST', string $status = 'CONFIRMED'): string {
    $uid      = $data['ics_token'] . '@mintbrand.buzz';
    $dtstamp  = gmdate('Ymd\\THis\\Z');
    $dtstart  = gmdate('Ymd\\THis\\Z', strtotime($data['start_utc']));
    $dtend    = gmdate('Ymd\\THis\\Z', strtotime($data['end_utc']));
    $sequence = isset($data['sequence']) ? (int)$data['sequence'] : 0;

    $summary     = ics_escape($data['title']);
    $description = ics_escape($data['description'] ?? '');
    if (!empty($data['guest_name']))  $description .= '\\n\\nGuest: '  . ics_escape($data['guest_name']);
    if (!empty($data['guest_phone'])) $description .= '\\nPhone: '  . ics_escape($data['guest_phone']);
    if (!empty($data['notes']))       $description .= '\\nNotes: '  . ics_escape($data['notes']);
    $location = ics_escape($data['location'] ?? '');

    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//MintBook//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:' . $method,
        'BEGIN:VEVENT',
        'UID:' . $uid,
        'DTSTAMP:' . $dtstamp,
        'DTSTART:' . $dtstart,
        'DTEND:' . $dtend,
        ics_fold('SUMMARY:' . $summary),
        ics_fold('DESCRIPTION:' . $description),
        ics_fold('LOCATION:' . $location),
        'STATUS:' . $status,
        'SEQUENCE:' . $sequence,
        'ORGANIZER;CN=' . ics_escape($data['agent_name']) . ':mailto:' . $data['agent_email'],
        'ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE;CN=' . ics_escape($data['guest_name']) . ':mailto:' . $data['guest_email'],
        'BEGIN:VALARM',
        'ACTION:DISPLAY',
        'DESCRIPTION:Reminder',
        'TRIGGER:-PT15M',
        'END:VALARM',
        'END:VEVENT',
        'END:VCALENDAR',
    ];
    return implode("\r\n", $lines) . "\r\n";
}

function send_email(string $to, string $to_name, string $subject, string $html_body, string $text_body, array $attachments = [], ?string $reply_to = null, ?string $reply_name = null): bool {
    $from_address = SMTP_FROM;
    $from_name = SMTP_FROM_NAME;
    $to_header = $to_name ? sprintf('"%s" <%s>', str_replace('"', '\\"', $to_name), $to) : $to;
    $boundary = 'b1_' . md5((string)microtime(true));
    $alt_boundary = 'b2_' . md5((string)microtime(true));

    $headers = [
        'From: ' . $from_name . ' <' . $from_address . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
    ];

    if ($reply_to) {
        $headers[] = 'Reply-To: ' . ($reply_name ? sprintf('"%s" <%s>', str_replace('"', '\\"', $reply_name), $reply_to) : $reply_to);
    }

    $body = "--$boundary\r\n";
    $body .= "Content-Type: multipart/alternative; boundary=\"$alt_boundary\"\r\n\r\n";
    $body .= "--$alt_boundary\r\n";
    $body .= "Content-Type: text/plain; charset=\"UTF-8\"\r\n";
    $body .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
    $body .= $text_body . "\r\n\r\n";
    $body .= "--$alt_boundary\r\n";
    $body .= "Content-Type: text/html; charset=\"UTF-8\"\r\n";
    $body .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
    $body .= $html_body . "\r\n\r\n";
    $body .= "--$alt_boundary--\r\n";

    foreach ($attachments as $path => $name) {
        if (!is_readable($path)) {
            error_log('Unable to attach file: ' . $path);
            continue;
        }
        $attachment_content = chunk_split(base64_encode(file_get_contents($path)));
        $mime_type = mime_content_type($path) ?: 'application/octet-stream';
        $body .= "--$boundary\r\n";
        $body .= 'Content-Type: ' . $mime_type . '; name="' . basename($name) . '"\r\n';
        $body .= 'Content-Disposition: attachment; filename="' . basename($name) . '"\r\n';
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= $attachment_content . "\r\n";
    }

    $body .= "--$boundary--\r\n";

    if (!empty(SMTP_HOST) && !empty(SMTP_USER) && !empty(SMTP_PASS)) {
        $smtp_message = "Subject: " . $subject . "\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $body;
        if (send_via_smtp(SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, $from_address, $to, $smtp_message)) {
            return true;
        }
    }

    return mail($to_header, $subject, $body, implode("\r\n", $headers));
}

function send_via_smtp(string $host, int $port, string $username, string $password, string $from, string $to, string $message): bool {
    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host;
    $fp = @stream_socket_client($remote, $errno, $errstr, 30, STREAM_CLIENT_CONNECT);
    if (!$fp) {
        error_log('SMTP connect failed: ' . $errno . ' ' . $errstr);
        return false;
    }
    stream_set_timeout($fp, 30);

    if (!smtp_expect($fp, 220)) {
        fclose($fp);
        return false;
    }

    $domain = parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost';
    if (!smtp_command($fp, "EHLO $domain", 250)) {
        fclose($fp);
        return false;
    }

    if ($port === 587) {
        if (!smtp_command($fp, 'STARTTLS', 220) || !stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp);
            return false;
        }
        if (!smtp_command($fp, "EHLO $domain", 250)) {
            fclose($fp);
            return false;
        }
    }

    if (!smtp_command($fp, 'AUTH LOGIN', 334) || !smtp_command($fp, base64_encode($username), 334) || !smtp_command($fp, base64_encode($password), 235)) {
        fclose($fp);
        return false;
    }

    if (!smtp_command($fp, 'MAIL FROM:<' . $from . '>', 250) || !smtp_command($fp, 'RCPT TO:<' . $to . '>', 250)) {
        fclose($fp);
        return false;
    }

    if (!smtp_command($fp, 'DATA', 354)) {
        fclose($fp);
        return false;
    }

    fwrite($fp, $message . "\r\n.\r\n");
    if (!smtp_expect($fp, 250)) {
        fclose($fp);
        return false;
    }

    smtp_command($fp, 'QUIT', 221);
    fclose($fp);
    return true;
}

function smtp_command($fp, string $command, int $expected_code): bool {
    fwrite($fp, $command . "\r\n");
    return smtp_expect($fp, $expected_code);
}

function smtp_expect($fp, int $expected_code): bool {
    $response = '';
    while (($line = fgets($fp, 515)) !== false) {
        $response .= $line;
        if (preg_match('/^[0-9]{3}\s/', $line)) {
            break;
        }
    }
    return strpos($response, (string)$expected_code) === 0;
}

function set_flash(string $type, string $message): void {
    start_secure_session();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    start_secure_session();
    if (!empty($_SESSION['flash'])) { 
        $f = $_SESSION['flash']; 
        unset($_SESSION['flash']); 
        return $f; 
    }
    return null;
}

function show_flash(): string {
    $flash = get_flash();
    if ($flash) return '<div class="alert alert-' . e($flash['type']) . '">' . e($flash['message']) . '</div>';
    return '';
}

function url(string $path = ''): string {
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): never {
    header('Location: ' . url($path));
    exit;
}

function slugify(string $string): string {
    $slug = strtolower(trim($string));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-');
}
