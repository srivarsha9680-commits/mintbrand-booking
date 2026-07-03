<?php
declare(strict_types=1);
require_once 'functions.php';

$user_id = isset($_GET['u']) ? (int)$_GET['u'] : 0;
$event_slug = isset($_GET['e']) ? trim($_GET['e']) : '';
$page_title = 'Book an Appointment';

$event = null;
if ($user_id && $event_slug) {
    $conn = db_connect();
    $stmt = $conn->prepare('SELECT * FROM event_types WHERE user_id = ? AND slug = ? AND is_active = 1 LIMIT 1');
    $stmt->bind_param('is', $user_id, $event_slug);
    $stmt->execute();
    $event = $stmt->get_result()->fetch_assoc();
}

if (!$event) {
    http_response_code(404);
    include 'includes/header.php';
    echo '<section class="booking-page"><div class="card"><h1>Event not found</h1><p>The requested booking type could not be found or is not available.</p></div></section>';
    include 'includes/footer.php';
    exit;
}

$price_cents = intval($event['price_cents'] ?? 0);
$price_label = format_currency($price_cents);
$base_url = BASE_URL;
?>
<?php include 'includes/header.php'; ?>
<section class="booking-page">
    <h1><?php echo e($event['title']); ?></h1>
    <p><?php echo e($event['description']); ?></p>

    <form id="booking-form" class="card" method="POST" action="<?php echo url('api/confirm_booking.php'); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="user_id" value="<?php echo e((string)$user_id); ?>">
        <input type="hidden" name="event_slug" value="<?php echo e($event_slug); ?>">
        <input type="hidden" name="guest_timezone" id="guest_timezone" value="UTC">

        <div class="field-group">
            <label for="booking_date">Choose a Date</label>
            <select id="booking_date" name="booking_date" required>
                <option value="">Loading available dates…</option>
            </select>
        </div>

        <div class="field-group">
            <label for="slot_select">Available Time Slots</label>
            <select id="slot_select" name="utc_start" required>
                <option value="">Select a date first</option>
            </select>
        </div>

        <div class="field-group">
            <label for="guest_name">Your Name</label>
            <input type="text" id="guest_name" name="guest_name" required>
        </div>

        <div class="field-group">
            <label for="guest_email">Your Email</label>
            <input type="email" id="guest_email" name="guest_email" required>
        </div>

        <div class="field-group">
            <label for="guest_phone">Phone Number</label>
            <input type="tel" id="guest_phone" name="guest_phone">
        </div>

        <div class="field-group">
            <label for="notes">Notes (optional)</label>
            <textarea id="notes" name="notes" rows="4"></textarea>
        </div>

        <?php if ($price_cents > 0): ?>
            <div class="field-group">
                <label>Price</label>
                <div class="price-note"><?php echo e($price_label); ?> — payment is required to confirm this booking.</div>
            </div>
        <?php endif; ?>

        <button type="submit" id="submit-button"><?php echo $price_cents > 0 ? 'Pay & Book' : 'Confirm Booking'; ?></button>
        <div id="booking-message" class="form-message"></div>
    </form>
</section>
<script src="https://js.stripe.com/v3/"></script>
<script>
(function(){
    const guestTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    document.getElementById('guest_timezone').value = guestTimezone;
    const dateSelect = document.getElementById('booking_date');
    const slotSelect = document.getElementById('slot_select');
    const messageBox = document.getElementById('booking-message');
    const submitButton = document.getElementById('submit-button');
    const maxDaysAhead = <?php echo json_encode(max(1, (int)($event['max_days_ahead'] ?? 14))); ?>;

    function formatDateOption(date) {
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        const year = date.getFullYear();
        return `${year}-${month}-${day}`;
    }

    function formatDateLabel(date) {
        return date.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
    }

    function populateAvailableDates() {
        const today = new Date();
        const firstDate = new Date(today);
        firstDate.setDate(firstDate.getDate() + 1);

        dateSelect.innerHTML = '<option value="">Select a date</option>';
        for (let i = 0; i < Math.min(maxDaysAhead, 14); i += 1) {
            const optionDate = new Date(firstDate);
            optionDate.setDate(firstDate.getDate() + i);
            const option = document.createElement('option');
            option.value = formatDateOption(optionDate);
            option.textContent = formatDateLabel(optionDate);
            dateSelect.appendChild(option);
        }

        if (dateSelect.options.length > 1) {
            dateSelect.selectedIndex = 1;
            fetchSlots(dateSelect.value);
        }
    }

    populateAvailableDates();

    dateSelect.addEventListener('change', function() {
        if (!this.value) return;
        fetchSlots(this.value);
    });

    const priceCents = <?php echo json_encode($price_cents); ?>;

    document.getElementById('booking-form').addEventListener('submit', function(event) {
        event.preventDefault();
        submitButton.disabled = true;
        messageBox.textContent = priceCents > 0 ? 'Preparing your payment...' : 'Submitting your booking...';

        const formData = new FormData(this);
        if (priceCents > 0) {
            fetch('<?php echo url('api/create_checkout_session.php'); ?>', { method: 'POST', body: formData, credentials: 'same-origin' })
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        throw new Error(data.error || 'Unable to create payment session.');
                    }
                    if (!window.Stripe) {
                        throw new Error('Stripe.js not loaded.');
                    }
                    const stripe = Stripe(data.publishable_key);
                    return stripe.redirectToCheckout({ sessionId: data.session_id });
                })
                .then(result => {
                    if (result && result.error) {
                        throw new Error(result.error.message || 'Unable to redirect to payment.');
                    }
                })
                .catch(error => {
                    messageBox.textContent = error.message || 'A network error occurred. Please refresh and try again.';
                    messageBox.classList.add('error');
                })
                .finally(() => {
                    submitButton.disabled = false;
                });
            return;
        }

        fetch(this.action, { method: 'POST', body: formData, credentials: 'same-origin' })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    messageBox.textContent = 'Booking confirmed. You will receive a confirmation email shortly.';
                    messageBox.classList.add('success');
                    this.reset();
                    slotSelect.innerHTML = '<option value="">Select a date first</option>';
                } else {
                    messageBox.textContent = data.error || 'Unable to confirm booking. Please try again.';
                    messageBox.classList.add('error');
                }
            })
            .catch(() => {
                messageBox.textContent = 'A network error occurred. Please refresh and try again.';
                messageBox.classList.add('error');
            })
            .finally(() => {
                submitButton.disabled = false;
            });
    });

    function fetchSlots(date) {
        slotSelect.innerHTML = '<option>Loading slots…</option>';
        slotSelect.disabled = true;
        fetch('<?php echo url('api/get_slots.php'); ?>?user_id=' + encodeURIComponent('<?php echo e((string)$user_id); ?>') + '&event_slug=' + encodeURIComponent('<?php echo e($event_slug); ?>') + '&date=' + encodeURIComponent(date) + '&timezone=' + encodeURIComponent(guestTimezone), { credentials: 'same-origin' })
            .then(response => response.json())
            .then(data => {
                slotSelect.disabled = false;
                if (!data.slots || !data.slots.length) {
                    slotSelect.innerHTML = '<option value="">No available times. Try another date.</option>';
                    return;
                }
                slotSelect.innerHTML = '<option value="">Choose a time</option>';
                data.slots.forEach(slot => {
                    const option = document.createElement('option');
                    option.value = slot.utc_start;
                    option.textContent = slot.local_display;
                    slotSelect.appendChild(option);
                });
            })
            .catch(() => {
                slotSelect.disabled = false;
                slotSelect.innerHTML = '<option value="">Unable to load slots</option>';
            });
    }
})();
</script>
<?php include 'includes/footer.php'; ?>
