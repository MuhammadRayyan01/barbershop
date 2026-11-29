<?php
require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';

$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);
$now = new DateTimeImmutable('now', $timezone);
$csrfToken = getCsrfToken();
$range = $_GET['range'] ?? '30';
$validRanges = ['day', '7', '30', '90', 'custom', 'all'];
if (!in_array($range, $validRanges, true)) $range = '30';
$date = $_GET['date'] ?? $today->format('Y-m-d');
$parseDate = static function ($value) use ($timezone) {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
    return $parsed && $parsed->format('Y-m-d') === $value ? $parsed : false;
};
$selectedDate = $parseDate($date);
if (!$selectedDate) {
    $selectedDate = $today;
    $date = $today->format('Y-m-d');
}
$customStartValue = $_GET['start_date'] ?? $today->modify('-29 days')->format('Y-m-d');
$customEndValue = $_GET['end_date'] ?? $today->format('Y-m-d');
$pageError = '';
$periodStart = null;
$periodEndExclusive = null;
if ($range === 'day') {
    $periodStart = $selectedDate;
    $periodEndExclusive = $selectedDate->modify('+1 day');
} elseif (in_array($range, ['7', '30', '90'], true)) {
    $days = (int) $range;
    $periodStart = $today->modify('-' . ($days - 1) . ' days');
    $periodEndExclusive = $today->modify('+1 day');
} elseif ($range === 'custom') {
    $customStart = $parseDate($customStartValue);
    $customEnd = $parseDate($customEndValue);
    if (!$customStart || !$customEnd || $customEnd < $customStart) {
        $customStart = $today->modify('-29 days');
        $customEnd = $today;
        $customStartValue = $customStart->format('Y-m-d');
        $customEndValue = $customEnd->format('Y-m-d');
        $pageError = 'Invalid date range. Showing the last 30 days instead.';
    }
    $periodStart = $customStart;
    $periodEndExclusive = $customEnd->modify('+1 day');
}
$query = trim((string) ($_GET['q'] ?? ''));
$reservations = [];
$chartRevenue = [];
$periodReservationCount = 0;
$paidRevenue = 0.0;
$refundCount = 0;
$refundAmount = 0.0;
$netRevenue = 0.0;
$popularServices = [];
$operationPeriod = $_GET['ops_period'] ?? 'today';
if (!in_array($operationPeriod, ['today', 'tomorrow', 'later'], true)) $operationPeriod = 'today';
$operationPage = filter_var($_GET['ops_page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$operationPerPage = 25;
$operationTotal = 0;
$operationTotalPages = 1;
$operationReservations = [];
$operationCounts = ['today' => 0, 'tomorrow' => 0, 'later' => 0];
$operationError = '';

try {
    $rangeFilterSql = $range === 'all'
        ? ''
        : ' AND ts.slot_date >= CAST(:period_start AS date) AND ts.slot_date < CAST(:period_end AS date)';
    $rangeParams = $range === 'all' ? [] : [
        'period_start' => $periodStart->format('Y-m-d'),
        'period_end' => $periodEndExclusive->format('Y-m-d'),
    ];
    $chartUsesMonths = $range === 'all' ||
        ($periodStart && $periodEndExclusive && $periodStart->diff($periodEndExclusive)->days > 90);
    $chartPeriodSql = $chartUsesMonths
        ? "date_trunc('month', ts.slot_date)::date"
        : 'ts.slot_date';
    $chartStmt = $pdo->prepare("SELECT $chartPeriodSql AS period, SUM(p.amount) AS revenue
        FROM time_slot ts
        JOIN reservation r ON r.slot_id = ts.slot_id
        JOIN payment p ON p.reservation_id = r.reservation_id
        WHERE p.payment_status = 'paid'" . $rangeFilterSql . "
        GROUP BY period ORDER BY period");
    $chartStmt->execute($rangeParams);
    foreach ($chartStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $chartRevenue[$row['period']] = (float) $row['revenue'];
    }

    // Aggregate statistics in PostgreSQL; do not load raw rows for summary cards.
    $summaryStmt = $pdo->prepare("SELECT
            COUNT(*)::integer AS reservation_count,
            COUNT(*) FILTER (WHERE p.payment_status = 'refunded')::integer AS refund_count,
            COALESCE(SUM(p.amount) FILTER (WHERE p.payment_status = 'paid'), 0) AS paid_revenue,
            COALESCE(SUM(p.amount) FILTER (WHERE p.payment_status = 'refunded'), 0) AS refund_amount
        FROM reservation r
        JOIN time_slot ts ON ts.slot_id = r.slot_id
        JOIN payment p ON p.reservation_id = r.reservation_id
        WHERE p.payment_status IN ('paid', 'refunded')" . $rangeFilterSql);
    $summaryStmt->execute($rangeParams);
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);
    $periodReservationCount = (int) $summary['reservation_count'];
    $refundCount = (int) $summary['refund_count'];
    $paidRevenue = (float) $summary['paid_revenue'];
    $refundAmount = (float) $summary['refund_amount'];
    $netRevenue = $paidRevenue - $refundAmount;

    $popularStmt = $pdo->prepare("SELECT s.service_name, COUNT(*)::integer AS reservation_count,
            COALESCE(SUM(p.amount), 0) AS paid_revenue
        FROM reservation r
        JOIN time_slot ts ON ts.slot_id = r.slot_id
        JOIN service s ON s.service_id = r.service_id
        JOIN payment p ON p.reservation_id = r.reservation_id
        WHERE p.payment_status = 'paid'" . $rangeFilterSql . "
        GROUP BY s.service_id, s.service_name
        ORDER BY reservation_count DESC, paid_revenue DESC, s.service_name
        LIMIT 5");
    $popularStmt->execute($rangeParams);
    $popularServices = $popularStmt->fetchAll(PDO::FETCH_ASSOC);

    $where = ["p.payment_status IN ('paid', 'refunded')"];
    $params = $rangeParams;
    if ($range !== 'all') {
        $where[] = 'ts.slot_date >= CAST(:period_start AS date) AND ts.slot_date < CAST(:period_end AS date)';
    }
    if ($query !== '') {
        $where[] = "(
            to_tsvector('simple', COALESCE(u.full_name, '')) @@ websearch_to_tsquery('simple', :name_search)
            OR u.full_name ILIKE :name_partial
            OR to_tsvector('simple', COALESCE(s.service_name, '') || ' ' || COALESCE(s.description, '')) @@ websearch_to_tsquery('simple', :service_search)
            OR s.service_name ILIKE :service_partial
<<<<<<< HEAD
=======
            OR COALESCE(ads.additional_service_name, '') ILIKE :additional_service_partial
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
            OR u.phone_number ILIKE :phone_query
            OR CAST(r.reservation_id AS text) = :id_query
        )";
        $params += [
            'name_search' => $query,
            'name_partial' => '%' . $query . '%',
            'service_search' => $query,
            'service_partial' => '%' . $query . '%',
<<<<<<< HEAD
=======
            'additional_service_partial' => '%' . $query . '%',
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
            'phone_query' => '%' . $query . '%',
            'id_query' => $query,
        ];
    }
    $whereSql = implode(' AND ', $where);
    $joins = "FROM reservation r
        JOIN users u ON u.user_id = r.user_id
        JOIN service s ON s.service_id = r.service_id
        JOIN time_slot ts ON ts.slot_id = r.slot_id
        LEFT JOIN additional_service ads ON ads.additional_service_id = r.additional_service_id
        JOIN payment p ON p.reservation_id = r.reservation_id";
    $countStmt = $pdo->prepare("SELECT COUNT(*) $joins WHERE $whereSql");
    $countStmt->execute($params);
    $totalReservations = (int) $countStmt->fetchColumn();
    $perPage = 25;
    $totalPages = max(1, (int) ceil($totalReservations / $perPage));
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    $page = min($page, $totalPages);
    $stmt = $pdo->prepare("SELECT r.reservation_id, r.reservation_status, u.full_name,
            u.phone_number, s.service_name, ads.additional_service_name, ts.slot_date, ts.start_time, ts.end_time,
            COALESCE(i.total_payment, r.service_price, 0) AS total_payment,
            p.payment_status, p.payment_type
        $joins
        LEFT JOIN invoice i ON i.reservation_id = r.reservation_id
        WHERE $whereSql
        ORDER BY ts.slot_date DESC, ts.start_time, r.reservation_id
        LIMIT :limit OFFSET :offset");
    foreach ($params as $key => $value) $stmt->bindValue(':' . $key, $value);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin revenue and reservation page error: ' . $e->getMessage());
    $pageError = 'Failed to load revenue and reservation data.';
}

try {
    $operationCountsStmt = $pdo->prepare("SELECT
        COUNT(*) FILTER (WHERE ts.slot_date = CAST(:today AS date) AND ts.start_time > CAST(:current_time AS time))::integer AS today_count,
        COUNT(*) FILTER (WHERE ts.slot_date = CAST(:tomorrow AS date))::integer AS tomorrow_count,
        COUNT(*) FILTER (WHERE ts.slot_date > CAST(:tomorrow_later AS date))::integer AS later_count
        FROM reservation r
        JOIN time_slot ts ON ts.slot_id = r.slot_id
        JOIN payment p ON p.reservation_id = r.reservation_id
        WHERE r.reservation_status = 'active' AND p.payment_status = 'paid' AND p.refund_status = 'not_requested'
          AND (ts.slot_date > CAST(:today_filter_a AS date)
               OR (ts.slot_date = CAST(:today_filter_b AS date) AND ts.start_time > CAST(:current_time_filter AS time)))");
    $operationCountsStmt->execute([
        'today' => $today->format('Y-m-d'),
        'current_time' => $now->format('H:i:s'),
        'tomorrow' => $today->modify('+1 day')->format('Y-m-d'),
        'tomorrow_later' => $today->modify('+1 day')->format('Y-m-d'),
        'today_filter_a' => $today->format('Y-m-d'),
        'today_filter_b' => $today->format('Y-m-d'),
        'current_time_filter' => $now->format('H:i:s'),
    ]);
    $countRow = $operationCountsStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $operationCounts = [
        'today' => (int) ($countRow['today_count'] ?? 0),
        'tomorrow' => (int) ($countRow['tomorrow_count'] ?? 0),
        'later' => (int) ($countRow['later_count'] ?? 0),
    ];

    $operationWhere = match ($operationPeriod) {
        'today' => 'ts.slot_date = CAST(:operation_start AS date) AND ts.start_time > CAST(:operation_time AS time)',
        'tomorrow' => 'ts.slot_date = CAST(:operation_start AS date)',
        default => 'ts.slot_date > CAST(:operation_start AS date)',
    };
    $operationStart = $operationPeriod === 'today'
        ? $today->format('Y-m-d')
        : ($operationPeriod === 'tomorrow' ? $today->modify('+1 day')->format('Y-m-d') : $today->modify('+1 day')->format('Y-m-d'));
    $operationParams = ['operation_start' => $operationStart];
    if ($operationPeriod === 'today') $operationParams['operation_time'] = $now->format('H:i:s');
    $operationBase = "FROM reservation r
        JOIN users u ON u.user_id = r.user_id
        JOIN service s ON s.service_id = r.service_id
        JOIN time_slot ts ON ts.slot_id = r.slot_id
        LEFT JOIN additional_service ads ON ads.additional_service_id = r.additional_service_id
        JOIN payment p ON p.reservation_id = r.reservation_id
        LEFT JOIN invoice i ON i.reservation_id = r.reservation_id
        WHERE r.reservation_status = 'active' AND p.payment_status = 'paid' AND p.refund_status = 'not_requested' AND $operationWhere";
    $operationCountStmt = $pdo->prepare("SELECT COUNT(*) $operationBase");
    $operationCountStmt->execute($operationParams);
    $operationTotal = (int) $operationCountStmt->fetchColumn();
    $operationTotalPages = max(1, (int) ceil($operationTotal / $operationPerPage));
    $operationPage = min($operationPage, $operationTotalPages);
    $operationStmt = $pdo->prepare("SELECT r.reservation_id, r.reservation_status, u.full_name,
            u.phone_number, s.service_name, ads.additional_service_name, ts.slot_date, ts.start_time, ts.end_time,
            r.customer_message,
            COALESCE(i.total_payment, p.amount, 0) AS total_payment,
            p.payment_type
        $operationBase
        ORDER BY ts.slot_date, ts.start_time, r.reservation_id
        LIMIT :limit OFFSET :offset");
    foreach ($operationParams as $key => $value) $operationStmt->bindValue(':' . $key, $value);
    $operationStmt->bindValue(':limit', $operationPerPage, PDO::PARAM_INT);
    $operationStmt->bindValue(':offset', ($operationPage - 1) * $operationPerPage, PDO::PARAM_INT);
    $operationStmt->execute();
    $operationReservations = $operationStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin operational reservation queue error: ' . $e->getMessage());
    $operationError = 'Failed to load upcoming reservations.';
}

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$selectedDateLabel = $selectedDate->format('d/m/Y');
$monthNames = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
if ($range === 'all') {
    $periodLabel = 'All dates';
} elseif ($range === 'day') {
    $periodLabel = 'Date ' . $selectedDateLabel;
} elseif ($range === 'custom') {
    $periodLabel = $periodStart->format('d/m/Y') . '–' . $periodEndExclusive->modify('-1 day')->format('d/m/Y');
} else {
    $periodLabel = 'Last ' . $range . ' days';
}
$listHeading = $periodLabel;
$chartItems = [];
if ($chartUsesMonths) {
    if ($chartRevenue !== []) {
        $firstMonth = new DateTimeImmutable((string) array_key_first($chartRevenue), $timezone);
        $lastMonth = new DateTimeImmutable((string) array_key_last($chartRevenue), $timezone);
        if ($range !== 'all') {
            $firstMonth = $periodStart->modify('first day of this month');
            $lastMonth = $periodEndExclusive->modify('-1 day')->modify('first day of this month');
        }
        for ($cursor = $firstMonth; $cursor <= $lastMonth; $cursor = $cursor->modify('+1 month')) {
            $key = $cursor->format('Y-m-01');
            $chartItems[] = [
                'key' => $key,
                'label' => substr($monthNames[(int) $cursor->format('n')], 0, 3) . ' ' . $cursor->format('y'),
                'tooltip' => $monthNames[(int) $cursor->format('n')] . ' ' . $cursor->format('Y'),
                'amount' => $chartRevenue[$key] ?? 0.0,
            ];
        }
    }
    $chartSubtitle = 'Paid revenue per month · ' . $periodLabel;
} elseif ($periodStart && $periodEndExclusive) {
    for ($cursor = $periodStart; $cursor < $periodEndExclusive; $cursor = $cursor->modify('+1 day')) {
        $key = $cursor->format('Y-m-d');
        $chartItems[] = [
            'key' => $key,
            'label' => $cursor->format('d/m'),
            'tooltip' => $cursor->format('d/m/Y'),
            'amount' => $chartRevenue[$key] ?? 0.0,
        ];
    }
    $chartSubtitle = 'Paid revenue per day · ' . $periodLabel;
}

$maxRevenue = max(array_column($chartItems, 'amount') ?: [0]);
$chartWidth = max(1000, count($chartItems) * 42);
$chartBaseY = 205;
$chartMaxHeight = 155;
$chartStep = $chartWidth / max(1, count($chartItems));
$chartBarWidth = min(22, $chartStep * 0.62);
$operationUrl = static function (string $period, int $page) use ($range, $date, $customStartValue, $customEndValue, $query): string {
    $params = ['range' => $range, 'ops_period' => $period, 'ops_page' => $page];
    if ($range === 'day') $params['date'] = $date;
    if ($range === 'custom') {
        $params['start_date'] = $customStartValue;
        $params['end_date'] = $customEndValue;
    }
    if ($query !== '') $params['q'] = $query;
    return 'reservations.php?' . http_build_query($params);
};
$adminPageTitle = 'Revenue & Reservations | Pemon Admin';
$adminPageScript = '../assets/js/admin-reservations.js';
?>
<?php require __DIR__ . '/includes/header.php'; ?>

<main class="lg:ml-72 px-4 py-8 sm:px-8">
  <div class="flex flex-wrap items-start justify-between gap-4">
    <div>
      <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Reports</p>
      <h1 class="mt-1 text-2xl font-extrabold sm:text-3xl">Revenue &amp; Reservations</h1>
      <p class="mt-1 text-sm text-slate-500">View payments by day or browse full reservation history.</p>
    </div>
    <a href="dashboard.php<?= $range === 'day' ? '?date=' . rawurlencode($date) : '' ?>" class="rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">Back to Dashboard</a>
  </div>

  <?php if ($pageError !== ''): ?><p role="alert" class="mt-5 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($pageError) ?></p><?php endif; ?>

  <section class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm">
    <div class="border-b border-slate-100 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-lg font-bold">Upcoming Reservation Handling</h2>
          <p class="mt-1 text-sm text-slate-500">Contact the customer and confirm agreement before rescheduling or cancelling an appointment.</p>
        </div>
        <span class="rounded-full bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-900">Paid · <?= array_sum($operationCounts) ?> upcoming</span>
      </div>
      <nav class="mt-4 flex flex-wrap gap-2" aria-label="Filter upcoming schedule">
        <?php foreach ([['today', 'Today'], ['tomorrow', 'Tomorrow'], ['later', 'Later']] as [$periodKey, $periodTitle]):
          $tabClass = $operationPeriod === $periodKey ? 'bg-[#0d3b36] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200';
        ?>
          <a href="<?= $escape($operationUrl($periodKey, 1)) ?>" class="rounded-lg px-3 py-2 text-xs font-semibold <?= $tabClass ?>"><?= $escape($periodTitle) ?> <span class="ml-1 opacity-80"><?= $operationCounts[$periodKey] ?></span></a>
        <?php endforeach; ?>
      </nav>
    </div>
    <?php if ($operationError !== ''): ?>
      <p role="alert" class="m-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($operationError) ?></p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-sm">
          <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500"><tr>
            <th class="px-4 py-3 text-left font-semibold">Customer</th><th class="px-4 py-3 text-left font-semibold">Service</th><th class="px-4 py-3 text-left font-semibold">Schedule</th><th class="px-4 py-3 text-left font-semibold">Payment</th><th class="px-4 py-3 text-right font-semibold">Total</th><th class="px-4 py-3 text-right font-semibold">Actions</th>
          </tr></thead>
          <tbody class="divide-y divide-slate-100">
            <?php if ($operationReservations === []): ?>
              <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No paid reservations in this date category.</td></tr>
            <?php else: foreach ($operationReservations as $operationReservation):
              $operationStart = new DateTimeImmutable((string) $operationReservation['slot_date'] . ' ' . (string) $operationReservation['start_time'], $timezone);
              $operationDateLabel = $operationStart->format('d/m/Y');
            ?>
              <tr class="hover:bg-slate-50">
                <td class="px-4 py-4"><p class="font-semibold"><?= $escape($operationReservation['full_name']) ?></p><p class="text-xs text-slate-500">#<?= (int) $operationReservation['reservation_id'] ?> · <?= $escape($operationReservation['phone_number']) ?></p><?php if (!empty($operationReservation['customer_message'])): ?><p class="mt-2 max-w-xs whitespace-pre-wrap rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900"><span class="font-semibold">Note:</span> <?= $escape($operationReservation['customer_message']) ?></p><?php endif; ?></td>
                <td class="px-4 py-4"><?= $escape($operationReservation['service_name']) ?><?php if (!empty($operationReservation['additional_service_name'])): ?><p class="mt-1 text-xs text-slate-500">+ <?= $escape($operationReservation['additional_service_name']) ?></p><?php endif; ?></td>
                <td class="px-4 py-4"><p><?= $escape($operationDateLabel) ?></p><p class="text-xs text-slate-500"><?= $escape(substr((string) $operationReservation['start_time'], 0, 5)) ?>–<?= $escape(substr((string) $operationReservation['end_time'], 0, 5)) ?> WIB</p></td>
                <td class="px-4 py-4"><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">Paid</span><p class="mt-1 text-xs text-slate-500"><?= $escape($operationReservation['payment_type'] ?? '') ?></p></td>
                <td class="px-4 py-4 text-right font-semibold">Rp <?= number_format((float) $operationReservation['total_payment'], 0, ',', '.') ?></td>
                <td class="px-4 py-4 text-right"><div class="flex justify-end gap-2">
                  <button type="button" class="open-reschedule rounded-lg bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-900 hover:bg-emerald-100" data-reservation-id="<?= (int) $operationReservation['reservation_id'] ?>" data-customer="<?= $escape($operationReservation['full_name']) ?>" data-current="<?= $escape($operationStart->format('d/m/Y H:i')) ?>">Reschedule</button>
                  <button type="button" class="cancel-affected-reservation rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-100" data-reservation-id="<?= (int) $operationReservation['reservation_id'] ?>" data-customer="<?= $escape($operationReservation['full_name']) ?>">Cancel &amp; Refund</button>
                </div></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
        <p class="text-sm text-slate-500">Page <?= $operationPage ?> of <?= $operationTotalPages ?> · <?= $operationTotal ?> reservations</p>
        <div class="flex gap-2">
          <?php if ($operationPage > 1): ?><a href="<?= $escape($operationUrl($operationPeriod, $operationPage - 1)) ?>" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Previous</a><?php endif; ?>
          <?php if ($operationPage < $operationTotalPages): ?><a href="<?= $escape($operationUrl($operationPeriod, $operationPage + 1)) ?>" class="rounded-lg bg-[#0d3b36] px-4 py-2 text-sm font-semibold text-white">Next</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <section class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="rounded-2xl bg-white p-5 shadow-sm">
      <p class="text-xs font-semibold tracking-wide text-slate-500">RESERVATIONS</p>
      <p class="mt-2 text-3xl font-extrabold text-slate-900"><?= $periodReservationCount ?></p>
      <p class="mt-2 text-xs text-slate-500"><?= $escape($periodLabel) ?> · paid and refunded</p>
    </div>
    <div class="rounded-2xl bg-white p-5 shadow-sm">
      <p class="text-xs font-semibold tracking-wide text-slate-500">PAID REVENUE</p>
      <p class="mt-2 text-2xl font-extrabold text-[#0d3b36]">Rp <?= number_format($paidRevenue, 0, ',', '.') ?></p>
      <p class="mt-2 text-xs text-slate-500"><?= $escape($periodLabel) ?></p>
    </div>
    <div class="rounded-2xl bg-red-50 p-5 shadow-sm">
      <p class="text-xs font-semibold tracking-wide text-red-700">REFUNDS</p>
      <p class="mt-2 text-2xl font-extrabold text-red-700"><?= $refundCount ?> transactions</p>
      <p class="mt-2 text-xs text-red-700">Rp <?= number_format($refundAmount, 0, ',', '.') ?> refunded</p>
    </div>
    <div class="rounded-2xl bg-[#0d3b36] p-5 text-white shadow-sm">
      <p class="text-xs font-semibold tracking-wide text-emerald-100">NET REVENUE</p>
      <p class="mt-2 text-2xl font-extrabold">Rp <?= number_format($netRevenue, 0, ',', '.') ?></p>
      <p class="mt-2 text-xs text-emerald-100">Paid minus refunds · <?= $escape($periodLabel) ?></p>
    </div>
  </section>

  <section class="mt-6 rounded-2xl bg-white p-5 shadow-sm sm:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h2 class="text-lg font-bold"><?= $range === 'all' ? 'Monthly Revenue Chart' : 'Daily Revenue Chart' ?></h2>
        <p class="mt-1 text-sm text-slate-500"><?= $escape($chartSubtitle) ?></p>
      </div>
      <form method="get" action="reservations.php" class="flex flex-wrap items-end gap-3">
        <?php if ($query !== ''): ?><input type="hidden" name="q" value="<?= $escape($query) ?>"><?php endif; ?>
        <label class="text-xs font-semibold text-slate-500" for="range-filter">Date range
          <select id="range-filter" name="range" onchange="this.form.requestSubmit()" class="mt-1 block rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800">
            <option value="day" <?= $range === 'day' ? 'selected' : '' ?>>Single date</option>
            <option value="7" <?= $range === '7' ? 'selected' : '' ?>>Last 7 days</option>
            <option value="30" <?= $range === '30' ? 'selected' : '' ?>>Last 30 days</option>
            <option value="90" <?= $range === '90' ? 'selected' : '' ?>>Last 90 days</option>
            <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Custom range</option>
            <option value="all" <?= $range === 'all' ? 'selected' : '' ?>>All dates</option>
          </select>
        </label>
        <?php if ($range === 'day'): ?>
          <label class="text-xs font-semibold text-slate-500" for="date-filter">Select date
            <input id="date-filter" name="date" type="date" value="<?= $escape($date) ?>" onchange="this.form.requestSubmit()" class="mt-1 block rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800">
          </label>
        <?php elseif ($range === 'custom'): ?>
          <label class="text-xs font-semibold text-slate-500" for="start-date">From date
            <input id="start-date" name="start_date" type="date" value="<?= $escape($customStartValue) ?>" class="mt-1 block rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800">
          </label>
          <label class="text-xs font-semibold text-slate-500" for="end-date">To date
            <input id="end-date" name="end_date" type="date" value="<?= $escape($customEndValue) ?>" class="mt-1 block rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800">
          </label>
        <?php endif; ?>
        <button class="rounded-xl bg-[#0d3b36] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#082724]">Show</button>
      </form>
    </div>

    <div class="mt-6 overflow-x-auto pb-2">
      <svg viewBox="0 0 <?= $chartWidth ?> 250" role="img" aria-label="Chart: <?= $escape($chartSubtitle) ?>" width="<?= $chartWidth ?>" height="250" style="display:block;height:250px">
        <line x1="0" y1="<?= $chartBaseY ?>" x2="<?= $chartWidth ?>" y2="<?= $chartBaseY ?>" stroke="#cbd5e1" stroke-width="1" />
        <?php foreach ($chartItems as $index => $chartItem):
          $dayKey = $chartItem['key'];
          $amount = $chartItem['amount'];
          $barHeight = ($maxRevenue > 0 && $amount > 0)
              ? max(8, (int) round(($amount / $maxRevenue) * $chartMaxHeight))
              : 0;
          $barX = (($index + 0.5) * $chartStep) - ($chartBarWidth / 2);
          $barY = $chartBaseY - $barHeight;
          $dayCenter = ($index + 0.5) * $chartStep;
          $barColor = $range === 'day' && $dayKey === $date ? '#047857' : '#34d399';
          $valueLabelY = max(18, $barY - 8);
        ?>
          <?php if ($amount > 0): ?>
            <rect x="<?= round($barX, 2) ?>" y="<?= $barY ?>" width="<?= round($chartBarWidth, 2) ?>" height="<?= $barHeight ?>" rx="4" fill="<?= $barColor ?>">
              <title><?= $escape($chartItem['tooltip']) ?>: Rp <?= number_format($amount, 0, ',', '.') ?></title>
            </rect>
            <text x="<?= round($dayCenter, 2) ?>" y="<?= $valueLabelY ?>" text-anchor="middle" font-size="11" fill="#475569"><?= number_format($amount / 1000, 0, ',', '.') ?>k</text>
          <?php endif; ?>
          <text x="<?= round($dayCenter, 2) ?>" y="230" text-anchor="middle" font-size="10" fill="#64748b"><?= $escape($chartItem['label']) ?></text>
        <?php endforeach; ?>
      </svg>
      <p class="mt-2 text-right text-xs text-slate-400">Labels shown in thousands of rupiah</p>
    </div>
  </section>

  <section class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm">
    <div class="border-b border-slate-100 p-5">
      <h2 class="text-lg font-bold">Most Popular Services</h2>
      <p class="mt-1 text-sm text-slate-500">Sorted by paid reservations · <?= $escape($periodLabel) ?></p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[520px] text-sm">
        <thead class="bg-indigo-50/60 text-[11px] uppercase tracking-wider text-slate-500"><tr>
          <th class="px-4 py-3 text-left font-semibold">Service</th><th class="px-4 py-3 text-right font-semibold">Paid Reservations</th><th class="px-4 py-3 text-right font-semibold">Paid Revenue</th>
        </tr></thead>
        <tbody class="divide-y divide-slate-100">
          <?php if ($popularServices === []): ?>
            <tr><td colspan="3" class="px-4 py-8 text-center text-slate-500">No paid transactions in this period yet.</td></tr>
          <?php else: foreach ($popularServices as $service): ?>
            <tr><td class="px-4 py-3 font-semibold"><?= $escape($service['service_name']) ?></td><td class="px-4 py-3 text-right"><?= (int) $service['reservation_count'] ?></td><td class="px-4 py-3 text-right font-semibold">Rp <?= number_format((float) $service['paid_revenue'], 0, ',', '.') ?></td></tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
      <div>
        <h2 class="text-lg font-bold">Paid &amp; Refunded Reservations · <?= $escape($listHeading) ?></h2>
        <p class="mt-1 text-sm text-slate-500"><?= $range === 'all' ? 'Complete history from the earliest to the most recent date.' : 'Only paid and refunded transactions are shown; pending and failed payments are excluded.' ?></p>
      </div>
      <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800"><?= $totalReservations ?> reservations</span>
    </div>
    <form method="get" action="reservations.php" class="flex flex-wrap gap-3 border-b border-slate-100 p-4">
      <input type="hidden" name="range" value="<?= $escape($range) ?>">
      <?php if ($range === 'day'): ?>
        <input type="hidden" name="date" value="<?= $escape($date) ?>">
      <?php elseif ($range === 'custom'): ?>
        <input type="hidden" name="start_date" value="<?= $escape($customStartValue) ?>">
        <input type="hidden" name="end_date" value="<?= $escape($customEndValue) ?>">
      <?php endif; ?>
      <label class="sr-only" for="reservation-search">Search reservations</label>
      <input id="reservation-search" name="q" type="search" value="<?= $escape($query) ?>" placeholder="Search name, phone, service, or ID..." class="min-w-[220px] flex-1 rounded-xl bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
      <button type="submit" class="rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-semibold text-white hover:bg-[#082724]">Search</button>
      <?php if ($query !== ''): ?><a href="reservations.php?<?= $escape(http_build_query(array_filter(['range' => $range, 'date' => $range === 'day' ? $date : null, 'start_date' => $range === 'custom' ? $customStartValue : null, 'end_date' => $range === 'custom' ? $customEndValue : null]))) ?>" class="rounded-xl bg-slate-100 px-4 py-3 text-sm font-semibold text-slate-600">Clear search</a><?php endif; ?>
    </form>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[900px] text-sm">
        <thead class="bg-indigo-50/60 text-[11px] uppercase tracking-wider text-slate-500"><tr>
          <th class="px-4 py-3 text-left font-semibold">Customer</th><th class="px-4 py-3 text-left font-semibold">Phone</th><th class="px-4 py-3 text-left font-semibold">Service</th><th class="px-4 py-3 text-left font-semibold">Schedule</th><th class="px-4 py-3 text-left font-semibold">Payment Status</th><th class="px-4 py-3 text-right font-semibold">Total</th>
        </tr></thead>
        <tbody class="divide-y divide-slate-100">
          <?php if ($reservations === []): ?>
            <tr><td colspan="6" class="px-4 py-12 text-center text-slate-500"><?= $query === '' ? ($range === 'all' ? 'No paid or refunded payments yet.' : 'No paid or refunded payments on this date.') : 'No matching paid or refunded payments found.' ?></td></tr>
          <?php else: foreach ($reservations as $reservation):
            $cancelled = $reservation['reservation_status'] === 'inactive';
            $paymentStatus = $reservation['payment_status'];
            $isRefunded = $paymentStatus === 'refunded';
            $paymentLabel = $isRefunded ? 'Refunded' : 'Paid';
            $paymentClass = $isRefunded ? 'bg-red-100 text-red-700' : 'bg-emerald-50 text-emerald-800';
          ?>
            <tr class="<?= $cancelled ? 'bg-red-50/40' : 'hover:bg-slate-50' ?>">
              <td class="px-4 py-4"><p class="font-semibold text-slate-900"><?= $escape($reservation['full_name']) ?></p><p class="text-xs text-slate-500">Reservation #<?= (int) $reservation['reservation_id'] ?><?= $cancelled ? ' · Cancelled' : '' ?></p></td>
              <td class="px-4 py-4 font-mono text-xs text-slate-600"><?= $escape($reservation['phone_number']) ?></td>
              <td class="px-4 py-4 font-medium"><?= $escape($reservation['service_name']) ?><?php if (!empty($reservation['additional_service_name'])): ?><p class="mt-1 text-xs font-normal text-slate-500">+ <?= $escape($reservation['additional_service_name']) ?></p><?php endif; ?></td>
              <?php $reservationStart = new DateTimeImmutable((string) $reservation['slot_date'] . ' ' . (string) $reservation['start_time'], $timezone); ?>
              <td class="px-4 py-4"><p><?= $escape($reservationStart->format('d/m/Y')) ?></p><p class="text-xs text-slate-500"><?= $escape(substr((string) $reservation['start_time'], 0, 5)) ?>–<?= $escape(substr((string) $reservation['end_time'], 0, 5)) ?> WIB</p></td>
              <td class="px-4 py-4"><span class="rounded-full px-3 py-1 text-xs font-semibold <?= $paymentClass ?>"><?= $escape($paymentLabel) ?></span><?php if (!empty($reservation['payment_type'])): ?><p class="mt-1 text-xs text-slate-500"><?= $escape($reservation['payment_type']) ?></p><?php endif; ?></td>
              <td class="px-4 py-4 text-right font-semibold">Rp <?= number_format((float) $reservation['total_payment'], 0, ',', '.') ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php
      $paginationParams = ['range' => $range];
      if ($range === 'day') $paginationParams['date'] = $date;
      if ($range === 'custom') {
          $paginationParams['start_date'] = $customStartValue;
          $paginationParams['end_date'] = $customEndValue;
      }
      if ($query !== '') $paginationParams['q'] = $query;
      $previousPageUrl = 'reservations.php?' . http_build_query($paginationParams + ['page' => max(1, $page - 1)]);
      $nextPageUrl = 'reservations.php?' . http_build_query($paginationParams + ['page' => min($totalPages, $page + 1)]);
    ?>
    <nav class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4" aria-label="Reservation pagination">
      <p class="text-sm text-slate-500">Page <?= $page ?> of <?= $totalPages ?> · <?= $totalReservations ?> reservations</p>
      <div class="flex items-center gap-2">
        <?php if ($page > 1): ?><a href="<?= $escape($previousPageUrl) ?>" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Previous</a><?php else: ?><span class="rounded-lg border border-slate-100 px-4 py-2 text-sm text-slate-300">Previous</span><?php endif; ?>
        <?php if ($page < $totalPages): ?><a href="<?= $escape($nextPageUrl) ?>" class="rounded-lg bg-[#0d3b36] px-4 py-2 text-sm font-semibold text-white hover:bg-[#082724]">Next</a><?php else: ?><span class="rounded-lg bg-slate-100 px-4 py-2 text-sm text-slate-400">Next</span><?php endif; ?>
      </div>
    </nav>
  </section>

  <input id="admin-reservations-csrf" type="hidden" value="<?= $escape($csrfToken) ?>">
  <dialog id="reschedule-dialog" class="w-[min(94vw,32rem)] rounded-2xl p-0 shadow-2xl backdrop:bg-slate-900/40">
    <form id="reschedule-form" class="space-y-5 p-6">
      <div>
        <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Reservation Handling</p>
        <h2 class="mt-1 text-xl font-bold">Reschedule</h2>
        <p id="reschedule-customer" class="mt-2 text-sm text-slate-600"></p>
        <p id="reschedule-current" class="text-sm text-slate-500"></p>
      </div>
      <input id="reschedule-id" type="hidden">
      <label class="block text-sm font-semibold">New Date
        <input id="reschedule-date" type="date" required min="<?= $escape($today->format('Y-m-d')) ?>" class="mt-2 block w-full rounded-xl border border-slate-200 px-3 py-3 font-normal">
      </label>
      <label class="block text-sm font-semibold">Available Slot
        <select id="reschedule-slot" required disabled class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-3 py-3 font-normal"><option value="">Select a date first</option></select>
      </label>
      <label class="block text-sm font-semibold">Reason / Notes
        <input id="reschedule-reason" maxlength="500" value="Operational issue" class="mt-2 block w-full rounded-xl border border-slate-200 px-3 py-3 font-normal">
      </label>
      <label class="flex items-start gap-3 text-sm text-slate-700"><input id="reschedule-consent" type="checkbox" required class="mt-1 accent-[#0d3b36]">I have contacted the customer and they agreed to this new schedule.</label>
      <p id="reschedule-message" role="status" aria-live="polite" class="hidden rounded-xl px-4 py-3 text-sm"></p>
      <div class="flex justify-end gap-3">
        <button type="button" id="close-reschedule" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700">Back</button>
        <button id="submit-reschedule" type="submit" disabled class="rounded-xl bg-[#0d3b36] px-4 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:bg-slate-300">Move Reservation</button>
      </div>
    </form>
  </dialog>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
