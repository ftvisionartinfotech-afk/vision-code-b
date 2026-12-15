<?php
/**
 * Hub SSO Session End Endpoint.
 *
 * Called by the client plugin when the Super Admin exits an impersonation session.
 * Revokes the active Hub session so it cannot be replayed or continued.
 *
 * Authentication: X-Hub-Session-Key (the active impersonation session key being ended).
 * Method: POST
 */

require_once __DIR__ . '/../../config/config.php';
$pdo = require __DIR__ . '/../../db/connection.php';
require_once __DIR__ . '/../../utils/logger.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit();
}

// Retrieve the session key being revoked
$sessionKey = '';
$headers    = function_exists('getallheaders') ? getallheaders() : [];
foreach (['X-Hub-Session-Key', 'x-hub-session-key'] as $h) {
    if (!empty($headers[$h])) { $sessionKey = $headers[$h]; break; }
}
if (empty($sessionKey) && !empty($_SERVER['HTTP_X_HUB_SESSION_KEY'])) {
    $sessionKey = $_SERVER['HTTP_X_HUB_SESSION_KEY'];
}

if (empty($sessionKey)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing session key']);
    exit();
}

// Load the session record using hashed session key
$sessionKeyHash = hash('sha256', $sessionKey);
$stmt = $pdo->prepare("
    SELECT id, client_id, user_id, access_mode, revoked_at
    FROM hub_sso_sessions
    WHERE session_key = :key_hash
    LIMIT 1
");
$stmt->execute(['key_hash' => $sessionKeyHash]);
$session = $stmt->fetch();

if (!$session) {
    // Already gone — treat as success (idempotent)
    echo json_encode(['success' => true, 'message' => 'Session not found (already ended)']);
    exit();
}

if ($session['revoked_at'] !== null) {
    echo json_encode(['success' => true, 'message' => 'Session already revoked']);
    exit();
}

// Revoke the session — set revoked_at to prevent further use
$pdo->prepare("UPDATE hub_sso_sessions SET revoked_at = NOW() WHERE id = :id")
    ->execute(['id' => $session['id']]);

// Write audit log
$clientId  = (int)$session['client_id'];
$adminId   = $session['user_id'] ? (int)$session['user_id'] : null;
$accessMode = $session['access_mode'] ?? 'unknown';

$pdo->prepare("
    INSERT INTO impersonation_audit_log
        (acting_admin_id, target_client_id, action, ip_address, created_at)
    VALUES
        (:admin_id, :client_id, 'ADMIN_IMPERSONATION_ENDED', :ip, NOW())
")->execute([
    'admin_id'  => $adminId,
    'client_id' => $clientId,
    'ip'        => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
]);

log_message('info', 'SSO session revoked', [
    'client_id'     => $clientId,
    'admin_user_id' => $adminId,
    'access_mode'   => $accessMode,
]);

echo json_encode(['success' => true, 'message' => 'Session ended']);
