<?php
declare(strict_types=1);

require_once __DIR__ .'/../config/session.php';

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id']) || $_SESSION['user_id'] < 1) {
    $redirectParams = [];
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    if (str_ends_with($requestPath, '/user/booking/booking.php')) {
        $redirectParams['next'] = 'booking';
        $serviceId = filter_var($_GET['service_id'] ?? null, FILTER_VALIDATE_INT);
        $addonId = filter_var($_GET['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
        if ($serviceId !== false && $serviceId > 0) {
            $redirectParams['service_id'] = $serviceId;
            if ($addonId !== false && $addonId > 0) {
                $redirectParams['additional_service_id'] = $addonId;
            }
        }
    }
    $loginUrl = '/user/login.php' . ($redirectParams !== [] ? '?' . http_build_query($redirectParams) : '');
    header('Location: ' . $loginUrl);
    exit;
}
?>
