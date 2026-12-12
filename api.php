<?php
// api.php - API endpoints
// Error handling must be FIRST before any output
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');
error_reporting(E_ALL);

// Start output buffering IMMEDIATELY
ob_start();

try {
    require_once __DIR__ . '/lib/functions.php';
    
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        ob_end_clean();
        exit;
    }

    $routerId = isset($_GET['router']) ? (int)$_GET['router'] : 1;
    if (!in_array($routerId, [1, 2])) $routerId = 1;

    $action = isset($_GET['action']) ? $_GET['action'] : 'status';

    switch ($action) {
        case 'active':
            $data = getPPPActive($routerId);
            break;
        case 'secret':
            $data = getPPPSecret($routerId);
            break;
        case 'status':
        default:
            $active = getPPPActive($routerId);
            $secret = getPPPSecret($routerId);
            $data = ['active' => $active, 'secret' => $secret, 'router' => (string)$routerId];
            break;
    }
    
    ob_clean();
    jsonResponse($data);
    
} catch (Throwable $t) {
    ob_clean();
    jsonResponse(['error' => $t->getMessage()], 500);
}