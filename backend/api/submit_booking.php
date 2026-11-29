<?php
// backend/api/submit_booking.php
declare(strict_types=1);

require_once __DIR__ . '/../middleware/require_customer.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/booking.php';

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';
$serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
$slotId = filter_var($_POST['slot_id'] ?? null, FILTER_VALIDATE_INT);
$date = $_POST['booking_date'] ?? '';
$timezone = new DateTimeZone('Asia/Jakarta');
$selectedDate = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone) : false;

if (!is_string($submittedToken) || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
    echo json_encode(['status' => 'error', 'message' => 'Form session expired. Please reload the page and try again.']);
    exit;
} elseif (!$serviceId || !$slotId || !is_string($date) || !$selectedDate || $selectedDate->format('Y-m-d') !== $date) {
    echo json_encode(['status' => 'error', 'message' => 'Please select an available service, date, and time.']);
    exit;
} elseif ($selectedDate < new DateTimeImmutable('today', $timezone)) {
    echo json_encode(['status' => 'error', 'message' => 'The selected date has already passed.']);
    exit;
}

try {
    $serviceStmt = $pdo->prepare("SELECT service_id FROM service WHERE service_id = :service_id AND status = 'active'");
    $serviceStmt->execute(['service_id' => $serviceId]);
    
    $slotStmt = $pdo->prepare("SELECT ts.slot_id, ts.is_available::text AS is_available, ts.slot_date, ts.start_time, ts.end_time
                               FROM time_slot ts
                               WHERE ts.slot_id = :slot_id AND ts.slot_date = CAST(:slot_date AS date)");
    $slotStmt->execute(['slot_id' => $slotId, 'slot_date' => $date]);
    $slot = $slotStmt->fetch(PDO::FETCH_ASSOC);
    $slotStart = $slot ? new DateTimeImmutable($date . ' ' . $slot['start_time'], $timezone) : null;
    $capacity = $slot ? getBookingHourCapacity($pdo, $date, $slot['start_time']) : null;

    if (!$serviceStmt->fetchColumn()) {
        echo json_encode(['status' => 'error', 'message' => 'The selected service is no longer available.']);
    } elseif (!$slot || !isBookableHourlySlot($slot) || $slot['is_available'] !== 'available' || !$capacity || $capacity['available_count'] <= 0 || $slotStart <= new DateTimeImmutable('now', $timezone)) {
        echo json_encode(['status' => 'error', 'message' => 'The selected time slot is no longer available. Please choose another time.']);
    } else {
        // Save the draft in the session and tell the frontend to redirect.
        $_SESSION['booking_draft'] = [
            'service_id' => (int) $serviceId,
            'slot_id' => (int) $slotId,
            'date' => $date,
        ];
        echo json_encode(['status' => 'success', 'redirect_url' => 'confirmation.php']);
    }
} catch (PDOException $e) {
    error_log('Booking draft validation error: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Failed to validate your reservation selection. Please try again.']);
}
