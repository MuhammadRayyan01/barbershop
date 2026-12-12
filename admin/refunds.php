<?php
require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';
require_once __DIR__ . '/../backend/config/refund_reconciliation.php';

$csrfToken = getCsrfToken();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$source = $requestMethod === 'POST' ? $_POST : $_GET;

$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);
$parseDate = static function ($value) use ($timezone) {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
    return $parsed && $parsed->format('Y-m-d') === $value ? $parsed : false;
};

$query = trim((string) ($source['q'] ?? ''));
$statusFilter = $source['status'] ?? 'all';
if (!in_array($statusFilter, ['all', 'waiting', 'refunded'], true)) $statusFilter = 'all';

$range = $source['range'] ?? 'all';
if (!in_array($range, ['all', 'day', 'custom'], true)) $range = 'all';

$date = (string) ($source['date'] ?? $today->format('Y-m-d'));
$selectedDate = $parseDate($date);
if (!$selectedDate) {
    $selectedDate = $today;
    $date = $today->format('Y-m-d');
}

$customStartValue = (string) ($source['start_date'] ?? $today->modify('-29 days')->format('Y-m-d'));
$customEndValue = (string) ($source['end_date'] ?? $today->format('Y-m-d'));

$page = filter_var($source['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$perPage = 10;

$pageError = '';
$flashMessage = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

$periodStart = null;
$periodEndExclusive = null;
if ($range === 'day') {
    $periodStart = $selectedDate;
    $periodEndExclusive = $selectedDate->modify('+1 day');
    $periodLabel = 'Tanggal ' . $selectedDate->format('d/m/Y');
} elseif ($range === 'custom') {
    $customStart = $parseDate($customStartValue);
    $customEnd = $parseDate($customEndValue);
    if (!$customStart || !$customEnd || $customEnd < $customStart) {
        $customStart = $today->modify('-29 days');
        $customEnd = $today;
        $customStartValue = $customStart->format('Y-m-d');
        $customEndValue = $customEnd->format('Y-m-d');
        $pageError = 'Rentang tanggal tidak valid. Rentang 30 hari terakhir ditampilkan.';
    }
    $periodStart = $customStart;
    $periodEndExclusive = $customEnd->modify('+1 day');
    $periodLabel = $customStart->format('d/m/Y') . '–' . $customEnd->format('d/m/Y');
} else {
    $periodLabel = 'Semua waktu';
}

$buildRefundsUrl = static function (array $overrides = []) use ($query, $statusFilter, $range, $date, $customStartValue, $customEndValue, $page): string {
    $params = [
        'q' => $overrides['q'] ?? $query,
        'status' => $overrides['status'] ?? $statusFilter,
        'range' => $overrides['range'] ?? $range,
    ];
    if ($params['range'] === 'day') {
        $params['date'] = $overrides['date'] ?? $date;
    } elseif ($params['range'] === 'custom') {
        $params['start_date'] = $overrides['start_date'] ?? $customStartValue;
        $params['end_date'] = $overrides['end_date'] ?? $customEndValue;
    }
    $targetPage = $overrides['page'] ?? $page;
    if ((int) $targetPage > 1) {
        $params['page'] = (int) $targetPage;
    }
    if (!empty($overrides['export'])) {
        $params['export'] = $overrides['export'];
    }
    if ($params['q'] === '') {
        unset($params['q']);
    }
    return 'refunds.php' . ($params !== [] ? '?' . http_build_query($params) : '');
};

if ($requestMethod === 'POST') {
    requireValidCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
    $reservationId = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT);
    try {
        if (!$reservationId || $reservationId < 1) throw new InvalidArgumentException('ID reservasi tidak valid.');
        $stmt = $pdo->prepare("UPDATE payment p
            SET payment_status = 'refunded',
                refund_status = 'completed',
                refunded_at = clock_timestamp() AT TIME ZONE 'Asia/Jakarta',
                updated_at = CURRENT_TIMESTAMP
            FROM reservation r
            WHERE r.reservation_id = p.reservation_id
              AND p.reservation_id = :id
              AND p.payment_status = 'paid'
              AND p.refund_method = 'manual'
              AND p.refund_status = 'pending'
              AND r.reservation_status = 'inactive'
            RETURNING p.reservation_id");
        $stmt->execute(['id' => $reservationId]);
        if (!$stmt->fetchColumn()) throw new InvalidArgumentException('Refund manual hanya dapat dicatat selesai untuk reservasi dibatalkan dengan metode refund manual yang berstatus menunggu.');
        $_SESSION['admin_flash'] = 'Status refund manual dicatat selesai. Pastikan dana sudah dikirim ke rekening/e-wallet pelanggan.';
        header('Location: ' . $buildRefundsUrl());
        exit;
    } catch (InvalidArgumentException $e) {
        $pageError = $e->getMessage();
    } catch (PDOException $e) {
        error_log('Admin refund update error: ' . $e->getMessage());
        $pageError = 'Status refund gagal disimpan.';
    }
}

$isExport = ($_GET['export'] ?? '') === 'csv';
$refunds = [];
$totalFiltered = 0;
$totalPages = 1;
$stats = ['total' => 0, 'waiting' => 0, 'refunded_amount' => 0.0];

try {
    $rangeFilterSql = $range === 'all'
        ? ''
        : ' AND i.created_at >= CAST(:period_start AS timestamp) AND i.created_at < CAST(:period_end AS timestamp)';
    $rangeParams = $range === 'all' ? [] : [
        'period_start' => $periodStart->format('Y-m-d 00:00:00'),
        'period_end' => $periodEndExclusive->format('Y-m-d 00:00:00'),
    ];

    $statsStmt = $pdo->prepare("SELECT
        COUNT(*) AS total,
        COUNT(*) FILTER (WHERE p.payment_status = 'paid') AS waiting,
        COALESCE(SUM(i.total_payment) FILTER (WHERE p.payment_status = 'refunded'), 0) AS refunded_amount
        FROM reservation r
        JOIN invoice i ON i.reservation_id = r.reservation_id
        JOIN payment p ON p.reservation_id = r.reservation_id
        WHERE r.reservation_status = 'inactive'
          AND p.payment_status IN ('paid', 'refunded')" . $rangeFilterSql);
    $statsStmt->execute($rangeParams);
    $statsRow = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'waiting' => 0, 'refunded_amount' => 0];
    $stats = [
        'total' => (int) $statsRow['total'],
        'waiting' => (int) $statsRow['waiting'],
        'refunded_amount' => (float) $statsRow['refunded_amount'],
    ];

    $where = ["r.reservation_status = 'inactive'", "p.payment_status IN ('paid', 'refunded')"];
    $params = $rangeParams;
    if ($range !== 'all') {
        $where[] = 'i.created_at >= CAST(:period_start AS timestamp) AND i.created_at < CAST(:period_end AS timestamp)';
    }
    if ($statusFilter === 'waiting') {
        $where[] = "p.payment_status = 'paid'";
    } elseif ($statusFilter === 'refunded') {
        $where[] = "p.payment_status = 'refunded'";
    }
    if ($query !== '') {
        $searchParts = [
            buildFtsMatchCondition(ftsInvoiceCustomerVectorExpression('i'), 'customer', $query, $params),
            buildFtsMatchCondition(ftsServiceVectorExpression('s'), 'service', $query, $params),
            '(ads.additional_service_id IS NOT NULL AND ' . buildFtsMatchCondition(ftsAdditionalServiceVectorExpression('ads'), 'addon', $query, $params) . ')',
        ];
        if (preg_match('/\d/', $query) === 1) {
            $searchParts[] = 'i.phone_number ILIKE :phone_query';
            $params['phone_query'] = '%' . $query . '%';
        }
        $invoiceIdMatch = extractSearchNumericId($query, ['INV-']);
        if ($invoiceIdMatch !== null) {
            $searchParts[] = 'i.invoice_id = :invoice_id';
            $params['invoice_id'] = $invoiceIdMatch;
        }
        $reservationIdMatch = extractSearchNumericId($query, ['PMN-']);
        if ($reservationIdMatch !== null) {
            $searchParts[] = 'r.reservation_id = :reservation_id';
            $params['reservation_id'] = $reservationIdMatch;
        }
        $where[] = '(' . implode(' OR ', $searchParts) . ')';
    }

    $joins = "FROM reservation r
        JOIN invoice i ON i.reservation_id = r.reservation_id
        JOIN service s ON s.service_id = r.service_id
        LEFT JOIN additional_service ads ON ads.additional_service_id = r.additional_service_id
        JOIN payment p ON p.reservation_id = r.reservation_id";
    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) $joins WHERE $whereSql");
    $countStmt->execute($params);
    $totalFiltered = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalFiltered / $perPage));
    $page = min($page, $totalPages);

    $hasDestinationColumns = paymentHasRefundDestinationColumns($pdo);
    $destinationSelectSql = $hasDestinationColumns
        ? 'p.refund_destination_channel, p.refund_destination_account, p.refund_destination_name,'
        : 'NULL::text AS refund_destination_channel, NULL::text AS refund_destination_account, NULL::text AS refund_destination_name,';

    $listSql = "SELECT r.reservation_id, i.invoice_id, i.customer_name, i.phone_number,
            s.service_name, ads.additional_service_name, i.total_payment, i.created_at,
            p.payment_status, p.payment_type, p.refund_method, p.refund_status, p.refund_reason,
            $destinationSelectSql
            CASE WHEN p.payment_status = 'refunded' THEN 'refunded'
                 WHEN p.payment_status = 'paid' AND p.refund_method = 'manual' AND p.refund_status = 'pending' THEN 'manual_pending'
                 WHEN p.payment_status = 'paid' AND p.refund_method = 'gateway' AND p.refund_status = 'pending' THEN 'gateway_pending'
                 WHEN p.payment_status = 'paid' AND p.refund_status = 'failed' THEN 'failed'
                 ELSE 'waiting' END AS state
        $joins
        WHERE $whereSql
        ORDER BY i.created_at DESC, i.invoice_id DESC";
    if (!$isExport) {
        $listSql .= ' LIMIT :limit OFFSET :offset';
    }

    $stmt = $pdo->prepare($listSql);
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    if (!$isExport) {
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    }
    $stmt->execute();
    $refunds = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin refund list error: ' . $e->getMessage());
    $refunds = [];
    $totalFiltered = 0;
    $totalPages = 1;
    $page = 1;
    $stats = ['total' => 0, 'waiting' => 0, 'refunded_amount' => 0.0];
    $pageError = 'Riwayat refund gagal dimuat.';
}

if ($isExport) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="refund-history.csv"');
    $output = fopen('php://output', 'wb');
    fputcsv($output, ['Invoice ID', 'Reservation ID', 'Date', 'Customer', 'Phone', 'Service', 'Additional service', 'Total', 'Refund Method', 'Refund Status', 'Destination Channel', 'Destination Account', 'Destination Name']);
    foreach ($refunds as $refund) {
        fputcsv($output, [
            $refund['invoice_id'],
            $refund['reservation_id'],
            $refund['created_at'],
            $refund['customer_name'],
            $refund['phone_number'],
            $refund['service_name'],
            $refund['additional_service_name'] ?? '',
            $refund['total_payment'],
            $refund['refund_method'] ?? '',
            $refund['state'],
            $refund['refund_destination_channel'] ?? '',
            $refund['refund_destination_account'] ?? '',
            $refund['refund_destination_name'] ?? '',
        ]);
    }
    fclose($output);
    exit;
}

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$stateLabels = [
    'manual_pending' => 'Menunggu Refund Manual',
    'gateway_pending' => 'Diproses Midtrans',
    'failed' => 'Refund Gagal',
    'waiting' => 'Menunggu Refund',
    'refunded' => 'Refund Selesai Dicatat',
];
$stateClasses = [
    'manual_pending' => 'bg-amber-100 text-amber-800',
    'gateway_pending' => 'bg-blue-50 text-blue-700',
    'failed' => 'bg-red-100 text-red-700',
    'waiting' => 'bg-slate-100 text-slate-700',
    'refunded' => 'bg-emerald-100 text-emerald-800',
];
$adminPageTitle = 'Refunds & Invoices | Pemon Admin';
$adminPageScript = '../assets/js/refunds.js';
?>
<?php require __DIR__ . '/includes/header.php'; ?>

  <main class="lg:ml-72 px-4 sm:px-8 py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold">Kelola Refund &amp; Invoices</h1>
        <p class="text-sm text-slate-500 mt-1">Daftar reservasi yang dibatalkan dan status pembayaran terkait.</p>
      </div>
      <div class="flex gap-2 no-print">
        <a href="<?= $escape($buildRefundsUrl(['export' => 'csv', 'page' => 1])) ?>" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-50 text-sm font-semibold hover:bg-indigo-100"><span class="material-symbols-outlined text-[18px]">download</span>Ekspor CSV</a>
        <button id="btn-print" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-50 text-sm font-semibold hover:bg-indigo-100"><span class="material-symbols-outlined text-[18px]">print</span>Cetak Rekap</button>
      </div>
    </div>

    <section class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-6">
      <div class="bg-white rounded-2xl p-5 shadow-sm">
        <p class="text-[11px] font-semibold tracking-wider text-slate-500">TOTAL PEMBATALAN</p>
        <p class="text-3xl font-extrabold mt-1"><?= (int) $stats['total'] ?></p>
        <p class="text-xs text-slate-500 mt-1.5"><?= $escape($periodLabel) ?></p>
      </div>
      <div class="bg-white rounded-2xl p-5 shadow-sm">
        <p class="text-[11px] font-semibold tracking-wider text-slate-500">REFUND TELAH DIPROSES</p>
        <p class="text-3xl font-extrabold mt-1 text-[#0d3b36]">Rp <?= number_format($stats['refunded_amount'], 0, ',', '.') ?></p>
        <p class="text-xs text-slate-500 mt-1.5"><?= $escape($periodLabel) ?></p>
      </div>
      <div class="bg-white rounded-2xl p-5 shadow-sm">
        <p class="text-[11px] font-semibold tracking-wider text-slate-500">MENUNGGU KONFIRMASI</p>
        <p class="text-3xl font-extrabold mt-1"><?= (int) $stats['waiting'] ?> Antrean</p>
        <p class="text-xs text-slate-500 mt-1.5"><?= $escape($periodLabel) ?></p>
      </div>
    </section>
    <?php if ($pageError !== ''): ?><p class="mt-5 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($pageError) ?></p><?php endif; ?>
    <?php if ($flashMessage !== ''): ?><p class="mt-5 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><?= $escape($flashMessage) ?></p><?php endif; ?>

    <section class="bg-white rounded-2xl shadow-sm mt-6 overflow-hidden">
      <form id="refund-filter-form" method="get" action="refunds.php" class="flex flex-wrap items-center gap-3 p-4 border-b border-slate-100 no-print">
        <div class="flex items-center gap-2 bg-[#f8f8fd] rounded-xl px-4 py-2.5 flex-1 min-w-[240px]">
          <span class="material-symbols-outlined text-[18px] text-slate-500">search</span>
          <input id="search" name="q" type="text" value="<?= $escape($query) ?>" placeholder="Cari nama, nomor invoice, atau layanan..." class="w-full bg-transparent outline-none text-sm">
        </div>
        <select id="status-filter" name="status" aria-label="Filter status refund" class="bg-[#f8f8fd] rounded-xl px-4 py-2.5 text-sm font-semibold outline-none">
          <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua Status</option>
          <option value="waiting" <?= $statusFilter === 'waiting' ? 'selected' : '' ?>>Menunggu Refund</option>
          <option value="refunded" <?= $statusFilter === 'refunded' ? 'selected' : '' ?>>Refund Selesai Dicatat</option>
        </select>
        <select id="range-filter" name="range" aria-label="Filter rentang waktu" class="bg-[#f8f8fd] rounded-xl px-4 py-2.5 text-sm font-semibold outline-none">
          <option value="all" <?= $range === 'all' ? 'selected' : '' ?>>Semua Waktu</option>
          <option value="day" <?= $range === 'day' ? 'selected' : '' ?>>Tanggal Tertentu</option>
          <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Rentang Waktu</option>
        </select>
        <label id="single-date-wrap" for="date-filter" class="<?= $range === 'day' ? 'flex' : 'hidden' ?> items-center gap-2 bg-[#f8f8fd] rounded-xl px-3.5 py-2 text-sm">
          <span class="text-xs font-semibold text-slate-500 whitespace-nowrap">Tanggal</span>
          <input id="date-filter" name="date" type="date" value="<?= $escape($date) ?>" <?= $range !== 'day' ? 'disabled' : '' ?> class="bg-transparent outline-none text-sm font-semibold text-slate-800">
        </label>
        <div id="custom-range-wrap" class="<?= $range === 'custom' ? 'flex' : 'hidden' ?> flex-wrap items-center gap-2">
          <label for="start-date" class="flex items-center gap-2 bg-[#f8f8fd] rounded-xl px-3.5 py-2 text-sm">
            <span class="text-xs font-semibold text-slate-500 whitespace-nowrap">Dari</span>
            <input id="start-date" name="start_date" type="date" value="<?= $escape($customStartValue) ?>" <?= $range !== 'custom' ? 'disabled' : '' ?> class="bg-transparent outline-none text-sm font-semibold text-slate-800">
          </label>
          <label for="end-date" class="flex items-center gap-2 bg-[#f8f8fd] rounded-xl px-3.5 py-2 text-sm">
            <span class="text-xs font-semibold text-slate-500 whitespace-nowrap">Sampai</span>
            <input id="end-date" name="end_date" type="date" value="<?= $escape($customEndValue) ?>" <?= $range !== 'custom' ? 'disabled' : '' ?> class="bg-transparent outline-none text-sm font-semibold text-slate-800">
          </label>
        </div>
        <button type="submit" class="inline-flex items-center gap-2 bg-[#0d3b36] hover:bg-[#082724] text-white rounded-xl px-4 py-2.5 text-sm font-semibold">Terapkan</button>
      </form>

      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[900px]">
          <thead class="bg-indigo-50/60 text-[11px] tracking-wider text-slate-500 uppercase">
            <tr>
              <th class="text-left font-semibold px-4 py-3 w-12">#</th>
              <th class="text-left font-semibold px-4 py-3">Name</th>
              <th class="text-left font-semibold px-4 py-3">Service Name</th>
              <th class="text-left font-semibold px-4 py-3">Price</th>
              <th class="text-left font-semibold px-4 py-3">Status</th>
              <th class="text-right font-semibold px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody id="ref-body" class="divide-y divide-slate-100">
            <?php if ($refunds === []): ?>
              <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Tidak ada data yang cocok.</td></tr>
            <?php else: foreach ($refunds as $index => $refund):
              $createdAtLabel = '';
              if (!empty($refund['created_at'])) {
                  try {
                      $createdAtLabel = (new DateTimeImmutable((string) $refund['created_at'], $timezone))->format('d/m/Y H:i');
                  } catch (Exception $e) {
                      $createdAtLabel = (string) $refund['created_at'];
                  }
              }
              $destChannel = trim((string) ($refund['refund_destination_channel'] ?? ''));
              $destAccount = trim((string) ($refund['refund_destination_account'] ?? ''));
              $destName = trim((string) ($refund['refund_destination_name'] ?? ''));
              $hasDestination = $destChannel !== '' && $destAccount !== '' && $destName !== '';
              $destinationSummary = $hasDestination
                  ? ($destChannel . ' - ' . $destAccount . ' (a.n. ' . $destName . ')')
                  : '';
              $rowState = $refund['state'] ?? 'waiting';
              $rowStateLabel = $stateLabels[$rowState] ?? 'Menunggu Refund';
              $rowStateClass = $stateClasses[$rowState] ?? 'bg-slate-100 text-slate-700';
              $canMarkManualComplete = $rowState === 'manual_pending';
            ?>
              <tr class="refund-row hover:bg-slate-50"
                  data-id="<?= (int) $refund['reservation_id'] ?>"
                  data-name="<?= $escape($refund['customer_name']) ?>"
                  data-phone="<?= $escape($refund['phone_number']) ?>"
                  data-service="<?= $escape($refund['service_name']) ?>"
                  data-invoice="INV-<?= str_pad((string) $refund['invoice_id'], 6, '0', STR_PAD_LEFT) ?>"
                  data-date="<?= $escape($createdAtLabel) ?>"
                  data-price="<?= $escape($refund['total_payment']) ?>"
                  data-state="<?= $escape($rowStateLabel) ?>"
                  data-refund-method="<?= $escape($refund['refund_method'] ?? 'gateway') ?>"
                  data-refund-destination="<?= $escape($destinationSummary) ?>"
                  data-refund-reason="<?= $escape($refund['refund_reason'] ?? '') ?>">
                <td class="px-4 py-4 text-slate-500"><?= (($page - 1) * $perPage) + $index + 1 ?></td>
                <td class="px-4 py-4">
                  <p class="font-bold"><?= $escape($refund['customer_name']) ?></p>
                  <p class="text-xs text-slate-500"><?= $escape($refund['phone_number']) ?> <span class="ml-2">&bull; INV-<?= str_pad((string) $refund['invoice_id'], 6, '0', STR_PAD_LEFT) ?></span><?php if ($createdAtLabel !== ''): ?><span class="ml-2">&bull; <?= $escape($createdAtLabel) ?></span><?php endif; ?></p>
                </td>
                <td class="px-4 py-4"><p class="font-bold"><?= $escape($refund['service_name']) ?></p><?php if (!empty($refund['additional_service_name'])): ?><p class="text-xs text-slate-500">+ <?= $escape($refund['additional_service_name']) ?></p><?php endif; ?><p class="text-xs text-slate-500">Reservasi #<?= (int) $refund['reservation_id'] ?></p><?php if (!empty($refund['refund_reason'])): ?><p class="text-[11px] text-slate-500 mt-0.5"><?= $escape($refund['refund_reason']) ?></p><?php endif; ?></td>
                <td class="px-4 py-4 font-bold whitespace-nowrap">Rp <?= number_format((float) $refund['total_payment'], 0, ',', '.') ?></td>
                <td class="px-4 py-4">
                  <span class="inline-flex rounded-full px-3 py-1 text-[11px] font-semibold <?= $rowStateClass ?>"><?= $escape($rowStateLabel) ?></span>
                  <?php if (($refund['refund_method'] ?? '') === 'manual'): ?>
                    <?php if ($hasDestination): ?>
                      <p class="mt-1.5 text-xs text-slate-700 font-medium"><?= $escape($destChannel) ?> &middot; <span class="font-mono"><?= $escape($destAccount) ?></span></p>
                      <p class="text-[11px] text-slate-500">a.n. <?= $escape($destName) ?></p>
                    <?php elseif ($rowState === 'manual_pending'): ?>
                      <p class="mt-1.5 text-[11px] text-amber-700">Tujuan rekening/e-wallet belum diisi pelanggan</p>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-4 text-right">
                  <?php if ($canMarkManualComplete): ?><button type="button" data-act="refund" class="rounded-lg bg-[#0d3b36] px-4 py-2.5 text-xs font-bold text-white">Catat Refund Selesai</button>
                  <?php else: ?><button type="button" data-act="invoice" class="rounded-lg bg-indigo-50 px-4 py-2 text-xs font-semibold">Lihat Invoice</button><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <nav class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4 no-print" aria-label="Navigasi halaman refund">
        <p class="text-sm text-slate-500">Halaman <?= $page ?> dari <?= $totalPages ?> &middot; <?= $totalFiltered ?> riwayat pembatalan (<?= $escape($periodLabel) ?>)</p>
        <div class="flex flex-wrap items-center gap-2">
          <?php if ($page > 1): ?>
            <a href="<?= $escape($buildRefundsUrl(['page' => $page - 1])) ?>" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Sebelumnya</a>
          <?php else: ?>
            <span class="rounded-lg border border-slate-100 px-4 py-2 text-sm text-slate-300">Sebelumnya</span>
          <?php endif; ?>
          <?php if ($totalPages > 1):
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $startPage + 4);
            $startPage = max(1, $endPage - 4);
            for ($p = $startPage; $p <= $endPage; $p++):
          ?>
            <?php if ($p === $page): ?>
              <span aria-current="page" class="rounded-lg bg-[#0d3b36] px-3 py-2 text-sm font-semibold text-white"><?= $p ?></span>
            <?php else: ?>
              <a href="<?= $escape($buildRefundsUrl(['page' => $p])) ?>" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><?= $p ?></a>
            <?php endif; ?>
          <?php endfor; endif; ?>
          <?php if ($page < $totalPages): ?>
            <a href="<?= $escape($buildRefundsUrl(['page' => $page + 1])) ?>" class="rounded-lg bg-[#0d3b36] px-4 py-2 text-sm font-semibold text-white hover:bg-[#082724]">Berikutnya</a>
          <?php else: ?>
            <span class="rounded-lg bg-slate-100 px-4 py-2 text-sm text-slate-400">Berikutnya</span>
          <?php endif; ?>
        </div>
      </nav>
    </section>
  </main>

  <div id="invoice-modal" class="modal hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
      <div class="flex items-center justify-between px-6 py-4 bg-indigo-50/60">
        <h3 class="font-bold text-lg flex items-center gap-2"><span class="material-symbols-outlined">receipt_long</span>Invoice</h3>
        <button data-close-modal class="p-1 rounded-lg hover:bg-white/70"><span class="material-symbols-outlined">close</span></button>
      </div>
      <dl id="invoice-body" class="px-6 py-5 text-sm grid grid-cols-3 gap-y-3"></dl>
      <div class="px-6 pb-5 flex justify-end">
        <button data-close-modal class="px-4 py-2 rounded-xl bg-slate-100 text-sm font-semibold text-slate-600 hover:bg-slate-200">Tutup</button>
      </div>
    </div>
  </div>

  <form id="refund-action-form" method="post" action="refunds.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
    <input type="hidden" name="reservation_id" id="refund-reservation-id">
    <input type="hidden" name="q" value="<?= $escape($query) ?>">
    <input type="hidden" name="status" value="<?= $escape($statusFilter) ?>">
    <input type="hidden" name="range" value="<?= $escape($range) ?>">
    <?php if ($range === 'day'): ?>
      <input type="hidden" name="date" value="<?= $escape($date) ?>">
    <?php elseif ($range === 'custom'): ?>
      <input type="hidden" name="start_date" value="<?= $escape($customStartValue) ?>">
      <input type="hidden" name="end_date" value="<?= $escape($customEndValue) ?>">
    <?php endif; ?>
    <?php if ($page > 1): ?>
      <input type="hidden" name="page" value="<?= (int) $page ?>">
    <?php endif; ?>
  </form>

<?php require __DIR__ . '/includes/footer.php'; ?>
