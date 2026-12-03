<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/response.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../middleware/auth_require.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST', 'PATCH'], true)) {
    header('Allow: GET, POST, PATCH');
    jsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

$normalizePgBool = static function ($value): bool {
    if (is_bool($value)) {
        return $value;
    }

    if (is_int($value)) {
        return $value === 1;
    }

    if (is_string($value)) {
        $normalized = strtolower(trim($value));
        return in_array($normalized, ['t', 'true', '1', 'yes', 'on'], true);
    }

    return false;
};

if ($method === 'GET') {
    try {
        $stmt = $pdo->prepare(
            'SELECT dashboard_tour_completed, dashboard_tour_completed_at
             FROM users
             WHERE user_id = :user_id'
        );
        $stmt->execute([
            'user_id' => $authenticatedUserId
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            jsonResponse(404, [
                'success' => false,
                'message' => 'User not found.'
            ]);
        }

        jsonResponse(200, [
            'success' => true,
            'data' => [
                'dashboard_tour_completed' => $normalizePgBool($row['dashboard_tour_completed']),
                'dashboard_tour_completed_at' => $row['dashboard_tour_completed_at']
            ]
        ]);
    } catch (PDOException $e) {
        error_log('Onboarding GET error: ' . $e->getMessage());

        jsonResponse(500, [
            'success' => false,
            'message' => 'Unable to load onboarding status.'
        ]);
    }
}

require_once __DIR__ . '/../config/request.php';
require_once __DIR__ . '/../config/csrf.php';

requireValidCsrfToken();

$data = readJsonResponse();

$allowedFields = ['completed'];
if (array_diff(array_keys($data), $allowedFields) !== []) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Provide valid onboarding fields.'
    ]);
}

$completed = $data['completed'] ?? true;

if (!is_bool($completed)) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'The completed field must be a boolean.'
    ]);
}

try {
    $sql = $completed
        ? 'UPDATE users
           SET dashboard_tour_completed = TRUE,
               dashboard_tour_completed_at = COALESCE(dashboard_tour_completed_at, CURRENT_TIMESTAMP),
               updated_at = CURRENT_TIMESTAMP
           WHERE user_id = :user_id
           RETURNING dashboard_tour_completed, dashboard_tour_completed_at'
        : 'UPDATE users
           SET dashboard_tour_completed = FALSE,
               dashboard_tour_completed_at = NULL,
               updated_at = CURRENT_TIMESTAMP
           WHERE user_id = :user_id
           RETURNING dashboard_tour_completed, dashboard_tour_completed_at';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'user_id' => $authenticatedUserId
    ]);

    $updated = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$updated) {
        jsonResponse(404, [
            'success' => false,
            'message' => 'User not found.'
        ]);
    }

    jsonResponse(200, [
        'success' => true,
        'message' => 'Onboarding status updated.',
        'data' => [
            'dashboard_tour_completed' => $normalizePgBool($updated['dashboard_tour_completed']),
            'dashboard_tour_completed_at' => $updated['dashboard_tour_completed_at']
        ]
    ]);
} catch (PDOException $e) {
    error_log('Onboarding update error: ' . $e->getMessage());

    jsonResponse(500, [
        'success' => false,
        'message' => 'Unable to save onboarding status.'
    ]);
}
