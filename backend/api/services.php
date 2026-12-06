<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/response.php';
require_once __DIR__ . '/../config/service_images.php';

if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'){
    header('Allowed: GET');

    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed']);
}

try{
    $hasImageColumn = ensureServiceImageColumns($pdo);
    $imageSelect = $hasImageColumn ? ', md5(image_data) AS image_version' : ', NULL AS image_version';
    $stmt = $pdo->prepare("
                            select service_id, service_name, description, price, duration_minutes{$imageSelect}
                            from service where status = :status order by service_name");

    $stmt->execute(['status' => 'active']);

    $service = array_map(static function (array $row): array {
        $row['image_url'] = buildServiceImageUrl('service', (int) $row['service_id'], $row['image_version'] ?? null);
        unset($row['image_version']);
        return $row;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));

    jsonResponse(200, ['success' => true, 'data' => $service]);
}catch (PDOException $e){
    error_log('Service API error : ' .$e->getMessage());

    jsonResponse(500, ['success' => false, 'message' => 'Unable to load service']);
}
?>
