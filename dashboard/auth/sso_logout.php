<?php
/**
 * Single Sign-On (SSO) Logout & Switch Back Handler.
 */
require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$returnUrl = $_SESSION['sso_return_url'] ?? '';
$agencyDomain = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : (getenv('AGENCY_DASHBOARD_DOMAIN') ?: 'visioncodeb.com');

$parsedHost = parse_url($returnUrl, PHP_URL_HOST);
$allowedHosts = [$agencyDomain, 'www.' . $agencyDomain, 'localhost', '127.0.0.1'];
if (empty($returnUrl) || !$parsedHost || !in_array(strtolower($parsedHost), $allowedHosts, true)) {
    $returnUrl = (defined('HUB_BASE_URL') ? HUB_BASE_URL : ('https://' . $agencyDomain)) . '/admin/clients_overview.php';
}

// Unset all session variables
$_SESSION = [];

// Destroy session cookie if it exists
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

// Destroy session on server
session_destroy();

// Redirect back to the admin main dashboard (clients_overview.php on rbfitness.in)
header('Location: ' . $returnUrl);
exit();
