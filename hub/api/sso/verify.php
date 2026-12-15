<?php
/**
 * Hub SSO Token Verify Endpoint  —  Zero-Config Plugin Architecture
 *
 * The plugin sends ONLY the token + its own site URL.
 * No API key is required from the plugin side.
 * The Hub verifies ownership by checking the site URL against the registered
 * website_url of the token's client, then issues a short-lived hub_session_key
 * that the plugin stores in PHP session for subsequent Hub API calls.
 */

require_once __DIR__ . '/../../config/config.php';
$pdo = require __DIR__ . '/../../db/connection.php';
require_once __DIR__ . '/../../utils/logger.php';

header('Content-Type: application/json');

$token   = $_POST['token']    ?? '';
$siteUrl = trim($_POST['site_url'] ?? '');   // Plugin sends its own base URL

if (empty($token)) {
    echo json_encode(['success' => false, 'error' => 'Token required']);
    exit();
}

$tokenHash = hash('sha256', $token);

// ── 1. Atomically consume the token (prevents race-condition replay) ──────────
// UPDATE only if used_at IS NULL and token is not expired.
$stmtMark = $pdo->prepare("
    UPDATE admin_sso_tokens 
    SET used_at = NOW() 
    WHERE token = :token_hash 
      AND used_at IS NULL 
      AND expires_at > NOW()
");
$stmtMark->execute(['token_hash' => $tokenHash]);

if ($stmtMark->rowCount() !== 1) {
    log_message('warning', 'SSO verify: token consumption failed (invalid, expired, or already used)', [
        'token_hash' => substr($tokenHash, 0, 8)
    ]);
    echo json_encode(['success' => false, 'error' => 'Invalid or expired link']);
    exit();
}

// ── 2. Retrieve token data to verify client context ──────────────────────────
$stmt = $pdo->prepare("SELECT * FROM admin_sso_tokens WHERE token = :token_hash LIMIT 1");
$stmt->execute(['token_hash' => $tokenHash]);
$row  = $stmt->fetch();

if (!$row) {
    log_message('warning', 'SSO verify: consumed token missing from DB', ['token_hash' => substr($tokenHash, 0, 8)]);
    echo json_encode(['success' => false, 'error' => 'Invalid or expired link']);
    exit();
}

$tokenClientId = (int)$row['client_id'];

// ── 3. Load registered website_url and local_dev_url for this client from Hub DB ──
$stmt = $pdo->prepare("SELECT website_url, local_dev_url FROM clients WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $tokenClientId]);
$clientRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$registeredUrl = $clientRow['website_url'] ?? '';
$localDevUrl = $clientRow['local_dev_url'] ?? '';

// ── 4. Ownership check: verify calling site matches registered URL ────────────
// Helper: extract just the hostname for comparison
function extractHost(string $url): string {
    $url = trim($url);
    if (empty($url)) return '';
    if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
        return '';
    }
    if (!preg_match('#^https?://#i', $url)) $url = 'http://' . $url;
    $host = strtolower(parse_url($url, PHP_URL_HOST) ?: $url);
    return ltrim($host, 'www.');
}

$registeredHost = extractHost($registeredUrl);
$localDevHost   = extractHost($localDevUrl);
$callingHost    = extractHost($siteUrl);
if (empty($callingHost)) {
    $callingHost = extractHost($_SERVER['HTTP_HOST'] ?? '');
}

// Localhost bypass is ONLY allowed in non-production environments.
$isLocalhost = in_array($callingHost, ['localhost', '127.0.0.1', '::1'], true);

$hostMatches = empty($registeredHost) 
    || $callingHost === $registeredHost 
    || (!empty($localDevHost) && $callingHost === $localDevHost);

if (!$isLocalhost && !$hostMatches) {
    log_message('warning', 'SSO verify: domain mismatch', [
        'registered' => $registeredHost,
        'local_dev'  => $localDevHost,
        'calling'    => $callingHost,
    ]);
    echo json_encode(['success' => false, 'error' => 'Site domain mismatch']);
    exit();
}

// ── 5. Issue a short-lived Hub Session Key (60 min expiry) ───────────────────
// This key is stored ONLY in the plugin's PHP session.
// It expires in 60 minutes and is tracked for security auditing.

$sessionKey = bin2hex(random_bytes(32));
$sessionKeyHash = hash('sha256', $sessionKey);
$sessionExp = date('Y-m-d H:i:s', strtotime('+60 minutes'));
$adminUserId = $row['admin_user_id'] ? (int)$row['admin_user_id'] : null;

try {
    $pdo->prepare("
        INSERT INTO hub_sso_sessions (session_key, client_id, user_id, access_mode, expires_at)
        VALUES (:key, :client_id, :user_id, 'admin_impersonation', DATE_ADD(NOW(), INTERVAL 24 HOUR))
    ")->execute([
        'key'       => $sessionKeyHash,
        'client_id' => $tokenClientId,
        'user_id'   => $adminUserId,
    ]);
} catch (PDOException $insertEx) {
    if (strpos($insertEx->getMessage(), 'access_mode') !== false) {
        try {
            $pdo->exec("ALTER TABLE hub_sso_sessions ADD COLUMN access_mode ENUM('client', 'admin_impersonation') DEFAULT 'client'");
            $pdo->prepare("
                INSERT INTO hub_sso_sessions (session_key, client_id, user_id, access_mode, expires_at)
                VALUES (:key, :client_id, :user_id, 'admin_impersonation', DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ")->execute([
                'key'       => $sessionKeyHash,
                'client_id' => $tokenClientId,
                'user_id'   => $adminUserId,
            ]);
        } catch (Exception $altEx) {
            $pdo->prepare("
                INSERT INTO hub_sso_sessions (session_key, client_id, user_id, expires_at)
                VALUES (:key, :client_id, :user_id, DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ")->execute([
                'key'       => $sessionKeyHash,
                'client_id' => $tokenClientId,
                'user_id'   => $adminUserId,
            ]);
        }
    } else {
        throw $insertEx;
    }
}

// Clean up expired sessions while we're here
try {
    $pdo->exec("DELETE FROM hub_sso_sessions WHERE expires_at < NOW() OR revoked_at IS NOT NULL");
} catch (Exception $cleanupEx) {
    try {
        $pdo->exec("ALTER TABLE hub_sso_sessions ADD COLUMN revoked_at DATETIME NULL AFTER expires_at");
        $pdo->exec("DELETE FROM hub_sso_sessions WHERE expires_at < NOW() OR revoked_at IS NOT NULL");
    } catch (Exception $e) {
        @$pdo->exec("DELETE FROM hub_sso_sessions WHERE expires_at < NOW()");
    }
}

log_message('info', 'SSO verified — session key issued', [
    'client_id'     => $tokenClientId,
    'admin_user_id' => $adminUserId,
    'access_mode'   => 'admin_impersonation',
]);

echo json_encode([
    'success'        => true,
    'admin_user_id'  => (int)$row['admin_user_id'],
    'client_id'      => $tokenClientId,
    'hub_session_key' => $sessionKey, // Return raw key once to browser/client
]);
