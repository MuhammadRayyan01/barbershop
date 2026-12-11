<?php
require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';
require_once __DIR__ . '/../backend/config/full_text_search.php';

$csrfToken = getCsrfToken();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);
$tomorrow = $today->modify('+1 day');
$now = new DateTimeImmutable('now', $timezone);

$rawDate = $requestMethod === 'POST' ? ($_POST['date'] ?? null) : ($_GET['date'] ?? null);
$hasExplicitDate = is_string($rawDate) && $rawDate !== '';
$date = $hasExplicitDate ? $rawDate : $today->format('Y-m-d');
if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = $today->format('Y-m-d');
    $hasExplicitDate = false;
} else {
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
        $date = $today->format('Y-m-d');
        $hasExplicitDate = false;
    }
}

$rawPeriod = $requestMethod === 'POST' ? ($_POST['period'] ?? null) : ($_GET['period'] ?? null);
if (in_array($rawPeriod, ['today', 'tomorrow', 'later', 'date'], true)) {
    $period = $rawPeriod;
} elseif ($hasExplicitDate) {
    $period = 'date';
} else {
    $period = 'today';
}

if ($period === 'date') {
    if ($date === $today->format('Y-m-d')) {
        $period = 'today';
    } elseif ($date === $tomorrow->format('Y-m-d')) {
        $period = 'tomorrow';
    }
} elseif ($period === 'today') {
    $date = $today->format('Y-m-d');
} elseif ($period === 'tomorrow') {
    $date = $tomorrow->format('Y-m-d');
}

$query = trim((string) ($requestMethod === 'POST' ? ($_POST['q'] ?? '') : ($_GET['q'] ?? '')));
$page = filter_var(
    $requestMethod === 'POST' ? ($_POST['page'] ?? 1) : ($_GET['page'] ?? 1),
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
) ?: 1;
$perPage = 10;
$totalRows = 0;
$totalPages = 1;
$reservations = [];
$tabCounts = ['today' => 0, 'tomorrow' => 0, 'later' => 0];
$upcomingPaidCount = 0;
$stats = ['total' => 0, 'cancelled' => 0];
$revenueTotal = 0.0;
$pageError = '';
$flashMessage = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

if ($requestMethod === 'POST') {
    requireValidCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
    $reservationId = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    try {
        if (!$reservationId || $reservationId < 1 || $action !== 'mark_paid') {
            throw new InvalidArgumentException('Aksi reservasi tidak valid.');
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT reservation_status FROM reservation WHERE reservation_id = :id FOR UPDATE');
        $stmt->execute(['id' => $reservationId]);
        $status = $stmt->fetchColumn();
        if ($status !== 'active') throw new InvalidArgumentException('Reservasi aktif tidak ditemukan.');

        $stmt = $pdo->prepare('SELECT total_payment FROM invoice WHERE reservation_id = :id');
        $stmt->execute(['id' => $reservationId]);
        $amount = $stmt->fetchColumn();
        if ($amount === false) throw new InvalidArgumentException('Invoice reservasi tidak ditemukan.');
        $stmt = $pdo->prepare("INSERT INTO payment (reservation_id, payment_type, payment_status, amount) VALUES (:id, 'cash', 'paid', :amount) ON CONFLICT (reservation_id) DO UPDATE SET payment_type = 'cash', payment_status = 'paid', amount = EXCLUDED.amount, updated_at = CURRENT_TIMESTAMP");
        $stmt->execute(['id' => $reservationId, 'amount' => $amount]);
        $_SESSION['admin_flash'] = 'Pembayaran tunai dicatat.';
        $pdo->commit();
        $redirectParams = ['period' => $period];
        if ($period === 'date') $redirectParams['date'] = $date;
        if ($query !== '') $redirectParams['q'] = $query;
        if ($page > 1) $redirectParams['page'] = $page;
        header('Location: dashboard.php?' . http_build_query($redirectParams));
        exit;
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pageError = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Admin dashboard action error: ' . $e->getMessage());
        $pageError = 'Aksi reservasi gagal disimpan.';
    }
}

$isExport = ($_GET['export'] ?? '') === 'csv';

try {
    $statsStmt = $pdo->query("SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE reservation_status = 'inactive') AS cancelled FROM reservation");
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'cancelled' => 0];
    $revenueTotal = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payment WHERE payment_status = 'paid'")->fetchColumn();

    $countsStmt = $pdo->prepare("SELECT
        COUNT(*) FILTER (WHERE ts.slot_date = CAST(:today AS date))::integer AS today_count,
        COUNT(*) FILTER (WHERE ts.slot_date = CAST(:tomorrow AS date))::integer AS tomorrow_count,
        COUNT(*) FILTER (WHERE ts.slot_date > CAST(:tomorrow_later AS date))::integer AS later_count,
        COUNT(*) FILTER (
            WHERE r.reservation_status = 'active'
              AND p.payment_status = 'paid'
              AND p.refund_status = 'not_requested'
              AND (
                  ts.slot_date > CAST(:upcoming_today_a AS date)
                  OR (ts.slot_date = CAST(:upcoming_today_b AS date) AND ts.start_time > CAST(:upcoming_now AS time))
              )
        )::integer AS upcoming_paid_count
        FROM reservation r
        JOIN time_slot ts ON ts.slot_id = r.slot_id
        LEFT JOIN payment p ON p.reservation_id = r.reservation_id");
    $countsStmt->execute([
        'today' => $today->format('Y-m-d'),
        'tomorrow' => $tomorrow->format('Y-m-d'),
        'tomorrow_later' => $tomorrow->format('Y-m-d'),
        'upcoming_today_a' => $today->format('Y-m-d'),
        'upcoming_today_b' => $today->format('Y-m-d'),
        'upcoming_now' => $now->format('H:i:s'),
    ]);
    $countRow = $countsStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $tabCounts = [
        'today' => (int) ($countRow['today_count'] ?? 0),
        'tomorrow' => (int) ($countRow['tomorrow_count'] ?? 0),
        'later' => (int) ($countRow['later_count'] ?? 0),
    ];
    $upcomingPaidCount = (int) ($countRow['upcoming_paid_count'] ?? 0);

    $where = [];
    $params = [];
    if ($period === 'today') {
        $where[] = 'ts.slot_date = CAST(:filter_date AS date)';
        $params['filter_date'] = $today->format('Y-m-d');
    } elseif ($period === 'tomorrow') {
        $where[] = 'ts.slot_date = CAST(:filter_date AS date)';
        $params['filter_date'] = $tomorrow->format('Y-m-d');
    } elseif ($period === 'later') {
        $where[] = 'ts.slot_date > CAST(:filter_date AS date)';
        $params['filter_date'] = $tomorrow->format('Y-m-d');
    } else {
        $where[] = 'ts.slot_date = CAST(:filter_date AS date)';
        $params['filter_date'] = $date;
    }

    if ($query !== '') {
        $searchParts = [
            buildFtsMatchCondition(ftsUserNameVectorExpression('u'), 'name', $query, $params),
            buildFtsMatchCondition(ftsServiceVectorExpression('s'), 'service', $query, $params),
            '(ads.additional_service_id IS NOT NULL AND ' . buildFtsMatchCondition(ftsAdditionalServiceVectorExpression('ads'), 'addon', $query, $params) . ')',
        ];
        if (preg_match('/\d/', $query) === 1) {
            $searchParts[] = 'u.phone_number ILIKE :phone_query';
            $params['phone_query'] = '%' . $query . '%';
        }
        $reservationIdMatch = extractSearchNumericId($query, ['PMN-']);
        if ($reservationIdMatch !== null) {
            $searchParts[] = 'r.reservation_id = :id_query';
            $params['id_query'] = $reservationIdMatch;
        }
        $where[] = '(' . implode(' OR ', $searchParts) . ')';
    }

    $baseQuery = "FROM reservation r
        JOIN users u ON u.user_id = r.user_id
        JOIN service s ON s.service_id = r.service_id
        JOIN time_slot ts ON ts.slot_id = r.slot_id
        LEFT JOIN additional_service ads ON ads.additional_service_id = r.additional_service_id
        LEFT JOIN invoice i ON i.reservation_id = r.reservation_id
        LEFT JOIN payment p ON p.reservation_id = r.reservation_id
        WHERE " . implode(' AND ', $where);

    $selectColumns = "SELECT r.reservation_id, r.reservation_status, r.customer_message,
            r.service_price, r.additional_service_price,
            u.full_name, u.phone_number,
            s.service_name, ads.additional_service_name,
            ts.slot_date, ts.start_time, ts.end_time,
            COALESCE(i.total_payment, COALESCE(r.service_price, 0) + COALESCE(r.additional_service_price, 0)) AS total_payment,
            p.payment_status, p.payment_type, p.refund_status";

    if ($isExport) {
        $exportStmt = $pdo->prepare("$selectColumns $baseQuery ORDER BY ts.slot_date, ts.start_time, r.reservation_id");
        $exportStmt->execute($params);
        $exportRows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="reservations.csv"');
        $output = fopen('php://output', 'wb');
        fputcsv($output, ['Customer', 'Phone', 'Date', 'Time', 'Service', 'Additional Service', 'Total', 'Reservation Status', 'Payment Status']);
        foreach ($exportRows as $row) {
            fputcsv($output, [
                $row['full_name'],
                $row['phone_number'],
                $row['slot_date'],
                substr((string) $row['start_time'], 0, 5),
                $row['service_name'],
                $row['additional_service_name'] ?? '',
                $row['total_payment'],
                $row['reservation_status'],
                $row['payment_status'] ?? 'pending',
            ]);
        }
        fclose($output);
        exit;
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) $baseQuery");
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = min($page, $totalPages);

    $stmt = $pdo->prepare("$selectColumns $baseQuery ORDER BY ts.slot_date, ts.start_time, r.reservation_id LIMIT :limit OFFSET :offset");
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin dashboard data error: ' . $e->getMessage());
    $reservations = [];
    $stats = ['total' => 0, 'cancelled' => 0];
    $revenueTotal = 0.0;
    $pageError = 'Data reservasi gagal dimuat.';
}

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$dashboardUrl = static function (array $overrides = []) use ($period, $date, $query, $page): string {
    $targetPeriod = $overrides['period'] ?? $period;
    $params = ['period' => $targetPeriod];
    if ($targetPeriod === 'date') {
        $params['date'] = $overrides['date'] ?? $date;
    }
    $targetQuery = array_key_exists('q', $overrides) ? $overrides['q'] : $query;
    if ($targetQuery !== '') {
        $params['q'] = $targetQuery;
    }
    $targetPage = $overrides['page'] ?? $page;
    if ($targetPage > 1) {
        $params['page'] = $targetPage;
    }
    return 'dashboard.php?' . http_build_query($params);
};

$exportParams = ['period' => $period, 'export' => 'csv'];
if ($period === 'date') $exportParams['date'] = $date;
if ($query !== '') $exportParams['q'] = $query;

$analyticsDate = match ($period) {
    'tomorrow' => $tomorrow->format('Y-m-d'),
    'date' => $date,
    default => $today->format('Y-m-d'),
};

$dateInputValue = $period === 'later' ? '' : $date;
$periodDescription = match ($period) {
    'today' => 'Hari ini (' . $today->format('d/m/Y') . ')',
    'tomorrow' => 'Besok (' . $tomorrow->format('d/m/Y') . ')',
    'later' => 'Lusa dan seterusnya',
    default => 'Tanggal ' . DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone)->format('d/m/Y'),
};

$adminPageTitle = 'Dashboard | Pemon Admin';
$adminPageScript = '../assets/js/admin-dashboard.js';
?>
<?php require __DIR__ . '/includes/header.php'; ?>

  <main class="lg:ml-72 px-4 sm:px-8 py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold">Reservasi &amp; Operasional</h1>
        <p class="text-sm text-slate-500 mt-1">Kelola jadwal pelanggan, detail layanan, perubahan jadwal, dan pengembalian dana.</p>
      </div>
      <a href="dashboard.php?<?= $escape(http_build_query($exportParams)) ?>" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-50 text-slate-800 text-sm font-semibold hover:bg-indigo-100">
        <span class="material-symbols-outlined text-[18px]">download</span>Export Log
      </a>
    </div>

    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 mt-6">
      <div class="bg-white rounded-2xl p-5 flex items-center justify-between shadow-sm">
        <div>
          <p class="text-xs font-semibold tracking-wide text-slate-500">TOTAL RESERVASI (ALL TIME)</p>
          <p class="text-4xl font-extrabold mt-1"><?= (int) $stats['total'] ?></p>
        </div>
        <div class="w-12 h-12 rounded-xl bg-emerald-100 text-[#0d3b36] flex items-center justify-center">
          <span class="material-symbols-outlined">calendar_today</span>
        </div>
      </div>
      <a href="reservations.php?date=<?= $escape($analyticsDate) ?>" class="bg-white rounded-2xl p-5 flex items-center justify-between shadow-sm hover:shadow-md hover:ring-2 hover:ring-emerald-700/15 transition focus:outline-none focus:ring-2 focus:ring-emerald-700" aria-label="Lihat analitik pemasukan dan reservasi">
        <div>
          <p class="text-xs font-semibold tracking-wide text-slate-500">TOTAL PEMASUKAN</p>
          <p class="text-2xl sm:text-3xl font-extrabold mt-1">Rp <?= number_format($revenueTotal, 0, ',', '.') ?></p>
          <p class="text-xs text-emerald-800 font-semibold mt-2">Lihat grafik &amp; reservasi <span aria-hidden="true">→</span></p>
        </div>
        <div class="w-12 h-12 rounded-xl bg-emerald-100 text-[#0d3b36] flex items-center justify-center">
          <span class="material-symbols-outlined">monitoring</span>
        </div>
      </a>
      <div class="bg-white rounded-2xl p-5 flex items-center justify-between shadow-sm">
        <div>
          <p class="text-xs font-semibold tracking-wide text-slate-500">TOTAL DIBATALKAN (ALL TIME)</p>
          <p class="text-4xl font-extrabold mt-1"><?= (int) $stats['cancelled'] ?></p>
        </div>
        <div class="w-12 h-12 rounded-xl bg-red-100 text-red-600 flex items-center justify-center">
          <span class="material-symbols-outlined">event_busy</span>
        </div>
      </div>
    </section>

    <?php if ($pageError !== ''): ?><p class="mt-5 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($pageError) ?></p><?php endif; ?>
    <?php if ($flashMessage !== ''): ?><p class="mt-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><?= $escape($flashMessage) ?></p><?php endif; ?>

    <section class="bg-white rounded-2xl shadow-sm mt-6 overflow-hidden">
      <div class="border-b border-slate-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 class="text-lg font-bold">Daftar reservasi</h2>
            <p class="mt-1 text-sm text-slate-500">Hubungi pelanggan dan sepakati perubahan sebelum memindahkan jadwal atau memproses refund.</p>
          </div>
          <span class="rounded-full bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-900">Pembayaran lunas · <?= $upcomingPaidCount ?> mendatang</span>
        </div>
        <nav class="mt-4 flex flex-wrap gap-2" aria-label="Filter periode reservasi">
          <?php foreach ([['today', 'Hari ini'], ['tomorrow', 'Besok'], ['later', 'Lusa dan seterusnya']] as [$periodKey, $periodTitle]):
            $tabClass = $period === $periodKey ? 'bg-[#0d3b36] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200';
          ?>
            <a href="<?= $escape($dashboardUrl(['period' => $periodKey, 'page' => 1])) ?>" class="rounded-lg px-3 py-2 text-xs font-semibold <?= $tabClass ?>"><?= $escape($periodTitle) ?> <span class="ml-1 opacity-80"><?= $tabCounts[$periodKey] ?></span></a>
          <?php endforeach; ?>
        </nav>
      </div>

      <form method="get" action="dashboard.php" class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
        <input id="period-input" type="hidden" name="period" value="<?= $escape($period) ?>">
        <div class="flex items-center gap-2 bg-[#f8f8fd] rounded-xl px-4 py-2.5 flex-1 min-w-[200px] max-w-sm">
          <span class="material-symbols-outlined text-[18px] text-slate-500">search</span>
          <input id="search" name="q" type="search" value="<?= $escape($query) ?>" placeholder="Cari nama, layanan, atau telepon..." class="w-full bg-transparent outline-none text-sm">
        </div>
        <label class="flex items-center gap-2 bg-[#f8f8fd] rounded-xl px-4 py-2.5 text-sm">
          <span class="material-symbols-outlined text-[18px] text-slate-500">calendar_month</span>
          <span class="text-slate-500">Tanggal:</span>
          <input id="date-filter" name="date" type="date" value="<?= $escape($dateInputValue) ?>" class="bg-transparent outline-none font-semibold">
        </label>
        <?php if ($query !== ''): ?>
          <a href="<?= $escape($dashboardUrl(['q' => '', 'page' => 1])) ?>" class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-200">Hapus pencarian</a>
        <?php endif; ?>
        <div class="ml-auto flex items-center gap-3 text-xs text-slate-500">
          <span><?= $totalRows ?> reservasi</span>
          <button type="submit" class="p-2 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-slate-700" aria-label="Tampilkan">
            <span class="material-symbols-outlined text-[18px]">refresh</span>
          </button>
        </div>
      </form>

      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[980px]">
          <thead class="bg-indigo-50/60 text-[11px] tracking-wider text-slate-500 uppercase">
            <tr>
              <th class="text-left font-semibold px-4 py-3">Nama</th>
              <th class="text-left font-semibold px-4 py-3">Nomor Telepon</th>
              <th class="text-left font-semibold px-4 py-3">Layanan</th>
              <th class="text-left font-semibold px-4 py-3">Jadwal</th>
              <th class="text-left font-semibold px-4 py-3">Status Pembayaran</th>
              <th class="text-right font-semibold px-4 py-3">Actions</th>
            </tr>
          </thead>
          <tbody id="res-body" class="divide-y divide-slate-100">
            <?php if ($reservations === []): ?>
              <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Tidak ada reservasi untuk <?= $escape($periodDescription) ?>.</td></tr>
            <?php else: foreach ($reservations as $reservation):
              $cancelled = $reservation['reservation_status'] === 'inactive';
              $paid = $reservation['payment_status'] === 'paid';
              $refunded = $reservation['payment_status'] === 'refunded';
              $refundStatus = (string) ($reservation['refund_status'] ?? 'not_requested');
              $reservationStart = new DateTimeImmutable((string) $reservation['slot_date'] . ' ' . (string) $reservation['start_time'], $timezone);
              $dateLabel = $reservationStart->format('d/m/Y');
              $startTime = substr((string) $reservation['start_time'], 0, 5);
              $endTime = !empty($reservation['end_time']) ? substr((string) $reservation['end_time'], 0, 5) : '';
              $canHandleUpcoming = !$cancelled && $paid && $refundStatus === 'not_requested' && $reservationStart > $now;
              $paymentType = trim((string) ($reservation['payment_type'] ?? ''));
              if ($refunded) {
                  $paymentDetailLabel = 'Refund';
              } elseif ($cancelled) {
                  $paymentDetailLabel = $paid ? 'Lunas (Menunggu Refund)' : 'Dibatalkan';
              } elseif ($paid) {
                  $paymentDetailLabel = $paymentType !== '' ? 'Lunas (' . $paymentType . ')' : 'Lunas';
              } else {
                  $paymentDetailLabel = 'Belum dibayar';
              }
            ?>
              <tr class="reservation-row <?= $cancelled ? 'bg-red-50/60 text-slate-400' : 'hover:bg-slate-50' ?>"
                  data-id="<?= (int) $reservation['reservation_id'] ?>"
                  data-name="<?= $escape($reservation['full_name']) ?>"
                  data-phone="<?= $escape($reservation['phone_number']) ?>"
                  data-service="<?= $escape($reservation['service_name']) ?>"
                  data-additional-service="<?= $escape($reservation['additional_service_name'] ?? '') ?>"
                  data-additional-service-price="<?= $escape($reservation['additional_service_price'] ?? '') ?>"
                  data-date="<?= $escape($dateLabel) ?>"
                  data-time="<?= $escape($startTime) ?>"
                  data-end-time="<?= $escape($endTime) ?>"
                  data-price="<?= $escape($reservation['total_payment'] ?? 0) ?>"
                  data-payment-label="<?= $escape($paymentDetailLabel) ?>"
                  data-status="<?= $cancelled ? 'Dibatalkan' : 'Aktif' ?>"
                  data-message="<?= $escape($reservation['customer_message'] ?? '') ?>">
                <td class="px-4 py-4">
                  <p class="font-semibold <?= $cancelled ? 'line-through' : 'text-slate-900' ?>"><?= $escape($reservation['full_name']) ?></p>
                </td>
                <td class="px-4 py-4 font-mono text-xs"><?= $escape($reservation['phone_number']) ?></td>
                <td class="px-4 py-4">
                  <p class="font-semibold <?= $cancelled ? 'line-through' : 'text-slate-900' ?>"><?= $escape($reservation['service_name']) ?></p>
                  <?php if (!empty($reservation['additional_service_name'])): ?>
                    <p class="mt-1 text-xs text-slate-500">+ <?= $escape($reservation['additional_service_name']) ?></p>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-4">
                  <p class="<?= $cancelled ? '' : 'text-slate-900' ?>"><?= $escape($dateLabel) ?></p>
                  <p class="text-xs text-slate-500"><?= $escape($endTime !== '' ? $startTime . '–' . $endTime : $startTime) ?> WIB</p>
                </td>
                <td class="px-4 py-4">
                  <?php if ($refunded): ?>
                    <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">Refund</span>
                  <?php elseif ($cancelled): ?>
                    <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">Dibatalkan</span>
                  <?php elseif ($paid): ?>
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Lunas</span>
                  <?php else: ?>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Belum dibayar</span>
                  <?php endif; ?>
                  <?php if ($paymentType !== '' && !$cancelled): ?>
                    <p class="mt-1 text-xs text-slate-500"><?= $escape($paymentType) ?></p>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-4 text-right">
                  <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" data-act="detail" class="rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-indigo-100">Detail</button>
                    <?php if ($canHandleUpcoming): ?>
                      <button type="button" class="open-reschedule rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-900 hover:bg-emerald-100" data-reservation-id="<?= (int) $reservation['reservation_id'] ?>" data-customer="<?= $escape($reservation['full_name']) ?>" data-current="<?= $escape($reservationStart->format('d/m/Y H:i')) ?>" data-current-date="<?= $escape($reservationStart->format('Y-m-d')) ?>" data-current-hour="<?= $escape($reservationStart->format('H')) ?>">Reschedule</button>
                      <button type="button" class="cancel-affected-reservation rounded-lg bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-60" data-reservation-id="<?= (int) $reservation['reservation_id'] ?>" data-customer="<?= $escape($reservation['full_name']) ?>">Refund</button>
                    <?php elseif (!$cancelled && !$paid && !$refunded): ?>
                      <button type="button" data-act="pay" class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white">Catat Tunai</button>
                    <?php elseif ($cancelled && $paid): ?>
                      <a href="refunds.php?q=<?= (int) $reservation['reservation_id'] ?>" class="rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800">Lihat Refund</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <nav class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4" aria-label="Navigasi halaman reservasi">
        <p class="text-sm text-slate-500">Halaman <?= $page ?> dari <?= $totalPages ?> · <?= $totalRows ?> reservasi (<?= $escape($periodDescription) ?>)</p>
        <div class="flex flex-wrap items-center gap-2">
          <?php if ($page > 1): ?><a href="<?= $escape($dashboardUrl(['page' => $page - 1])) ?>" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Sebelumnya</a><?php else: ?><span class="rounded-lg border border-slate-100 px-4 py-2 text-sm text-slate-300">Sebelumnya</span><?php endif; ?>
          <?php if ($totalPages > 1):
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $startPage + 4);
            $startPage = max(1, $endPage - 4);
            for ($p = $startPage; $p <= $endPage; $p++):
          ?>
            <?php if ($p === $page): ?>
              <span aria-current="page" class="rounded-lg bg-[#0d3b36] px-3 py-2 text-sm font-semibold text-white"><?= $p ?></span>
            <?php else: ?>
              <a href="<?= $escape($dashboardUrl(['page' => $p])) ?>" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><?= $p ?></a>
            <?php endif; ?>
          <?php endfor; endif; ?>
          <?php if ($page < $totalPages): ?><a href="<?= $escape($dashboardUrl(['page' => $page + 1])) ?>" class="rounded-lg bg-[#0d3b36] px-4 py-2 text-sm font-semibold text-white hover:bg-[#082724]">Berikutnya</a><?php else: ?><span class="rounded-lg bg-slate-100 px-4 py-2 text-sm text-slate-400">Berikutnya</span><?php endif; ?>
        </div>
      </nav>
    </section>

    <input id="admin-dashboard-csrf" type="hidden" value="<?= $escape($csrfToken) ?>">
    <dialog id="reschedule-dialog" class="w-[min(96vw,82rem)] max-h-[92vh] overflow-hidden rounded-2xl bg-white p-0 text-[#0d3b36] shadow-2xl backdrop:bg-slate-900/40">
      <div class="grid max-h-[92vh] overflow-y-auto lg:grid-cols-[22.5rem_minmax(0,1fr)] lg:overflow-hidden">
        <form id="reschedule-form" class="space-y-5 bg-white p-6 lg:max-h-[92vh] lg:overflow-y-auto lg:border-r lg:border-slate-100">
          <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Penanganan reservasi</p>
            <h2 class="mt-1 text-xl font-bold text-slate-900">Reschedule jadwal</h2>
            <p id="reschedule-customer" class="mt-2 text-sm text-slate-600"></p>
            <p id="reschedule-current" class="text-sm text-slate-500"></p>
          </div>
          <input id="reschedule-id" type="hidden">
          <label class="block text-sm font-semibold text-slate-900">Tanggal baru
            <input id="reschedule-date" type="date" required min="<?= $escape($today->format('Y-m-d')) ?>" class="mt-2 block w-full rounded-xl border border-slate-200 px-3 py-3 font-normal text-slate-800">
          </label>
          <label class="block text-sm font-semibold text-slate-900">Slot yang tersedia
            <select id="reschedule-slot" required disabled class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-3 py-3 font-normal text-slate-800"><option value="">Pilih tanggal terlebih dahulu</option></select>
            <span class="mt-1.5 block text-xs font-normal text-slate-500">Klik tanggal dan jam pada kalender di sebelah kanan untuk memilih slot pengganti.</span>
          </label>
          <label class="block text-sm font-semibold text-slate-900">Catatan kendala
            <input id="reschedule-reason" maxlength="500" value="Kendala operasional" class="mt-2 block w-full rounded-xl border border-slate-200 px-3 py-3 font-normal text-slate-800">
          </label>
          <label class="flex items-start gap-3 text-sm text-slate-700"><input id="reschedule-consent" type="checkbox" required class="mt-1 accent-[#0d3b36]">Saya sudah menghubungi pelanggan dan pelanggan menyetujui jadwal baru ini.</label>
          <p id="reschedule-message" role="status" aria-live="polite" class="hidden rounded-xl px-4 py-3 text-sm"></p>
          <div class="flex justify-end gap-3 pt-1">
            <button type="button" id="close-reschedule" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Kembali</button>
            <button id="submit-reschedule" type="submit" disabled class="rounded-xl bg-[#0d3b36] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#082724] disabled:cursor-not-allowed disabled:bg-slate-300">Pindahkan reservasi</button>
          </div>
        </form>

        <section aria-label="Kalender ketersediaan jadwal pengganti" class="flex min-w-0 flex-col bg-[#fafafa] lg:max-h-[92vh] lg:overflow-hidden">
          <div class="flex items-start justify-between gap-3 border-b border-slate-100 bg-white px-5 py-4">
            <div>
              <p class="text-[11px] font-semibold uppercase tracking-widest text-slate-500">Ketersediaan Reservasi</p>
              <h3 class="mt-0.5 text-lg font-extrabold text-[#0d3b36]">Kalender Jadwal Pengganti</h3>
              <p class="mt-0.5 text-xs text-slate-500">Lihat jam yang masih memiliki kapasitas barber. Jumlah mencakup reservasi aktif dan pembayaran yang sedang diproses.</p>
            </div>
            <button type="button" id="close-reschedule-top" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup jendela reschedule">
              <span class="material-symbols-outlined">close</span>
            </button>
          </div>

          <div class="grid min-h-0 flex-1 overflow-y-auto xl:grid-cols-[1.15fr_0.85fr] xl:overflow-hidden">
            <div class="bg-[#fafafa] p-5 xl:overflow-y-auto">
              <div class="mb-4 flex items-center justify-between gap-2">
                <button type="button" id="reschedule-cal-prev" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-[#0d3b36] hover:bg-gray-50 disabled:cursor-not-allowed disabled:border-gray-100 disabled:bg-gray-50 disabled:text-gray-300" aria-label="Bulan sebelumnya">&larr;</button>
                <h4 id="reschedule-cal-month" class="text-base font-bold text-[#0d3b36]">Memuat kalender…</h4>
                <div class="flex items-center gap-1.5">
                  <button type="button" id="reschedule-cal-next" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-[#0d3b36] hover:bg-gray-50 disabled:cursor-not-allowed disabled:border-gray-100 disabled:bg-gray-50 disabled:text-gray-300" aria-label="Bulan berikutnya">&rarr;</button>
                  <button type="button" id="reschedule-cal-today" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-[#0d3b36] hover:bg-gray-50">Hari ini</button>
                </div>
              </div>

              <div class="mb-2.5 grid grid-cols-7 gap-1.5 text-center text-xs font-semibold text-gray-500">
                <span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span>
              </div>
              <div id="reschedule-cal-grid" class="grid grid-cols-7 gap-1.5" aria-live="polite">
                <div class="col-span-7 rounded-xl border border-gray-100 bg-white px-4 py-10 text-center text-xs text-gray-500">Memuat ketersediaan kalender…</div>
              </div>
              <p id="reschedule-cal-error" role="alert" class="mt-4 hidden rounded-xl bg-red-50 px-4 py-3 text-xs text-red-700"></p>
              <p class="mt-4 text-xs text-gray-500">Jadwal tersedia setiap satu jam. Kapasitas mengikuti jumlah barber yang bertugas.</p>
            </div>

            <div class="border-t border-slate-100 bg-white p-5 xl:border-l xl:border-t-0 xl:overflow-y-auto">
              <p class="text-[11px] font-semibold uppercase tracking-widest text-gray-500">Pilihan waktu</p>
              <h4 id="reschedule-cal-date-label" class="mt-1 text-base font-bold text-[#0d3b36]">Memuat tanggal…</h4>
              <p id="reschedule-cal-slot-summary" class="mt-1 text-xs text-gray-500">Memuat ketersediaan jadwal…</p>
              <div id="reschedule-cal-slots" class="mt-4 space-y-2.5" aria-live="polite"></div>
            </div>
          </div>
        </section>
      </div>
    </dialog>
  </main>

  <div id="detail-modal" class="modal hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
      <div class="flex items-center justify-between px-6 py-4 bg-indigo-50/60">
        <h3 class="font-bold text-lg">Detail Reservasi</h3>
        <button data-close-modal class="p-1 rounded-lg hover:bg-white/70"><span class="material-symbols-outlined">close</span></button>
      </div>
      <dl id="detail-body" class="px-6 py-5 text-sm grid grid-cols-3 gap-y-3"></dl>
      <div class="px-6 pb-5 flex justify-end">
        <button data-close-modal class="px-4 py-2 rounded-xl bg-slate-100 text-sm font-semibold text-slate-600 hover:bg-slate-200">Tutup</button>
      </div>
    </div>
  </div>

  <form id="reservation-action-form" method="post" action="dashboard.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
    <input type="hidden" name="reservation_id" id="action-reservation-id">
    <input type="hidden" name="action" id="reservation-action">
    <input type="hidden" name="period" value="<?= $escape($period) ?>">
    <input type="hidden" name="date" value="<?= $escape($date) ?>">
    <input type="hidden" name="q" value="<?= $escape($query) ?>">
    <input type="hidden" name="page" value="<?= $page ?>">
  </form>

<?php require __DIR__ . '/includes/footer.php'; ?>
