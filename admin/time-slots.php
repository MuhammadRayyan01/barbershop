<?php
require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';
require_once __DIR__ . '/../backend/config/booking.php';

$csrfToken = getCsrfToken();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$today = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$date = ($requestMethod === 'POST' ? ($_POST['date'] ?? null) : ($_GET['date'] ?? null)) ?? $today->format('Y-m-d');
if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = $today->format('Y-m-d');
} else {
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) $date = $today->format('Y-m-d');
}
$pageError = '';
$flashMessage = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

if ($requestMethod === 'POST') {
    requireValidCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
    $postedDate = $_POST['date'] ?? $date;
    if (!is_string($postedDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $postedDate)) $postedDate = $date;
    $postedCapacities = $_POST['capacities'] ?? null;

    try {
        if (!is_array($postedCapacities) || $postedCapacities === []) {
            throw new InvalidArgumentException('Invalid slot capacity data.');
        }

        $parsedUpdates = [];
        foreach ($postedCapacities as $rawSlotId => $rawCapacity) {
            $slotId = filter_var($rawSlotId, FILTER_VALIDATE_INT);
            $capacity = filter_var($rawCapacity, FILTER_VALIDATE_INT);
            if (!$slotId || $slotId < 1 || $capacity === false || $capacity < 0 || $capacity > BOOKING_SLOT_CAPACITY) {
                throw new InvalidArgumentException('Invalid slot capacity.');
            }
            $parsedUpdates[(int) $slotId] = (int) $capacity;
        }
        ksort($parsedUpdates);

        $pdo->beginTransaction();
        expireBookingHolds($pdo);

        $slotInfoStmt = $pdo->prepare("SELECT slot_date::text AS slot_date, start_time::text AS start_time, booking_capacity, is_available::text AS is_available
            FROM time_slot WHERE slot_id = :id AND slot_date = CAST(:date AS date)");
        $updateStmt = $pdo->prepare("UPDATE time_slot
            SET booking_capacity = :capacity,
                is_available = CASE
                    WHEN :capacity_status > 0 THEN 'available'::slot_status
                    ELSE 'not available'::slot_status
                END
            WHERE slot_date = CAST(:date_update AS date)
              AND date_trunc('hour', DATE '2000-01-01' + start_time) = (
                  SELECT date_trunc('hour', DATE '2000-01-01' + start_time)
                  FROM time_slot
                  WHERE slot_id = :id AND slot_date = CAST(:date_lookup AS date)
              )
            RETURNING slot_id");

        $updatedCount = 0;
        foreach ($parsedUpdates as $slotId => $capacity) {
            $slotInfoStmt->execute(['id' => $slotId, 'date' => $postedDate]);
            $slotInfo = $slotInfoStmt->fetch(PDO::FETCH_ASSOC);
            if (!$slotInfo) throw new InvalidArgumentException('Time slot for the selected date was not found.');

            $currentCapacity = (int) $slotInfo['booking_capacity'];
            $expectedStatus = $capacity > 0 ? 'available' : 'not available';
            if ($currentCapacity === $capacity && $slotInfo['is_available'] === $expectedStatus) {
                continue;
            }

            lockBookingHour($pdo, $slotInfo['slot_date'], $slotInfo['start_time']);
            $usage = getBookingHourCapacity($pdo, $slotInfo['slot_date'], $slotInfo['start_time']);
            if ($capacity < $usage['used_count']) {
                $hourLabel = substr($slotInfo['start_time'], 0, 5);
                throw new InvalidArgumentException('Capacity for ' . $hourLabel . ' WIB cannot be lower than active reservations and pending payments (' . $usage['used_count'] . ').');
            }

            $updateStmt->execute([
                'capacity' => $capacity,
                'capacity_status' => $capacity,
                'id' => $slotId,
                'date_update' => $postedDate,
                'date_lookup' => $postedDate,
            ]);
            if (!$updateStmt->fetchColumn()) throw new InvalidArgumentException('Time slot for the selected date was not found.');
            $updatedCount++;
        }

        $pdo->commit();
        $_SESSION['admin_flash'] = $updatedCount === 0
            ? 'No slot capacity changes to save.'
            : $updatedCount . ' time slot(s) updated successfully.';
        header('Location: time-slots.php?date=' . urlencode($postedDate));
        exit;
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pageError = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Admin slot update error: ' . $e->getMessage());
        $pageError = 'Failed to save slot capacities.';
    }
}

try {
    if ($date >= $today->format('Y-m-d')) {
        ensureTimeSlotsForDate($pdo, $date);
    }

<<<<<<< HEAD
    $stmt = $pdo->prepare("SELECT ts.slot_id, ts.slot_date, ts.start_time, ts.end_time, ts.is_available, (SELECT COUNT(*) FROM reservation r JOIN time_slot booked_slot ON booked_slot.slot_id = r.slot_id WHERE booked_slot.slot_date = ts.slot_date AND EXTRACT(HOUR FROM booked_slot.start_time) = EXTRACT(HOUR FROM ts.start_time) AND r.reservation_status = 'active') AS booked_count FROM time_slot ts WHERE ts.slot_date = CAST(:date AS date) AND EXTRACT(MINUTE FROM ts.start_time) = 0 AND ts.end_time = (ts.start_time + INTERVAL '1 hour')::time ORDER BY ts.start_time");
    $stmt->execute(['date' => $date]);
=======
    $stmt = $pdo->prepare("WITH slot_hours AS (
        SELECT
            ts.slot_date,
            EXTRACT(HOUR FROM ts.start_time)::integer AS hour_num,
            MIN(ts.slot_id)::integer AS slot_id,
            MIN(ts.booking_capacity)::integer AS booking_capacity,
            BOOL_AND(ts.is_available::text = 'available') AS is_available
        FROM time_slot ts
        WHERE ts.slot_date = CAST(:date_hours AS date)
        GROUP BY ts.slot_date, EXTRACT(HOUR FROM ts.start_time)
    ), reservation_counts AS (
        SELECT ts.slot_date, EXTRACT(HOUR FROM ts.start_time)::integer AS hour_num,
               COUNT(*)::integer AS booked_count
        FROM reservation r
        INNER JOIN time_slot ts ON ts.slot_id = r.slot_id
        WHERE r.reservation_status = 'active'
          AND ts.slot_date = CAST(:date_reservations AS date)
        GROUP BY ts.slot_date, EXTRACT(HOUR FROM ts.start_time)
    ), hold_counts AS (
        SELECT ts.slot_date, EXTRACT(HOUR FROM ts.start_time)::integer AS hour_num,
               COUNT(*)::integer AS held_count
        FROM booking_hold bh
        INNER JOIN time_slot ts ON ts.slot_id = bh.slot_id
        WHERE bh.hold_status = 'active'
          AND bh.expires_at > CURRENT_TIMESTAMP
          AND ts.slot_date = CAST(:date_holds AS date)
        GROUP BY ts.slot_date, EXTRACT(HOUR FROM ts.start_time)
    )
    SELECT
        sh.slot_id,
        sh.slot_date,
        make_time(sh.hour_num, 0, 0) AS start_time,
        make_time(sh.hour_num + 1, 0, 0) AS end_time,
        sh.booking_capacity,
        sh.is_available,
        (COALESCE(rc.booked_count, 0) + COALESCE(hc.held_count, 0))::integer AS booked_count
    FROM slot_hours sh
    LEFT JOIN reservation_counts rc ON rc.slot_date = sh.slot_date AND rc.hour_num = sh.hour_num
    LEFT JOIN hold_counts hc ON hc.slot_date = sh.slot_date AND hc.hour_num = sh.hour_num
    ORDER BY sh.hour_num");
    $stmt->execute([
        'date_hours' => $date,
        'date_reservations' => $date,
        'date_holds' => $date,
    ]);
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
    $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin slot list error: ' . $e->getMessage());
    $slots = [];
    $pageError = 'Failed to load time slots.';
}

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$adminPageTitle = 'Time Slots | Pemon Admin';
$adminPageScript = '../assets/js/admin-slots.js';
?>
<?php require __DIR__ . '/includes/header.php'; ?>

  <main class="lg:ml-72 px-4 sm:px-8 py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
<<<<<<< HEAD
        <h1 class="text-2xl sm:text-3xl font-extrabold">Date Time Slot</h1>
        <p class="text-sm text-slate-500 mt-1">Slot 1 jam dari pukul 10.00 hingga 22.00 dibuat otomatis untuk tanggal yang dipilih.</p>
=======
        <h1 class="text-2xl sm:text-3xl font-extrabold">Date Time Slots</h1>
        <p class="text-sm text-slate-500 mt-1">Adjust hourly capacity to match the number of barbers on duty.</p>
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
      </div>
      <form method="get" action="time-slots.php" class="flex items-center gap-3 rounded-xl bg-white px-4 py-3 shadow-sm text-sm font-semibold">
        <span class="material-symbols-outlined text-slate-500">calendar_month</span><label for="slot-date">Date</label>
        <input id="slot-date" name="date" type="date" value="<?= $escape($date) ?>" class="font-medium outline-none">
        <button type="submit" class="rounded-lg bg-indigo-50 px-3 py-2">Show</button>
      </form>
    </div>

    <div class="mt-5 flex flex-wrap items-center justify-end gap-3 text-xs text-slate-500">
      <span>Capacity can be set per hour, up to <?= BOOKING_SLOT_CAPACITY ?> reservations.</span>
    </div>

    <?php if ($pageError !== ''): ?><p class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($pageError) ?></p><?php endif; ?>
    <?php if ($flashMessage !== ''): ?><p class="mt-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><?= $escape($flashMessage) ?></p><?php endif; ?>
    <section class="mt-4 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
      <form id="bulk-slots-form" method="post" action="time-slots.php">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <input type="hidden" name="date" value="<?= $escape($date) ?>">
        <div class="overflow-x-auto">
          <table class="w-full min-w-[700px] text-sm">
            <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-700">
              <tr>
                <th class="border-b border-r border-slate-200 px-5 py-3 text-center">Hour</th>
                <th class="border-b border-r border-slate-200 px-5 py-3 text-center">Booked / Capacity</th>
                <th class="border-b border-slate-200 px-5 py-3 text-center">Barber Capacity</th>
              </tr>
            </thead>
            <tbody id="slot-rows" class="divide-y divide-slate-100">
              <?php if ($slots === []): ?>
                <tr><td colspan="3" class="px-5 py-10 text-center text-slate-500">No time slots available for this date.</td></tr>
              <?php else: foreach ($slots as $slot):
                $booked = (int) $slot['booked_count'];
                $capacity = (int) $slot['booking_capacity'];
                $available = $slot['is_available'] === true || $slot['is_available'] === 't' || $slot['is_available'] === '1';
                $full = $capacity > 0 && $booked >= $capacity;
              ?>
                <tr>
                  <th scope="row" class="border-r border-slate-200 px-5 py-3 text-center font-semibold"><span class="inline-flex min-w-[110px] justify-center rounded-lg border border-[#0d3b36] bg-slate-50 px-3 py-2"><?= $escape(substr((string) $slot['start_time'], 0, 5)) ?>–<?= $escape(substr((string) $slot['end_time'], 0, 5)) ?></span></th>
                  <td class="border-r border-slate-100 px-4 py-2 text-center"><?= $booked ?> / <?= $capacity ?></td>
                  <td class="px-4 py-2 text-center">
                    <div class="inline-flex items-center justify-center gap-3">
                      <label class="sr-only" for="capacity-<?= (int) $slot['slot_id'] ?>">Barber capacity for <?= $escape(substr((string) $slot['start_time'], 0, 5)) ?></label>
                      <select id="capacity-<?= (int) $slot['slot_id'] ?>" name="capacities[<?= (int) $slot['slot_id'] ?>]" data-initial="<?= $capacity ?>" data-hour="<?= $escape(substr((string) $slot['start_time'], 0, 5)) ?>" class="slot-capacity-select rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold">
                        <?php for ($capacityOption = 0; $capacityOption <= BOOKING_SLOT_CAPACITY; $capacityOption++): ?>
                          <option value="<?= $capacityOption ?>" <?= $capacityOption === $capacity ? 'selected' : '' ?>><?= $capacityOption === 0 ? 'Closed (0)' : $capacityOption . ' available' ?></option>
                        <?php endfor; ?>
                      </select>
                      <span class="w-14 text-left text-xs font-semibold <?= $capacity === 0 || !$available ? 'text-slate-500' : ($full ? 'text-amber-600' : 'text-emerald-700') ?>"><?= $capacity === 0 || !$available ? 'Closed' : ($full ? 'Full' : 'Active') ?></span>
                    </div>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($slots !== []): ?>
          <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50 px-5 py-4">
            <p id="slot-changes-status" class="text-xs font-medium text-slate-500">Edit multiple slots at once, then click Save Changes.</p>
            <button type="submit" id="save-all-slots" class="rounded-xl bg-[#0d3b36] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#082724]">Save Changes</button>
          </div>
        <?php endif; ?>
      </form>
    </section>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-xs text-slate-500">Values 1–3 limit bookings according to barbers on duty. Choose 0 to close an hour. Capacity cannot be reduced below active reservations or pending payments.</p>
    </div>
  </main>

<?php require __DIR__ . '/includes/footer.php'; ?>