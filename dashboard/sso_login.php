<?php
/** Single Sign-On (SSO) Entrypoint on the Client Dashboard */
require_once __DIR__ . '/config/config.php';

$token = $_GET['token'] ?? '';
$returnUrl = $_GET['return'] ?? '';
$agencyDomain = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : (getenv('AGENCY_DASHBOARD_DOMAIN') ?: 'visioncodeb.com');

// Validate return URL to prevent open redirects to arbitrary domains
$parsedHost = parse_url($returnUrl, PHP_URL_HOST);
$allowedHosts = [$agencyDomain, 'www.' . $agencyDomain, 'localhost', '127.0.0.1'];
if (empty($returnUrl) || !$parsedHost || !in_array(strtolower($parsedHost), $allowedHosts, true)) {
    $returnUrl = (defined('HUB_BASE_URL') ? HUB_BASE_URL : ('https://' . $agencyDomain)) . '/admin/clients_overview.php';
}

if (empty($token)) {
    die('Error: Missing SSO token.');
}

// 1. Call the Hub to verify the token and get session keys
$verifyUrl = HUB_BASE_URL . '/api/sso/verify.php';

// Construct the absolute dashboard base URL to ensure domain verification works correctly
$absoluteDashboardUrl = DASHBOARD_BASE_URL;
if (!preg_match('#^https?://#i', $absoluteDashboardUrl)) {
    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $absoluteDashboardUrl = $scheme . '://' . $httpHost . '/' . ltrim($absoluteDashboardUrl, '/');
}

$ch = curl_init($verifyUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'token' => $token,
        'site_url' => $absoluteDashboardUrl,
    ]),
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_TIMEOUT => 15,
]);

$rawResponse = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$response = json_decode($rawResponse, true);

if (empty($response['success'])) {
    die('SSO Verification Failed: ' . htmlspecialchars($response['error'] ?? 'Unknown error'));
}

// 2. Auto-login as client on this client dashboard
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prevent session fixation
session_regenerate_id(true);

// Clear any existing session
$_SESSION = [];

$_SESSION['user_id'] = (int) $response['admin_user_id'];
$_SESSION['role'] = 'client';  // Authenticate as client
$_SESSION['client_id'] = (int) $response['client_id'];
$_SESSION['hub_session_key'] = $response['hub_session_key'];
$_SESSION['sso_return_url'] = $returnUrl;

// Output a small script to set sessionStorage and redirect
?>
<!DOCTYPE html>
<html>
<head>
    <title>Logging in...</title>
    <script>
        sessionStorage.setItem('session_active', '1');
        window.location.href = '<?php echo DASHBOARD_BASE_URL; ?>/pages/dashboard_home.php';
    </script>
</head>
<body style="background: #0b0f19; color: #f3f4f6; font-family: sans-serif; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0;">
    <div style="text-align: center;">
        <p>Authenticating SSO session, redirecting...</p>
    </div>
</body>
</html>
