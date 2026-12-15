<?php
/**
 * Session verification middleware.
 * Included at the top of protected pages.
 */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}

require_once __DIR__ . '/../config/config.php';

// Enforce 30-minute session inactivity auto-logout
$timeout = 1800; // 30 minutes in seconds
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $timeout)) {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }
    session_destroy();
    
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
              || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
              
    if ($isAjax) {
        header('Content-Type: application/json', true, 401);
        echo json_encode([
            'success' => false,
            'error'   => 'Session expired due to inactivity. Please log in again.'
        ]);
        exit();
    }
    
    header('Location: ' . DASHBOARD_BASE_URL . '/auth/login.php?expired=1');
    exit();
}
$_SESSION['last_activity'] = time();

if (!isset($_SESSION['user_id'])) {
    // If request is made via AJAX (XHR), return 401 JSON instead of redirecting
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
              || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
              
    if ($isAjax) {
        header('Content-Type: application/json', true, 401);
        echo json_encode([
            'success' => false,
            'error'   => 'Unauthorized session. Please log in.'
        ]);
        exit();
    }
    
    header('Location: ' . DASHBOARD_BASE_URL . '/auth/login.php');
    exit();
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$user_role = $_SESSION['role'] ?? 'client';
$client_id = isset($_SESSION['client_id']) ? (int)$_SESSION['client_id'] : null;

// Track active context override if staff/admin is acting as a client
if (($user_role === 'staff' || $user_role === 'admin') && isset($_SESSION['acting_client_id'])) {
    $client_id = (int)$_SESSION['acting_client_id'];
}

// Auto-resolve client_id from Hub session if not yet populated
if (($client_id === null || $client_id <= 0) && !empty($_SESSION['hub_session_key'])) {
    require_once __DIR__ . '/hub_client.php';
    $me = hubRequest(0, '/api/v1/client/me', 'GET');
    if (!empty($me['success']) && !empty($me['client_id'])) {
        $client_id = (int)$me['client_id'];
        $_SESSION['client_id'] = $client_id;
        if (!empty($me['client_name'])) {
            $_SESSION['client_name'] = $me['client_name'];
        }
    }
}
