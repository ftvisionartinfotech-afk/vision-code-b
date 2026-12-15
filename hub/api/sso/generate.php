<?php
/**
 * Hub SSO Token Generator
 *
 * Authentication: X-Internal-Secret header (admin panel → Hub server-to-server).
 * Receives: admin_user_id + client_id via POST.
 * Returns: single-use SSO token valid for 5 minutes.
 *
 * The verify.php endpoint uses URL-domain matching to confirm ownership —
 * no API key fingerprinting or X-Client-API-Key needed here.
 */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $sessionPath = __DIR__ . '/../../storage/sessions';
    if (!is_dir($sessionPath)) {
        @mkdir($sessionPath, 0777, true);
    }
    @session_save_path($sessionPath);
    @session_start();
}
require_once __DIR__ . '/../../config/config.php';
$pdo = require __DIR__ . '/../../db/connection.php';
require_once __DIR__ . '/../../utils/logger.php';
require_once __DIR__ . '/../../utils/impersonation_audit.php';

header('Content-Type: application/json');

// ── Authentication ───────────────────────────────────────────────────────────
$isSessionAuthed = !empty($_SESSION['admin_authenticated']) && $_SESSION['admin_authenticated'] === true;
$isSecretAuthed  = !empty($_SERVER['HTTP_X_INTERNAL_SECRET'])
                && hash_equals(INTERNAL_SHARED_SECRET, $_SERVER['HTTP_X_INTERNAL_SECRET']);

if (!$isSessionAuthed && !$isSecretAuthed) {
    http_response_code(401);
    log_message('warning', 'SSO generate: unauthorized request');
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

// ── Resolve IDs ──────────────────────────────────────────────────────────────
// Derive acting_admin_id strictly from the authenticated context
$adminUserId = 0;
if ($isSecretAuthed) {
    $adminUserId = (int)($_POST['admin_user_id'] ?? 0);
} elseif ($isSessionAuthed) {
    $adminUserId = (int)($_SESSION['admin_user_id'] ?? 0);
}

$clientId = (int)($_POST['client_id'] ?? 0);

if ($clientId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'client_id is required']);
    exit();
}

// Confirm this client exists in the Hub
$exists = $pdo->prepare("SELECT id FROM clients WHERE id = :id LIMIT 1");
$exists->execute(['id' => $clientId]);
if (!$exists->fetchColumn()) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Client not found in Hub']);
    exit();
}

// If adminUserId belongs to a staff user, verify authorization in user_client_access
if ($adminUserId > 0) {
    $stmtRole = $pdo->prepare("SELECT role FROM users WHERE id = :uid LIMIT 1");
    $stmtRole->execute(['uid' => $adminUserId]);
    $role = $stmtRole->fetchColumn();

    if ($role === 'staff') {
        $stmtCheck = $pdo->prepare("
            SELECT 1 FROM user_client_access 
            WHERE user_id = :uid AND client_id = :cid 
            LIMIT 1
        ");
        $stmtCheck->execute(['uid' => $adminUserId, 'cid' => $clientId]);
        if (!$stmtCheck->fetchColumn()) {
            http_response_code(403);
            log_message('warning', "SSO generate rejected: staff user #{$adminUserId} not authorized for client #{$clientId}");
            echo json_encode(['success' => false, 'error' => 'Forbidden: Staff user is not assigned to this client']);
            exit();
        }
    }
}

// ── Generate token ───────────────────────────────────────────────────────────
$token     = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $token);
$expiresAt = date('Y-m-d H:i:s', strtotime('+300 seconds')); // 5 minutes

$pdo->prepare("
    INSERT INTO admin_sso_tokens (token, admin_user_id, client_id, created_at, expires_at)
    VALUES (:token, :admin_user_id, :client_id, NOW(), :expires_at)
")->execute([
    'token'        => $tokenHash, // Store SHA-256 hash in DB
    'admin_user_id' => $adminUserId,
    'client_id'    => $clientId,
    'expires_at'   => $expiresAt,
]);

log_message('info', 'SSO token generated', ['admin_user_id' => $adminUserId, 'client_id' => $clientId]);

// Audit: record that impersonation has been initiated
logImpersonationAction($pdo, [
    'acting_admin_id'  => $adminUserId,
    'target_client_id' => $clientId,
    'action'           => 'ADMIN_IMPERSONATION_STARTED',
    'result'           => 'success',
    'detail'           => 'SSO token issued for client impersonation',
]);

echo json_encode(['success' => true, 'token' => $token]);
