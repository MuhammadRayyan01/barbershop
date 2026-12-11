<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/response.php';
require_once __DIR__ . '/../config/service_images.php';
require_once __DIR__ . '/../config/full_text_search.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed']);
}

try {
    $query = trim((string) ($_GET['q'] ?? ''));
    $sort = trim((string) ($_GET['sort'] ?? ''));
    $includeAddons = in_array(strtolower((string) ($_GET['include_addons'] ?? '')), ['1', 'true', 'yes'], true);

    $allowedSorts = ['relevance', 'name-asc', 'price-asc', 'price-desc', 'duration-asc'];
    if (!in_array($sort, $allowedSorts, true)) {
        $sort = $query !== '' ? 'relevance' : 'name-asc';
    }
    if ($sort === 'relevance' && $query === '') {
        $sort = 'name-asc';
    }

    $hasImageColumn = ensureServiceImageColumns($pdo);
    $imageSelect = $hasImageColumn ? ', md5(s.image_data) AS image_version' : ', NULL AS image_version';
    $addonImageSelect = $hasImageColumn ? ', md5(ads.image_data) AS image_version' : ', NULL AS image_version';

    $where = ["s.status = 'active'"];
    $params = [];
    $rankSelect = '0::double precision AS search_rank';

    if ($query !== '') {
        $serviceFts = buildFtsMatchCondition(ftsServiceVectorExpression('s'), 'service', $query, $params);
        $addonFts = buildFtsMatchCondition(ftsAdditionalServiceVectorExpression('ads'), 'addon', $query, $params);
        $where[] = "(
            {$serviceFts}
            OR EXISTS (
                SELECT 1
                FROM additional_service ads
                WHERE ads.service_id = s.service_id
                  AND ads.status = 'active'
                  AND {$addonFts}
            )
        )";

        $serviceRank = buildFtsRankExpression(ftsServiceVectorExpression('s'), 'service', $query, $params);
        $addonRank = buildFtsRankExpression(ftsAdditionalServiceVectorExpression('ads_r'), 'addon', $query, $params);
        $rankSelect = "GREATEST(
            {$serviceRank},
            COALESCE((
                SELECT MAX({$addonRank})
                FROM additional_service ads_r
                WHERE ads_r.service_id = s.service_id
                  AND ads_r.status = 'active'
            ), 0) * 0.85
        ) AS search_rank";
    }

    $orderByMap = [
        'relevance' => 'search_rank DESC, s.service_name ASC',
        'price-asc' => 's.price ASC, s.service_name ASC',
        'price-desc' => 's.price DESC, s.service_name ASC',
        'duration-asc' => 's.duration_minutes ASC, s.price ASC, s.service_name ASC',
        'name-asc' => 's.service_name ASC',
    ];
    $orderBy = $orderByMap[$sort] ?? 's.service_name ASC';

    $stmt = $pdo->prepare(
        "SELECT
            s.service_id,
            s.service_name,
            s.description,
            s.price,
            s.duration_minutes{$imageSelect},
            {$rankSelect}
         FROM service s
         WHERE " . implode(' AND ', $where) . "
         ORDER BY {$orderBy}"
    );
    $stmt->execute($params);

    $services = array_map(static function (array $row): array {
        $row['service_id'] = (int) $row['service_id'];
        $row['price'] = (float) $row['price'];
        $row['duration_minutes'] = (int) $row['duration_minutes'];
        $row['image_url'] = buildServiceImageUrl('service', $row['service_id'], $row['image_version'] ?? null);
        unset($row['image_version'], $row['search_rank']);
        return $row;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));

    if (!$includeAddons) {
        jsonResponse(200, ['success' => true, 'data' => $services]);
    }

    $totalActiveServices = (int) $pdo->query("SELECT COUNT(*) FROM service WHERE status = 'active'")->fetchColumn();
    $addonsByService = [];
    $serviceIds = array_column($services, 'service_id');

    if ($serviceIds !== []) {
        $placeholders = [];
        $addonParams = [];
        foreach ($serviceIds as $idx => $sid) {
            $key = 'sid_' . $idx;
            $placeholders[] = ':' . $key;
            $addonParams[$key] = $sid;
        }
        $addonStmt = $pdo->prepare(
            "SELECT
                ads.additional_service_id,
                ads.service_id,
                ads.additional_service_name,
                ads.additional_service_price{$addonImageSelect}
             FROM additional_service ads
             WHERE ads.status = 'active'
               AND ads.service_id IN (" . implode(', ', $placeholders) . ")
             ORDER BY ads.additional_service_name ASC"
        );
        foreach ($addonParams as $key => $val) {
            $addonStmt->bindValue(':' . $key, $val, PDO::PARAM_INT);
        }
        $addonStmt->execute();

        foreach ($addonStmt->fetchAll(PDO::FETCH_ASSOC) as $addon) {
            $parentId = (int) ($addon['service_id'] ?? 0);
            if ($parentId < 1) {
                continue;
            }
            $addon['additional_service_id'] = (int) $addon['additional_service_id'];
            $addon['service_id'] = $parentId;
            $addon['additional_service_price'] = (float) $addon['additional_service_price'];
            $addon['image_url'] = buildServiceImageUrl(
                'additional_service',
                $addon['additional_service_id'],
                $addon['image_version'] ?? null
            );
            unset($addon['image_version']);
            $addonsByService[$parentId][] = $addon;
        }
    }

    $matchedAddonsCount = 0;
    foreach ($services as &$service) {
        $service['additional_services'] = $addonsByService[$service['service_id']] ?? [];
        $matchedAddonsCount += count($service['additional_services']);
    }
    unset($service);

    jsonResponse(200, [
        'success' => true,
        'meta' => [
            'query' => $query,
            'sort' => $sort,
            'total_active_services' => $totalActiveServices,
            'matched_services' => count($services),
            'matched_addons' => $matchedAddonsCount,
        ],
        'data' => $services,
    ]);
} catch (PDOException $e) {
    error_log('Service API error : ' . $e->getMessage());
    jsonResponse(500, ['success' => false, 'message' => 'Unable to load service']);
}
