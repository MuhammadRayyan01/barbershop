<?php
declare(strict_types=1);

require_once __DIR__ . '/../middleware/require_admin_api.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/request.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}

function loadAdditionalServicesForParent(PDO $pdo, int $serviceId): array
{
    $stmt = $pdo->prepare(
        "SELECT additional_service_id, service_id, additional_service_name, additional_service_price, status::text AS status
         FROM additional_service
         WHERE service_id = :service_id
         ORDER BY CASE WHEN status = 'active' THEN 0 ELSE 1 END, additional_service_name ASC"
    );
    $stmt->execute(['service_id' => $serviceId]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $activeCount = 0;
    $inactiveCount = 0;
    foreach ($items as &$item) {
        $item['additional_service_id'] = (int) $item['additional_service_id'];
        $item['service_id'] = (int) $item['service_id'];
        $item['additional_service_price'] = (float) $item['additional_service_price'];
        if ($item['status'] === 'inactive') {
            $inactiveCount++;
        } else {
            $activeCount++;
        }
    }
    unset($item);

    return [
        'items' => $items,
        'active_count' => $activeCount,
        'inactive_count' => $inactiveCount,
        'total_count' => count($items),
    ];
}

if ($method === 'GET') {
    $serviceId = filter_var($_GET['service_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$serviceId || $serviceId < 1) {
        jsonResponse(422, ['success' => false, 'message' => 'ID layanan utama tidak valid.']);
    }

    try {
        $serviceStmt = $pdo->prepare(
            'SELECT service_id, service_name, status::text AS status FROM service WHERE service_id = :id'
        );
        $serviceStmt->execute(['id' => $serviceId]);
        $parentService = $serviceStmt->fetch(PDO::FETCH_ASSOC);

        if (!$parentService) {
            jsonResponse(404, ['success' => false, 'message' => 'Layanan utama tidak ditemukan.']);
        }

        $payload = loadAdditionalServicesForParent($pdo, (int) $serviceId);
        $payload['service'] = [
            'service_id' => (int) $parentService['service_id'],
            'service_name' => (string) $parentService['service_name'],
            'status' => (string) $parentService['status'],
        ];

        jsonResponse(200, [
            'success' => true,
            'csrf_token' => getCsrfToken(),
            'data' => $payload,
        ]);
    } catch (PDOException $e) {
        error_log('Admin additional services GET error: ' . $e->getMessage());
        jsonResponse(500, ['success' => false, 'message' => 'Daftar layanan tambahan gagal dimuat.']);
    }
}

requireValidCsrfToken();
$data = readJsonResponse();
$action = is_string($data['action'] ?? null) ? trim($data['action']) : '';

try {
    if ($action === 'create') {
        $serviceId = filter_var($data['service_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($data['additional_service_name'] ?? ''));
        $priceText = preg_replace('/\D+/', '', (string) ($data['additional_service_price'] ?? ''));
        $status = is_string($data['status'] ?? null) ? trim($data['status']) : 'active';

        if (!$serviceId || $serviceId < 1) {
            jsonResponse(422, ['success' => false, 'message' => 'Layanan utama tidak valid.']);
        }
        $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($name === '' || $nameLen > 255 || preg_match('/^[^\p{C}]+$/u', $name) !== 1) {
            jsonResponse(422, ['success' => false, 'message' => 'Nama layanan tambahan wajib diisi dan maksimal 255 karakter.']);
        }
        if ($priceText === '' || (float) $priceText > 99999999.99) {
            jsonResponse(422, ['success' => false, 'message' => 'Masukkan harga layanan tambahan yang valid.']);
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            jsonResponse(422, ['success' => false, 'message' => 'Status layanan tambahan tidak valid.']);
        }

        $parentStmt = $pdo->prepare('SELECT service_id, service_name, status::text AS status FROM service WHERE service_id = :id');
        $parentStmt->execute(['id' => $serviceId]);
        $parentService = $parentStmt->fetch(PDO::FETCH_ASSOC);
        if (!$parentService) {
            jsonResponse(404, ['success' => false, 'message' => 'Layanan utama tidak ditemukan.']);
        }

        $insert = $pdo->prepare(
            'INSERT INTO additional_service (service_id, additional_service_name, additional_service_price, status)
             VALUES (:service_id, :name, :price, :status)'
        );
        $insert->execute([
            'service_id' => $serviceId,
            'name' => $name,
            'price' => number_format((float) $priceText, 2, '.', ''),
            'status' => $status,
        ]);

        $payload = loadAdditionalServicesForParent($pdo, (int) $serviceId);
        $payload['service'] = [
            'service_id' => (int) $parentService['service_id'],
            'service_name' => (string) $parentService['service_name'],
            'status' => (string) $parentService['status'],
        ];

        jsonResponse(201, [
            'success' => true,
            'message' => 'Layanan tambahan berhasil ditambahkan.',
            'data' => $payload,
        ]);
    }

    if ($action === 'update') {
        $additionalId = filter_var($data['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($data['additional_service_name'] ?? ''));
        $priceText = preg_replace('/\D+/', '', (string) ($data['additional_service_price'] ?? ''));

        if (!$additionalId || $additionalId < 1) {
            jsonResponse(422, ['success' => false, 'message' => 'ID layanan tambahan tidak valid.']);
        }
        $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($name === '' || $nameLen > 255 || preg_match('/^[^\p{C}]+$/u', $name) !== 1) {
            jsonResponse(422, ['success' => false, 'message' => 'Nama layanan tambahan wajib diisi dan maksimal 255 karakter.']);
        }
        if ($priceText === '' || (float) $priceText > 99999999.99) {
            jsonResponse(422, ['success' => false, 'message' => 'Masukkan harga layanan tambahan yang valid.']);
        }

        $update = $pdo->prepare(
            "UPDATE additional_service
             SET additional_service_name = :name,
                 additional_service_price = :price
             WHERE additional_service_id = :id
               AND status = 'active'
             RETURNING service_id"
        );
        $update->execute([
            'name' => $name,
            'price' => number_format((float) $priceText, 2, '.', ''),
            'id' => $additionalId,
        ]);
        $parentServiceId = $update->fetchColumn();
        if ($parentServiceId === false) {
            jsonResponse(404, ['success' => false, 'message' => 'Layanan tambahan aktif tidak ditemukan.']);
        }

        $payload = loadAdditionalServicesForParent($pdo, (int) $parentServiceId);
        jsonResponse(200, [
            'success' => true,
            'message' => 'Layanan tambahan berhasil diperbarui.',
            'data' => $payload,
        ]);
    }

    if ($action === 'deactivate') {
        $additionalId = filter_var($data['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$additionalId || $additionalId < 1) {
            jsonResponse(422, ['success' => false, 'message' => 'ID layanan tambahan tidak valid.']);
        }

        $stmt = $pdo->prepare(
            "UPDATE additional_service
             SET status = 'inactive'
             WHERE additional_service_id = :id
               AND status = 'active'
             RETURNING service_id"
        );
        $stmt->execute(['id' => $additionalId]);
        $parentServiceId = $stmt->fetchColumn();
        if ($parentServiceId === false) {
            jsonResponse(404, ['success' => false, 'message' => 'Layanan tambahan aktif tidak ditemukan.']);
        }

        $payload = loadAdditionalServicesForParent($pdo, (int) $parentServiceId);
        jsonResponse(200, [
            'success' => true,
            'message' => 'Layanan tambahan berhasil dinonaktifkan.',
            'data' => $payload,
        ]);
    }

    if ($action === 'activate') {
        $additionalId = filter_var($data['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$additionalId || $additionalId < 1) {
            jsonResponse(422, ['success' => false, 'message' => 'ID layanan tambahan tidak valid.']);
        }

        $stmt = $pdo->prepare(
            "UPDATE additional_service
             SET status = 'active'
             WHERE additional_service_id = :id
               AND status = 'inactive'
             RETURNING service_id"
        );
        $stmt->execute(['id' => $additionalId]);
        $parentServiceId = $stmt->fetchColumn();
        if ($parentServiceId === false) {
            jsonResponse(404, ['success' => false, 'message' => 'Layanan tambahan tidak aktif tidak ditemukan.']);
        }

        $payload = loadAdditionalServicesForParent($pdo, (int) $parentServiceId);
        jsonResponse(200, [
            'success' => true,
            'message' => 'Layanan tambahan berhasil diaktifkan kembali.',
            'data' => $payload,
        ]);
    }

    if ($action === 'delete') {
        $additionalId = filter_var($data['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$additionalId || $additionalId < 1) {
            jsonResponse(422, ['success' => false, 'message' => 'ID layanan tambahan tidak valid.']);
        }

        $pdo->beginTransaction();
        $checkStmt = $pdo->prepare(
            "SELECT service_id FROM additional_service WHERE additional_service_id = :id AND status = 'inactive' FOR UPDATE"
        );
        $checkStmt->execute(['id' => $additionalId]);
        $parentServiceId = $checkStmt->fetchColumn();
        if ($parentServiceId === false) {
            $pdo->rollBack();
            jsonResponse(422, ['success' => false, 'message' => 'Hanya layanan tambahan yang tidak aktif yang dapat dihapus permanen.']);
        }

        $usageChecks = [
            'SELECT COUNT(*) FROM reservation WHERE additional_service_id = :id',
            'SELECT COUNT(*) FROM booking_hold WHERE additional_service_id = :id',
            'SELECT COUNT(*) FROM reservation_additional_services WHERE additional_service_id = :id',
        ];
        foreach ($usageChecks as $usageSql) {
            $usageStmt = $pdo->prepare($usageSql);
            $usageStmt->execute(['id' => $additionalId]);
            if ((int) $usageStmt->fetchColumn() > 0) {
                $pdo->rollBack();
                jsonResponse(409, [
                    'success' => false,
                    'message' => 'Layanan tambahan tidak dapat dihapus permanen karena masih tercatat pada riwayat reservasi atau proses booking. Biarkan berstatus tidak aktif.',
                ]);
            }
        }

        $delStmt = $pdo->prepare("DELETE FROM additional_service WHERE additional_service_id = :id AND status = 'inactive'");
        $delStmt->execute(['id' => $additionalId]);
        $pdo->commit();

        $payload = loadAdditionalServicesForParent($pdo, (int) $parentServiceId);
        jsonResponse(200, [
            'success' => true,
            'message' => 'Layanan tambahan berhasil dihapus permanen.',
            'data' => $payload,
        ]);
    }

    jsonResponse(400, ['success' => false, 'message' => 'Aksi tidak valid.']);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Admin additional services API error: ' . $e->getMessage());
    if ($e->getCode() === '23503') {
        jsonResponse(409, [
            'success' => false,
            'message' => 'Layanan tambahan tidak dapat dihapus permanen karena masih terhubung dengan data lain.',
        ]);
    }
    jsonResponse(500, ['success' => false, 'message' => 'Permintaan layanan tambahan gagal diproses.']);
}
