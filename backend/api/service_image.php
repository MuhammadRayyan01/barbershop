<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/service_images.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$type = (string) ($_GET['type'] ?? '');
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if (!in_array($type, ['service', 'additional_service'], true) || !$id || $id < 1) {
    http_response_code(400);
    exit;
}

if (!ensureServiceImageColumns($pdo)) {
    http_response_code(404);
    exit;
}

try {
    if ($type === 'service') {
        $stmt = $pdo->prepare('SELECT image_data FROM service WHERE service_id = :id');
    } else {
        $stmt = $pdo->prepare('SELECT image_data FROM additional_service WHERE additional_service_id = :id');
    }

    $stmt->execute(['id' => $id]);
    $raw = $stmt->fetchColumn();
    $decoded = is_string($raw) ? decodeServiceImageData($raw) : null;

    if ($decoded === null) {
        http_response_code(404);
        exit;
    }

    $etag = '"' . md5($decoded['bytes']) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');

    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }

    header('Content-Type: ' . $decoded['mime']);
    header('Content-Length: ' . strlen($decoded['bytes']));
    echo $decoded['bytes'];
} catch (PDOException $e) {
    error_log('Service image endpoint error: ' . $e->getMessage());
    http_response_code(500);
}
