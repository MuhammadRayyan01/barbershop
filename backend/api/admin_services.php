<?php
declare(strict_types=1);

require_once __DIR__ . '/../middleware/require_admin_api.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/request.php';
require_once __DIR__ . '/../config/service_images.php';
require_once __DIR__ . '/../config/full_text_search.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
    header('Allow: GET, POST, PATCH, DELETE');
    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}

if ($method === 'GET') {
    $status = $_GET['status'] ?? 'active';
    $query = trim((string) ($_GET['q'] ?? ''));
    if (!in_array($status, ['active', 'inactive', 'all'], true)) {
        jsonResponse(422, ['success' => false, 'message' => 'Unsupported service status.']);
    }
    try {
        $hasImageColumn = ensureServiceImageColumns($pdo);
        $imageSelect = $hasImageColumn ? ', md5(s.image_data) AS image_version' : ', NULL AS image_version';
        $where = [];
        $params = [];
        if ($status !== 'all') {
            $where[] = 's.status = :status';
            $params['status'] = $status;
        }
        $rankSelect = '';
        $orderBy = 's.service_name';
        if ($query !== '') {
            $where[] = buildFtsMatchCondition(ftsServiceVectorExpression('s'), 'service', $query, $params);
            $rankSelect = ', ' . buildFtsRankExpression(ftsServiceVectorExpression('s'), 'service', $query, $params) . ' AS search_rank';
            $orderBy = 'search_rank DESC, s.service_name';
        }
        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
        $sql = "SELECT s.service_id, s.service_name, s.description, s.price, s.duration_minutes, s.status, s.created_at, s.updated_at{$imageSelect}{$rankSelect} FROM service s{$whereSql} ORDER BY {$orderBy}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = array_map(static function (array $row): array {
            $row['image_url'] = buildServiceImageUrl('service', (int) $row['service_id'], $row['image_version'] ?? null);
            unset($row['image_version'], $row['search_rank']);
            return $row;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        jsonResponse(200, ['success' => true, 'csrf_token' => getCsrfToken(), 'data' => $rows]);
    } catch (PDOException $e) {
        error_log('Admin service list error: ' . $e->getMessage());
        jsonResponse(500, ['success' => false, 'message' => 'Unable to load services.']);
    }
}

requireValidCsrfToken();
$data = readJsonResponse();
$serviceId = $data['service_id'] ?? null;

if ($method === 'DELETE') {
    if (!is_int($serviceId) || $serviceId < 1) jsonResponse(422, ['success' => false, 'message' => 'A valid service ID is required.']);
    try {
        $stmt = $pdo->prepare("UPDATE service SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status <> 'inactive' RETURNING service_id");
        $stmt->execute(['id' => $serviceId]);
        if (!$stmt->fetchColumn()) jsonResponse(404, ['success' => false, 'message' => 'Active service not found.']);
        jsonResponse(200, ['success' => true, 'message' => 'Service deactivated.']);
    } catch (PDOException $e) {
        error_log('Admin service deactivation error: ' . $e->getMessage());
        jsonResponse(500, ['success' => false, 'message' => 'Unable to deactivate service.']);
    }
}

$name = trim((string) ($data['service_name'] ?? ''));
$description = trim((string) ($data['description'] ?? ''));
$priceInput = $data['price'] ?? null;
$durationMinutes = filter_var($data['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
$newStatus = $data['status'] ?? 'active';
$nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
if ($name === '' || $nameLen > 255 || preg_match('/^[^\p{C}]+$/u', $name) !== 1) {
    jsonResponse(422, ['success' => false, 'message' => 'Nama layanan wajib diisi dan maksimal 255 karakter.']);
}
if (!is_numeric($priceInput) || (float) $priceInput < 0 || (float) $priceInput > 99999999.99 || strlen($description) > 10000 || $durationMinutes === false || $durationMinutes < 15 || $durationMinutes > 60) {
    jsonResponse(422, ['success' => false, 'message' => 'Provide a valid name, description, price, and duration between 15 and 60 minutes.']);
}
if ($method === 'POST' && !in_array($newStatus, ['active', 'inactive'], true)) {
    jsonResponse(422, ['success' => false, 'message' => 'Service status must be active or inactive.']);
}

try {
    if ($method === 'POST') {
        $stmt = $pdo->prepare('INSERT INTO service (service_name, description, price, duration_minutes, status) VALUES (:name, :description, :price, :duration_minutes, :status) RETURNING service_id, service_name, description, price, duration_minutes, status');
    } else {
        if (!is_int($serviceId) || $serviceId < 1) jsonResponse(422, ['success' => false, 'message' => 'A valid service ID is required.']);
        $stmt = $pdo->prepare('UPDATE service SET service_name = :name, description = :description, price = :price, duration_minutes = :duration_minutes, updated_at = CURRENT_TIMESTAMP WHERE service_id = :id RETURNING service_id, service_name, description, price, duration_minutes, status');
    }
    $params = ['name' => $name, 'description' => $description === '' ? null : $description, 'price' => number_format((float) $priceInput, 2, '.', ''), 'duration_minutes' => $durationMinutes];
    if ($method === 'POST') $params['status'] = $newStatus;
    if ($method === 'PATCH') $params['id'] = $serviceId;
    $stmt->execute($params);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$service) jsonResponse(404, ['success' => false, 'message' => 'Service not found.']);
    jsonResponse($method === 'POST' ? 201 : 200, ['success' => true, 'message' => $method === 'POST' ? 'Service created.' : 'Service updated.', 'data' => $service]);
} catch (PDOException $e) {
    error_log('Admin service save error: ' . $e->getMessage());
    jsonResponse(500, ['success' => false, 'message' => 'Unable to save service.']);
}
