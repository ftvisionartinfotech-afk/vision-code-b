<?php
/**
 * API Authentication Middleware.
 *
 * Validates X-Hub-Session-Key and exposes to calling scripts:
 *   $client_id       — resolved, authoritative tenant ID
 *   $user_id         — authenticated user ID (null for normal clients)
 *   $access_mode     — 'admin_impersonation' | 'client' | 'staff_delegation'
 *   $acting_admin_id — set when access_mode = admin_impersonation
 */

$pdo = require __DIR__ . '/../db/connection.php';
require_once __DIR__ . '/../utils/logger.php';

// Variables exposed to calling scripts
$client_id       = null;
$user_id         = null;
$access_mode     = 'client';
$acting_admin_id = null;

// Retrieve headers in a cross-compatible way
$headers = [];
if (function_exists('getallheaders')) {
    $headers = getallheaders();
} else {
    foreach ($_SERVER as $name => $value) {
        if (substr($name, 0, 5) == 'HTTP_') {
            $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
        }
    }
}

// Determine requested client ID from header or query param using strict validation
$requestedClientId = 0;
$rawClientId = $_SERVER['HTTP_X_CLIENT_ID'] ?? ($headers['X-Client-Id'] ?? ($headers['x-client-id'] ?? ($_GET['client_id'] ?? '')));
if ($rawClientId !== '') {
    $val = filter_var($rawClientId, FILTER_VALIDATE_INT);
    if ($val !== false && $val > 0) {
        $requestedClientId = $val;
    }
}

// ── 1. Admin Master Key Authentication: X-Hub-Admin-Key ──
$adminKey = $_SERVER['HTTP_X_HUB_ADMIN_KEY'] ?? ($headers['X-Hub-Admin-Key'] ?? ($headers['x-hub-admin-key'] ?? ''));
if (!empty($adminKey) && defined('HUB_ADMIN_MASTER_KEY') && !empty(HUB_ADMIN_MASTER_KEY) && hash_equals(HUB_ADMIN_MASTER_KEY, $adminKey)) {
    $user_role = 'admin';
    $access_mode = 'admin_master_key';
    $client_id = $requestedClientId > 0 ? $requestedClientId : null;
    $user_id = null;
    return; // Authorized via Admin Master Key
}

// ── 2. Internal Shared Secret Authentication: X-Internal-Secret ──
$internalSecret = $_SERVER['HTTP_X_INTERNAL_SECRET'] ?? ($headers['X-Internal-Secret'] ?? ($headers['x-internal-secret'] ?? ''));
if (!empty($internalSecret) && defined('INTERNAL_SHARED_SECRET') && !empty(INTERNAL_SHARED_SECRET) && hash_equals(INTERNAL_SHARED_SECRET, $internalSecret)) {
    $user_role = 'admin';
    $access_mode = 'internal_secret';
    $client_id = $requestedClientId > 0 ? $requestedClientId : null;
    $user_id = null;
    return; // Authorized via Internal Secret
}

// ── 3. PHP Session Admin Authentication ──
if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['admin_authenticated']) && $_SESSION['admin_authenticated'] === true) {
    $user_role = 'admin';
    $access_mode = 'admin_session';
    $client_id = $requestedClientId > 0 ? $requestedClientId : null;
    return; // Authorized via PHP Admin Session
}

// ── 4. Session Token Authentication: X-Hub-Session-Key ──
// The plugin provides a session key issued after client login or admin SSO.
$hubSessionKey = $_SERVER['HTTP_X_HUB_SESSION_KEY'] ?? ($_SERVER['REDIRECT_HTTP_X_HUB_SESSION_KEY'] ?? '');
if (empty($hubSessionKey)) {
    foreach ($headers as $k => $v) {
        if (strtolower(str_replace('_', '-', $k)) === 'x-hub-session-key') {
            $hubSessionKey = $v;
            break;
        }
    }
}
if (empty($hubSessionKey)) {
    $hubSessionKey = $_GET['hub_session_key'] ?? ($_POST['hub_session_key'] ?? '');
}

if (!empty($hubSessionKey)) {
    $hubSessionKeyHash = hash('sha256', $hubSessionKey);
    $stmt = $pdo->prepare("
        SELECT s.id as session_record_id, s.client_id, s.user_id, s.access_mode, u.role 
        FROM hub_sso_sessions s
        LEFT JOIN users u ON s.user_id = u.id
        WHERE s.session_key = :key_hash AND s.expires_at > NOW() AND s.revoked_at IS NULL
        LIMIT 1
    ");
    $stmt->execute(['key_hash' => $hubSessionKeyHash]);
    $sessionRow = $stmt->fetch();

    if ($sessionRow) {
        $session_client_id = (int)($sessionRow['client_id'] ?? 0);
        $user_id           = $sessionRow['user_id'] !== null ? (int)$sessionRow['user_id'] : null;
        $user_role         = $sessionRow['role'] ?? 'client';
        $access_mode       = $sessionRow['access_mode'] ?? 'client';

        // ── Installation Credential Authentication ────────────────────────────
        $hubInstallKey = $_SERVER['HTTP_X_HUB_INSTALL_KEY'] ?? ($headers['X-Hub-Install-Key'] ?? ($headers['x-hub-install-key'] ?? ''));
        if (!empty($hubInstallKey)) {
            $installKeyHash = hash('sha256', $hubInstallKey);
            $stmtInst = $pdo->prepare("
                SELECT client_id, status FROM client_installations 
                WHERE install_key_hash = :hash LIMIT 1
            ");
            $stmtInst->execute(['hash' => $installKeyHash]);
            $instRow = $stmtInst->fetch();
            if ($instRow) {
                if ($instRow['status'] !== 'active') {
                    header('Content-Type: application/json', true, 401);
                    echo json_encode(['success' => false, 'error' => 'Client installation credential has been revoked or suspended.']);
                    exit();
                }
                $instClientId = (int)$instRow['client_id'];
                if ($user_role === 'client' && $session_client_id > 0 && $instClientId !== $session_client_id) {
                    header('Content-Type: application/json', true, 403);
                    echo json_encode(['success' => false, 'error' => 'Installation credential does not match the active session client context.']);
                    exit();
                }
            }
        }

        // Update last_used_at for audit
        try {
            $pdo->prepare("UPDATE hub_sso_sessions SET last_used_at = NOW() WHERE id = :sid")
                ->execute(['sid' => $sessionRow['session_record_id']]);
        } catch (Exception $e) {
            // Non-blocking
        }

        // ── Access mode determines client resolution strategy ───────────────────
        if ($access_mode === 'admin_impersonation') {
            $client_id       = $session_client_id;
            $acting_admin_id = $user_id;  // ID of the Super Admin who is impersonating

            if ($client_id <= 0) {
                header('Content-Type: application/json', true, 400);
                echo json_encode(['success' => false, 'error' => 'Impersonation session has no target client.']);
                exit();
            }

        } elseif ($user_role === 'admin') {
            // Direct admin session (not impersonation) — global access or target client if specified
            $client_id = ($requestedClientId > 0) ? $requestedClientId : ($session_client_id > 0 ? $session_client_id : null);

        } elseif ($user_role === 'staff') {
            // Staff MUST be authorized in user_client_access for the target client
            $targetClient = ($requestedClientId > 0) ? $requestedClientId : $session_client_id;
            if ($targetClient <= 0) {
                header('Content-Type: application/json', true, 400);
                echo json_encode(['success' => false, 'error' => 'Client ID is required for staff access.']);
                exit();
            }

            $stmtAccess = $pdo->prepare("
                SELECT 1 FROM user_client_access 
                WHERE user_id = :uid AND client_id = :cid 
                LIMIT 1
            ");
            $stmtAccess->execute(['uid' => $user_id, 'cid' => $targetClient]);
            if (!$stmtAccess->fetchColumn()) {
                header('Content-Type: application/json', true, 403);
                echo json_encode(['success' => false, 'error' => 'Forbidden: Staff user is not authorized to access this client.']);
                log_message('warning', "Staff access forbidden: user #{$user_id} tried to access client #{$targetClient}");
                exit();
            }
            $client_id = $targetClient;

        } else {
            // Normal client role: strictly bound to session client_id. No override allowed.
            $client_id = $session_client_id;
        }

        if (($client_id === null || $client_id <= 0) && $user_role !== 'admin') {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => 'Invalid client context.']);
            exit();
        }

        $api_key = '';
        return; // Session successfully authenticated
    }
}

// If no valid credentials provided, reject immediately
header('Content-Type: application/json', true, 401);
echo json_encode([
    'success' => false,
    'error'   => 'Unauthorized: Missing or invalid X-Hub-Session-Key header.'
]);
log_message('warning', 'API request rejected: missing or invalid X-Hub-Session-Key', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
exit();
