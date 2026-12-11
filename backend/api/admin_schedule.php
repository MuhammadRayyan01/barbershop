<?php
declare(strict_types=1);

require_once __DIR__ . '/../middleware/require_admin_api.php';
require_once __DIR__ . '/../config/booking.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$timezone = new DateTimeZone(BOOKING_TIMEZONE);
$today = new DateTimeImmutable('today', $timezone);
$currentMonthStart = $today->modify('first day of this month');

$monthInput = $_GET['month'] ?? $today->format('Y-m');
$monthStart = is_string($monthInput)
    ? DateTimeImmutable::createFromFormat('!Y-m', $monthInput, $timezone)
    : false;

if (!$monthStart || $monthStart->format('Y-m') !== $monthInput) {
    $monthStart = $currentMonthStart;
}

if ($monthStart < $currentMonthStart) {
    $monthStart = $currentMonthStart;
}

// Guard against arbitrary far-future months generating excessive rows.
$maxMonthStart = $currentMonthStart->modify('+12 months');
if ($monthStart > $maxMonthStart) {
    $monthStart = $maxMonthStart;
}

$monthEnd = $monthStart->modify('first day of next month');

try {
    $generationDate = $monthStart < $today ? $today : $monthStart;
    while ($generationDate < $monthEnd) {
        ensureTimeSlotsForDate($pdo, $generationDate->format('Y-m-d'));
        $generationDate = $generationDate->modify('+1 day');
    }

    $stmt = $pdo->prepare("WITH hourly_slots AS (
            SELECT slot_date, MIN(slot_id)::integer AS slot_id,
                   MIN(start_time) AS start_time, MAX(end_time) AS end_time
            FROM time_slot
            WHERE slot_date >= CAST(:month_start AS date)
              AND slot_date < CAST(:month_end AS date)
              AND EXTRACT(MINUTE FROM start_time) = 0
              AND end_time = (start_time + INTERVAL '60 minutes')::time
            GROUP BY slot_date, start_time
        ), hour_settings AS (
            SELECT slot_date, EXTRACT(HOUR FROM start_time)::integer AS hour_num,
                   BOOL_AND(is_available::text = 'available') AS is_available,
                   COALESCE(MIN(booking_capacity), CAST(:slot_capacity AS smallint))::integer AS capacity
            FROM time_slot
            WHERE slot_date >= CAST(:settings_start AS date)
              AND slot_date < CAST(:settings_end AS date)
            GROUP BY slot_date, EXTRACT(HOUR FROM start_time)
        ), reservation_counts AS (
            SELECT ts.slot_date, EXTRACT(HOUR FROM ts.start_time)::integer AS hour_num,
                   COUNT(*)::integer AS booked_count
            FROM reservation r
            INNER JOIN time_slot ts ON ts.slot_id = r.slot_id
            WHERE r.reservation_status = 'active'
              AND ts.slot_date >= CAST(:reservation_start AS date)
              AND ts.slot_date < CAST(:reservation_end AS date)
            GROUP BY ts.slot_date, EXTRACT(HOUR FROM ts.start_time)
        ), hold_counts AS (
            SELECT ts.slot_date, EXTRACT(HOUR FROM ts.start_time)::integer AS hour_num,
                   COUNT(*)::integer AS held_count
            FROM booking_hold bh
            INNER JOIN time_slot ts ON ts.slot_id = bh.slot_id
            WHERE bh.hold_status = 'active'
              AND bh.expires_at > CURRENT_TIMESTAMP
              AND ts.slot_date >= CAST(:hold_start AS date)
              AND ts.slot_date < CAST(:hold_end AS date)
            GROUP BY ts.slot_date, EXTRACT(HOUR FROM ts.start_time)
        )
        SELECT hs.slot_id,
               hs.slot_date::text AS slot_date,
               to_char(hs.start_time, 'HH24:MI') AS start_time,
               to_char(hs.end_time, 'HH24:MI') AS end_time,
               CASE WHEN cfg.is_available THEN 'available' ELSE 'not available' END AS is_available,
               cfg.capacity,
               (COALESCE(rc.booked_count, 0) + COALESCE(hc.held_count, 0))::integer AS booked_count
        FROM hourly_slots hs
        INNER JOIN hour_settings cfg
            ON cfg.slot_date = hs.slot_date
           AND cfg.hour_num = EXTRACT(HOUR FROM hs.start_time)::integer
        LEFT JOIN reservation_counts rc
            ON rc.slot_date = hs.slot_date
           AND rc.hour_num = cfg.hour_num
        LEFT JOIN hold_counts hc
            ON hc.slot_date = hs.slot_date
           AND hc.hour_num = cfg.hour_num
        ORDER BY hs.slot_date, hs.start_time");

    $stmt->execute([
        'month_start' => $monthStart->format('Y-m-d'),
        'month_end' => $monthEnd->format('Y-m-d'),
        'settings_start' => $monthStart->format('Y-m-d'),
        'settings_end' => $monthEnd->format('Y-m-d'),
        'reservation_start' => $monthStart->format('Y-m-d'),
        'reservation_end' => $monthEnd->format('Y-m-d'),
        'hold_start' => $monthStart->format('Y-m-d'),
        'hold_end' => $monthEnd->format('Y-m-d'),
        'slot_capacity' => BOOKING_SLOT_CAPACITY,
    ]);

    $now = new DateTimeImmutable('now', $timezone);
    $slotsByDate = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $slot) {
        $dateKey = (string) $slot['slot_date'];
        $capacity = max(0, (int) $slot['capacity']);
        $bookedCount = max(0, (int) $slot['booked_count']);
        $remainingCapacity = max(0, $capacity - $bookedCount);
        $slotStart = new DateTimeImmutable($dateKey . ' ' . $slot['start_time'] . ':00', $timezone);
        $isFuture = $slotStart > $now;
        $isOpen = $slot['is_available'] === 'available';

        $slotsByDate[$dateKey][] = [
            'slot_id' => (int) $slot['slot_id'],
            'slot_date' => $dateKey,
            'start_time' => (string) $slot['start_time'],
            'end_time' => (string) $slot['end_time'],
            'is_available' => (string) $slot['is_available'],
            'capacity' => $capacity,
            'booked_count' => $bookedCount,
            'remaining_capacity' => $remainingCapacity,
            'is_future' => $isFuture,
            'is_selectable' => $isFuture && $isOpen && $remainingCapacity > 0,
        ];
    }

    jsonResponse(200, [
        'success' => true,
        'data' => [
            'today' => $today->format('Y-m-d'),
            'current_month' => $currentMonthStart->format('Y-m'),
            'month' => $monthStart->format('Y-m'),
            'previous_month' => $monthStart->modify('-1 month')->format('Y-m'),
            'next_month' => $monthStart->modify('+1 month')->format('Y-m'),
            'can_go_previous' => $monthStart > $currentMonthStart,
            'can_go_next' => $monthStart < $maxMonthStart,
            'days_in_month' => (int) $monthStart->format('t'),
            'first_weekday' => (int) $monthStart->format('N'),
            'slots_by_date' => $slotsByDate,
        ],
    ]);
} catch (Throwable $e) {
    error_log('Admin schedule API error: ' . $e->getMessage());
    jsonResponse(500, ['success' => false, 'message' => 'Ketersediaan jadwal gagal dimuat.']);
}
