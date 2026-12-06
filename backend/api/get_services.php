<?php
// backend/api/get_services.php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/service_images.php';
header('Content-Type: application/json');

try {
    $hasImageColumn = ensureServiceImageColumns($pdo);
    $imageSelect = $hasImageColumn ? ', md5(image_data) AS image_version' : ', NULL AS image_version';
    $stmt = $pdo->query("SELECT service_id, service_name, description, price, duration_minutes{$imageSelect} FROM service WHERE status = 'active' ORDER BY service_name");
    $services = array_map(static function (array $row): array {
        $row['image_url'] = buildServiceImageUrl('service', (int) $row['service_id'], $row['image_version'] ?? null);
        unset($row['image_version']);
        return $row;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    
    echo json_encode([
        'status' => 'success',
        'data' => $services
    ]);
} catch (PDOException $e) {
    error_log('Booking service list error: ' . $e->getMessage());
    echo json_encode([
        'status' => 'error', 
        'message' => 'Daftar layanan gagal dimuat.'
    ]);
}
