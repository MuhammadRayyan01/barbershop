<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/response.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/midtrans.php';
require_once __DIR__ . '/../config/refund_reconciliation.php';
require_once __DIR__ . '/../config/full_text_search.php';
require_once __DIR__ . '/../middleware/auth_require.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($method !== 'GET') {
    header('Allow: GET');

    jsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

// Finish refunds the bank has already confirmed, without waiting for a webhook.
reconcilePendingRefundsForCustomer($pdo, (int) $authenticatedUserId);

try {
    $query = trim((string) ($_GET['q'] ?? ''));
    $where = 'r.user_id = :user_id';
    $params = ['user_id' => $authenticatedUserId];
    if ($query !== '') {
        $where .= " AND (s.service_name ILIKE :service_search OR COALESCE(ads.additional_service_name, '') ILIKE :additional_search OR CAST(r.reservation_id AS text) = :reservation_id)";
        $params['service_search'] = '%' . $query . '%';
        $params['additional_search'] = '%' . $query . '%';
        $params['reservation_id'] = $query;
    }

    $scheduleTable = $pdo->query("SELECT to_regclass('public.reservation_schedule_change') IS NOT NULL")->fetchColumn();
    $hasScheduleHistory = in_array(strtolower((string) $scheduleTable), ['1', 't', 'true'], true);
    $scheduleColumns = $hasScheduleHistory
        ? 'latest_schedule_change.created_at AS schedule_changed_at,
            latest_schedule_change.reason AS schedule_change_reason,
            latest_schedule_change.old_slot_date,
            latest_schedule_change.old_start_time,'
        : 'NULL::timestamp AS schedule_changed_at,
            NULL::text AS schedule_change_reason,
            NULL::text AS old_slot_date,
            NULL::text AS old_start_time,';
    $scheduleJoin = $hasScheduleHistory ? "
        LEFT JOIN LATERAL (
            SELECT change.created_at,
                   change.reason,
                   old_slot.slot_date::text AS old_slot_date,
                   TO_CHAR(old_slot.start_time, 'HH24:MI') AS old_start_time
            FROM reservation_schedule_change change
            JOIN time_slot old_slot ON old_slot.slot_id = change.old_slot_id
            WHERE change.reservation_id = r.reservation_id
            ORDER BY change.created_at DESC, change.schedule_change_id DESC
            LIMIT 1
        ) latest_schedule_change ON TRUE" : '';

    $hasDestinationColumns = paymentHasRefundDestinationColumns($pdo);
    $destinationColumns = $hasDestinationColumns
        ? 'p.refund_destination_channel,
            p.refund_destination_account,
            p.refund_destination_name,'
        : 'NULL::text AS refund_destination_channel,
            NULL::text AS refund_destination_account,
            NULL::text AS refund_destination_name,';

    $stmt = $pdo->prepare("
        SELECT
            r.reservation_id,
            r.reservation_status,
            r.admin_cancelled_at,
            r.service_price,
            r.additional_service_price,
            r.customer_message,
            r.created_at,
            s.service_name,
            ts.slot_date,
            ts.start_time,
            ts.end_time,
            ads.additional_service_name,
            COALESCE(
                i.total_payment,
                COALESCE(r.service_price, 0) +
                COALESCE(r.additional_service_price, 0)
            ) AS total_payment,
            i.cancellation_deadline,
            p.payment_status::text AS payment_status,
            p.payment_type,
            p.transaction_reference,
            p.admin_cancel_outcome,
            p.refund_status,
            p.refund_method,
            p.refund_reason,
            $destinationColumns
            $scheduleColumns
            CASE
                WHEN
                    r.reservation_status = 'active'
                    AND p.payment_status = 'paid'
                    AND p.refund_status = 'not_requested'
                    AND (clock_timestamp() AT TIME ZONE 'Asia/Jakarta')
                        < i.cancellation_deadline
                THEN TRUE
                ELSE FALSE
            END AS can_cancel,
            CASE
                WHEN
                    r.reservation_status IN ('active', 'inactive')
                    AND p.payment_status = 'paid'
                    AND p.refund_status = 'pending'
                    AND p.refund_method = 'gateway'
                THEN TRUE
                ELSE FALSE
            END AS can_retry_refund
        FROM reservation r
        JOIN service s
            ON s.service_id = r.service_id
        JOIN time_slot ts
            ON ts.slot_id = r.slot_id
        LEFT JOIN additional_service ads
            ON ads.additional_service_id = r.additional_service_id
        LEFT JOIN invoice i
            ON i.reservation_id = r.reservation_id
        LEFT JOIN payment p
            ON p.reservation_id = r.reservation_id
        $scheduleJoin
        WHERE $where
        ORDER BY ts.slot_date DESC, ts.start_time DESC, r.reservation_id DESC
    ");

    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        $paymentType = is_string($row['payment_type'] ?? null)
            ? trim($row['payment_type'])
            : '';
        $isKnownNonGateway = $paymentType !== ''
            && strtolower($paymentType) !== 'midtrans'
            && !midtransPaymentSupportsGatewayRefund($paymentType);

        $row['requires_manual_refund'] = ($row['refund_method'] ?? '') === 'manual' || $isKnownNonGateway;
        $row['can_edit_refund_destination'] = ($row['payment_status'] ?? '') === 'paid'
            && ($row['refund_status'] ?? '') === 'pending'
            && ($row['refund_method'] ?? '') === 'manual';
    }
    unset($row);

    jsonResponse(200, [
        'success' => true,
        'data' => $rows
    ]);

} catch (PDOException $e) {
    error_log('Reservation list API error: ' . $e->getMessage());

    jsonResponse(500, [
        'success' => false,
        'message' => 'Unable to load reservations.'
    ]);
}
