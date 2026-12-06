<?php
declare(strict_types=1);
 
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/response.php';
require_once __DIR__ . '/../config/service_images.php';

if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'){ 
    header('Allow: GET');

    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed.']);   
}

try{
    $hasImageColumn = ensureServiceImageColumns($pdo);
    $imageSelect = $hasImageColumn ? ', md5(image_data) AS image_version' : ', NULL AS image_version';
    $stmt = $pdo->query("
                            select additional_service_id, service_id, additional_service_name, additional_service_price{$imageSelect}
                            from additional_service order by additional_service_name");

    $additionalServices = array_map(static function (array $row): array {
        $row['image_url'] = buildServiceImageUrl('additional_service', (int) $row['additional_service_id'], $row['image_version'] ?? null);
        unset($row['image_version']);
        return $row;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));

    jsonResponse(200, ['success' => true, 'data' => $additionalServices]);
}catch (PDOException $e){
    error_log('Additional service API error: ' .$e->getMessage());

    jsonResponse(500, ['success' => false, 'message' => 'Unable to load additional services.']);
}
?>