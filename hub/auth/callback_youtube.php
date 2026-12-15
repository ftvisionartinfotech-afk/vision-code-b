<?php
/**
 * Google OAuth Callback handler for YouTube.
 * Exchanges authorization code for access and refresh tokens, then retrieves connected YouTube Channels.
 */

session_start();
$pdo = require_once __DIR__ . '/../db/connection.php';
$platforms = require_once __DIR__ . '/../config/platforms.php';
require_once __DIR__ . '/../utils/encryption.php';
require_once __DIR__ . '/../utils/logger.php';

if (isset($_GET['error'])) {
    http_response_code(400);
    echo "Connection was not approved. Error: " . htmlspecialchars($_GET['error']);
    exit();
}

$code = $_GET['code'] ?? '';
$stateParam = $_GET['state'] ?? '';

if (empty($code) || empty($stateParam)) {
    http_response_code(400);
    echo "Error: Invalid request parameters.";
    exit();
}

// Look up transaction in oauth_transactions
$stmtTx = $pdo->prepare("
    SELECT client_id, provider, dashboard_url FROM oauth_transactions
    WHERE state_token = :token AND used_at IS NULL AND expires_at > NOW()
    LIMIT 1
");
$stmtTx->execute(['token' => $stateParam]);
$transaction = $stmtTx->fetch();

if (!$transaction) {
    http_response_code(400);
    echo "Error: Invalid, used, or expired OAuth transaction state token.";
    exit();
}

$clientId = (int)$transaction['client_id'];
$dashboardUrl = $transaction['dashboard_url'];

// Validate client against registered clients table (Source of Truth)
$stmtClient = $pdo->prepare("SELECT website_url, local_dev_url, status FROM clients WHERE id = :id LIMIT 1");
$stmtClient->execute(['id' => $clientId]);
$clientRow = $stmtClient->fetch();

if (!$clientRow || $clientRow['status'] !== 'active') {
    http_response_code(400);
    echo "Error: Unknown or inactive client account.";
    exit();
}

$trustedDomain = $clientRow['website_url'] ?: ($clientRow['local_dev_url'] ?: '');
if (!empty($trustedDomain)) {
    $regHost = parse_url($trustedDomain, PHP_URL_HOST) ?: $trustedDomain;
    $dashHost = parse_url($dashboardUrl, PHP_URL_HOST) ?: '';
    if (empty($dashHost) || (strtolower($dashHost) !== strtolower($regHost) && $dashHost !== 'localhost' && $dashHost !== '127.0.0.1')) {
        $dashboardUrl = rtrim($trustedDomain, '/') . '/pages/settings.php';
    }
}

// Mark transaction as used
$stmtMark = $pdo->prepare("UPDATE oauth_transactions SET used_at = NOW() WHERE state_token = :token");
$stmtMark->execute(['token' => $stateParam]);

$googleConfig = $platforms['google'];

// 1. Exchange OAuth code for tokens
$tokenUrl = "https://oauth2.googleapis.com/token";
$payload = [
    'code'          => $code,
    'client_id'     => $googleConfig['client_id'],
    'client_secret' => $googleConfig['client_secret'],
    'redirect_uri'  => $googleConfig['redirect_uri_youtube'],
    'grant_type'    => 'authorization_code'
];

$ch = curl_init($tokenUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$tokenData = json_decode($response, true);
if ($httpCode !== 200 || empty($tokenData['access_token'])) {
    $safeError = $tokenData['error_description'] ?? ($tokenData['error'] ?? 'YouTube token exchange failed');
    log_message('error', "Google YouTube OAuth exchange failed", [
        'provider'    => 'youtube',
        'operation'   => 'token_exchange',
        'client_id'   => $clientId,
        'http_status' => $httpCode,
        'error_msg'   => $safeError,
        'success'     => false
    ]);
    echo "Error: Google token exchange failed.";
    exit();
}

$accessToken = $tokenData['access_token'];
$refreshToken = $tokenData['refresh_token'] ?? null; // Only returned on prompt=consent consent/initial oauth
$expiresIn = (int)($tokenData['expires_in'] ?? 3600);
$expiresAt = date('Y-m-d H:i:s', time() + $expiresIn);

// 2. Fetch the connected YouTube channel details
$channelsUrl = "https://www.googleapis.com/youtube/v3/channels?part=id,snippet&mine=true";
$ch = curl_init($channelsUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $accessToken
]);
$channelsResponse = curl_exec($ch);
$channelsHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$channelsData = json_decode($channelsResponse, true);
if ($channelsHttpCode !== 200 || empty($channelsData['items'])) {
    $safeError = $channelsData['error']['message'] ?? 'Failed to retrieve YouTube Channel info';
    log_message('error', "Failed to retrieve YouTube Channel details", [
        'provider'    => 'youtube',
        'operation'   => 'list_channels',
        'client_id'   => $clientId,
        'http_status' => $channelsHttpCode,
        'error_msg'   => $safeError,
        'success'     => false
    ]);
    echo "Error: Failed to retrieve YouTube Channel info.";
    exit();
}

try {
    $pdo->beginTransaction();

    foreach ($channelsData['items'] as $channel) {
        $channelId = $channel['id'];

        // A. Insert or update the platform connection (ensure only one connection per client per platform)
        $stmt = $pdo->prepare("
            SELECT id FROM platform_connections 
            WHERE client_id = :client_id AND platform = 'youtube'
            LIMIT 1
        ");
        $stmt->execute(['client_id' => $clientId]);
        $connectionId = $stmt->fetchColumn();

        if ($connectionId) {
            $stmt = $pdo->prepare("
                UPDATE platform_connections 
                SET external_account_id = :external_id, status = 'connected', connected_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                'external_id' => $channelId,
                'id'          => $connectionId
            ]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO platform_connections (client_id, platform, external_account_id, status)
                VALUES (:client_id, 'youtube', :external_id, 'connected')
            ");
            $stmt->execute([
                'client_id'   => $clientId,
                'external_id' => $channelId
            ]);
            $connectionId = $pdo->lastInsertId();
        }

        // B. Store or update tokens
        $encryptedAccessToken = encrypt($accessToken);
        $encryptedRefreshToken = $refreshToken ? encrypt($refreshToken) : null;

        if ($encryptedRefreshToken) {
            $stmt = $pdo->prepare("
                INSERT INTO platform_tokens (platform_connection_id, access_token_encrypted, refresh_token_encrypted, expires_at)
                VALUES (:connection_id, :access_token, :refresh_token, :expires_at)
                ON DUPLICATE KEY UPDATE 
                    access_token_encrypted = VALUES(access_token_encrypted), 
                    refresh_token_encrypted = VALUES(refresh_token_encrypted), 
                    expires_at = VALUES(expires_at)
            ");
            $stmt->execute([
                'connection_id' => $connectionId,
                'access_token'  => $encryptedAccessToken,
                'refresh_token' => $encryptedRefreshToken,
                'expires_at'    => $expiresAt
            ]);
        } else {
            // Keep existing refresh token if not returned on this run
            $stmt = $pdo->prepare("
                INSERT INTO platform_tokens (platform_connection_id, access_token_encrypted, expires_at)
                VALUES (:connection_id, :access_token, :expires_at)
                ON DUPLICATE KEY UPDATE access_token_encrypted = VALUES(access_token_encrypted), expires_at = VALUES(expires_at)
            ");
            $stmt->execute([
                'connection_id' => $connectionId,
                'access_token'  => $encryptedAccessToken,
                'expires_at'    => $expiresAt
            ]);
        }
    }

    $pdo->commit();
    log_message('info', "YouTube Channel connection successful", ['client_id' => $clientId, 'channel_count' => count($channelsData['items'])]);

    header("Location: " . HUB_BASE_URL . "/auth/success.php?state=" . urlencode($stateParam) . "&platform=youtube");
    exit();

} catch (Exception $e) {
    $pdo->rollBack();
    log_message('error', "YouTube OAuth callback transaction failed", ['exception' => $e->getMessage()]);
    echo "Error: Database transaction failure.";
    exit();
}
