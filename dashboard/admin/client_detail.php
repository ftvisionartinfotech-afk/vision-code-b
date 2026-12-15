<?php
/**
 * Admin Context Switcher — SSO Handoff to Client Website Plugin
 *
 * Clean Architecture:
 *  - Fetches the client's website_url from Hub.
 *  - Generates an SSO token via Hub (X-Internal-Secret auth).
 *  - Redirects admin browser to the client plugin's sso_login.php.
 *  - No API keys needed — Hub's verify.php uses domain matching.
 */

require_once __DIR__ . '/../includes/role_check.php';

// ── Stop Impersonation ───────────────────────────────────────────────────────
if (isset($_GET['stop_acting'])) {
    unset($_SESSION['acting_client_id'], $_SESSION['client_name']);
    header('Location: ' . DASHBOARD_BASE_URL . '/admin/clients_overview.php');
    exit();
}

// ── SSO Handoff to Client Website Plugin ────────────────────────────────────
$ssoClientId = isset($_GET['sso_client_id']) ? (int)$_GET['sso_client_id'] : 0;
if ($ssoClientId > 0) {
    require_once __DIR__ . '/../includes/hub_client.php';

    // Get client record (website_url etc.) from Hub
    $clientRes = hubGetClient($ssoClientId);
    if (empty($clientRes['success']) || empty($clientRes['client'])) {
        die('Failed to load client from Hub: ' . htmlspecialchars($clientRes['error'] ?? 'unknown'));
    }

    $client        = $clientRes['client'];

    // local_dev_url holds the CLIENT DASHBOARD URL (e.g. https://client.com/dashboard)
    // website_url holds the client's MAIN WEBSITE URL
    // SSO must redirect to the dashboard (plugin) URL, not the main website.
    $clientDashUrl = rtrim($client['local_dev_url'] ?? '', '/');
    $clientSiteUrl = rtrim($client['website_url'] ?? '', '/');

    if (empty($clientDashUrl) && empty($clientSiteUrl)) {
        die('This client has no dashboard URL configured. Please set the Client Dashboard URL before using SSO.');
    }

    // Use the dashboard URL as the SSO target (falls back to website_url for legacy clients)
    $ssoTargetBase = !empty($clientDashUrl) ? $clientDashUrl : $clientSiteUrl;

    // ── Localhost override ───────────────────────────────────────────────────
    $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $hostOnly = strtolower(explode(':', $httpHost)[0]);
    $isLocal  = in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true) || strpos($hostOnly, 'localhost') !== false;

    if ($isLocal) {
        if (!empty($clientDashUrl) && (strpos($clientDashUrl, 'localhost') !== false || strpos($clientDashUrl, '127.0.0.1') !== false)) {
            $ssoTargetBase = $clientDashUrl;
        } elseif (!empty($clientSiteUrl) && (strpos($clientSiteUrl, 'localhost') !== false || strpos($clientSiteUrl, '127.0.0.1') !== false)) {
            $ssoTargetBase = $clientSiteUrl;
        } else {
            $targetUrl = !empty($clientDashUrl) ? $clientDashUrl : $clientSiteUrl;
            $parsedPath = parse_url($targetUrl, PHP_URL_PATH) ?: '';
            if (!empty($parsedPath) && $parsedPath !== '/') {
                $ssoTargetBase = 'http://' . $httpHost . rtrim($parsedPath, '/');
            }
        }
    }

    // ── Request SSO token from Hub ───────────────────────────────────────────
    $adminUserId = (int)($_SESSION['user_id'] ?? 1);

    $ch = curl_init(HUB_BASE_URL . '/api/sso/generate.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'client_id'    => $ssoClientId,
            'admin_user_id' => $adminUserId,
        ]),
        CURLOPT_HTTPHEADER     => ['X-Internal-Secret: ' . INTERNAL_SHARED_SECRET],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_TIMEOUT        => 15,
    ]);

    $rawResponse = curl_exec($ch);
    $httpCode    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError   = curl_error($ch);
    curl_close($ch);

    // Fallback: retry without SSL verification (for localhost / self-signed certs)
    if (($rawResponse === false || empty($rawResponse)) && !empty($curlError)) {
        $ch2 = curl_init(HUB_BASE_URL . '/api/sso/generate.php');
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'client_id'     => $ssoClientId,
                'admin_user_id' => $adminUserId,
            ]),
            CURLOPT_HTTPHEADER     => ['X-Internal-Secret: ' . INTERNAL_SHARED_SECRET],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_TIMEOUT        => 15,
        ]);
        $rawResponse = curl_exec($ch2);
        $httpCode    = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        $curlError   = curl_error($ch2);
        curl_close($ch2);
    }

    $response = json_decode($rawResponse, true);

    if (!empty($response['success']) && !empty($response['token'])) {
        // Build absolute return URL pointing back to THIS admin dashboard
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $adminHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $returnUrl = $scheme . '://' . $adminHost . DASHBOARD_BASE_URL . '/admin/clients_overview.php';

        // SSO target is always the dashboard sso_login.php
        $ssoLoginUrl = rtrim($ssoTargetBase, '/') . '/sso_login.php';

        header('Location: ' . $ssoLoginUrl
            . '?token='  . urlencode($response['token'])
            . '&return=' . urlencode($returnUrl)
        );
        exit();
    }

    // ── Failure diagnostic ───────────────────────────────────────────────────
    http_response_code(500);
    echo '<h2>SSO Token Generation Failed</h2><pre>';
    echo 'HUB_BASE_URL    : ' . htmlspecialchars(HUB_BASE_URL)             . "\n";
    echo 'Client ID       : ' . $ssoClientId                               . "\n";
    echo 'Client Site URL : ' . htmlspecialchars($clientSiteUrl)           . "\n";
    echo 'Admin User ID   : ' . $adminUserId                               . "\n";
    echo 'cURL HTTP Code  : ' . $httpCode                                  . "\n";
    echo 'cURL Error      : ' . htmlspecialchars($curlError)               . "\n";
    echo 'Hub Response    : ' . htmlspecialchars($rawResponse ?: '(empty)') . "\n";
    echo '</pre>';
    exit();
}

// ── Internal dashboard impersonation (view-as-client inside the admin panel) ─
$targetClientId = isset($_GET['act_as_client_id']) ? (int)$_GET['act_as_client_id'] : 0;
if ($targetClientId > 0) {
    $_SESSION['acting_client_id'] = $targetClientId;
    unset($_SESSION['client_name']);
    header('Location: ' . DASHBOARD_BASE_URL . '/pages/dashboard_home.php');
    exit();
}

// ── Fallback ─────────────────────────────────────────────────────────────────
header('Location: ' . DASHBOARD_BASE_URL . '/admin/clients_overview.php');
exit();
