<?php

/**
 * Hub API v1 Client Connections Handler
 * Endpoint: GET /api/v1/client/connections
 * Endpoint: POST /api/v1/client/connections/start
 * Endpoint: DELETE /api/v1/client/connections/{id}
 */
require_once __DIR__ . '/../../authenticate_request.php';  // Enforces session token, sets $client_id and $user_id
$pdo = require __DIR__ . '/../../../db/connection.php';
require_once __DIR__ . '/../../../utils/logger.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

if ($method === 'GET') {
    try {
        $stmt = $pdo->prepare('
            SELECT pc.id, pc.platform, pc.external_account_id, pc.status, pc.connected_at, pc.last_synced_at, pt.expires_at
            FROM platform_connections pc
            LEFT JOIN platform_tokens pt ON pc.id = pt.platform_connection_id
            WHERE pc.client_id = :client_id
        ');
        $stmt->execute(['client_id' => $client_id]);
        $connections = $stmt->fetchAll() ?: [];

        $responseList = [];
        $now = time();

        foreach ($connections as $conn) {
            $expiresAt = $conn['expires_at'];
            $expiresSoon = false;

            if ($expiresAt) {
                $expiresTime = strtotime($expiresAt);
                if ($expiresTime > $now && ($expiresTime - $now) <= (7 * 24 * 3600)) {
                    $expiresSoon = true;
                }
            }

            $responseList[] = [
                'id' => (int) $conn['id'],
                'platform' => $conn['platform'],
                'external_account_id' => $conn['external_account_id'],
                'status' => $conn['status'],
                'connected_at' => $conn['connected_at'],
                'last_synced_at' => $conn['last_synced_at'] ?? null,
                'expires_at' => $expiresAt,
                'expires_soon' => $expiresSoon
            ];
        }

        echo json_encode([
            'success' => true,
            'connections' => $responseList
        ]);
    } catch (Exception $e) {
        log_message('error', 'Connections status fetch failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to retrieve connection statuses.']);
    }
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    if ($action === 'start') {
        $platform = $input['platform'] ?? '';
        $validPlatforms = ['facebook', 'instagram', 'youtube', 'linkedin', 'google_business', 'search_console'];
        if (empty($platform) || !in_array($platform, $validPlatforms, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid or unsupported platform connection request.']);
            exit();
        }

        // Resolve trusted dashboard URL strictly from registered client record (Source of Truth)
        $stmtClient = $pdo->prepare('SELECT website_url, local_dev_url, status FROM clients WHERE id = :id LIMIT 1');
        $stmtClient->execute(['id' => $client_id]);
        $clientRow = $stmtClient->fetch();

        if (!$clientRow || $clientRow['status'] !== 'active') {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Client account not found or inactive.']);
            exit();
        }

        $providedDashboardUrl = $input['dashboard_url'] ?? '';
        if (!empty($providedDashboardUrl) && filter_var($providedDashboardUrl, FILTER_VALIDATE_URL)) {
            $trustedDashboardUrl = $providedDashboardUrl;
        } else {
            $trustedBase = $clientRow['website_url'] ?: ($clientRow['local_dev_url'] ?: '');
            if (!empty($trustedBase)) {
                $trustedBase = rtrim($trustedBase, '/');
                if (strpos($trustedBase, '/dashboard') === false) {
                    $trustedDashboardUrl = $trustedBase . '/dashboard/pages/connections.php';
                } else {
                    $trustedDashboardUrl = $trustedBase . '/pages/connections.php';
                }
            } else {
                $trustedDashboardUrl = '';
            }
        }

        $stateToken = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + 300);  // 5 minutes expiration

        try {
            $stmt = $pdo->prepare('
                INSERT INTO oauth_transactions (state_token, user_id, client_id, provider, dashboard_url, expires_at)
                VALUES (:state_token, :user_id, :client_id, :provider, :dashboard_url, :expires_at)
            ');
            $stmt->execute([
                'state_token' => $stateToken,
                'user_id' => $user_id ?: null,
                'client_id' => $client_id,
                'provider' => $platform,
                'dashboard_url' => $trustedDashboardUrl,
                'expires_at' => $expiresAt
            ]);

            // Return secure OAuth initiation URL \u2014 HUB_PUBLIC_BASE_URL must be set in .env
            $publicHubBase = rtrim(getenv('HUB_PUBLIC_BASE_URL') ?: (defined('HUB_BASE_URL') ? HUB_BASE_URL : ''), '/');
            if (empty($publicHubBase)) {
                throw new RuntimeException('HUB_PUBLIC_BASE_URL is not set in environment configuration.');
            }
            $url = rtrim($publicHubBase, '/') . "/auth/connect_{$platform}.php?state_token=" . $stateToken;
            echo json_encode([
                'success' => true,
                'redirect_url' => $url
            ]);
        } catch (Exception $e) {
            log_message('error', 'Failed to create OAuth transaction', ['error' => $e->getMessage()]);
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Failed to initiate platform connection.']);
        }
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid connection action.']);
    }
} elseif ($method === 'DELETE' || ($method === 'POST' && $action === 'delete')) {
    // Disconnect connection (tenant-isolated)
    $connId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

    if ($connId <= 0) {
        // Try getting platform name as fallback to match legacy unlink_connection calls
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $platform = $input['platform'] ?? '';

        if (!empty($platform)) {
            $stmt = $pdo->prepare('SELECT id FROM platform_connections WHERE client_id = :client_id AND platform = :platform LIMIT 1');
            $stmt->execute(['client_id' => $client_id, 'platform' => $platform]);
            $connId = (int) $stmt->fetchColumn();
        }
    }

    if ($connId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Connection ID or platform parameter is required.']);
        exit();
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT client_id, platform FROM platform_connections WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $connId]);
        $connRow = $stmt->fetch();

        if (!$connRow) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Platform connection not found.']);
            exit();
        }

        // strict Tenant Isolation Check
        if ((int) $connRow['client_id'] !== $client_id) {
            $pdo->rollBack();
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access Denied: Tenant isolation violation. Connection belongs to another client.']);
            exit();
        }

        $platformName = $connRow['platform'];

        // 1. Delete associated tokens
        $pdo
            ->prepare('DELETE FROM platform_tokens WHERE platform_connection_id = :connection_id')
            ->execute(['connection_id' => $connId]);

        // 2. Delete connection itself
        $pdo
            ->prepare('DELETE FROM platform_connections WHERE id = :id')
            ->execute(['id' => $connId]);

        // 3. Clear cached posts and analytics for this platform
        $pdo
            ->prepare('DELETE FROM platform_posts WHERE client_id = :client_id AND platform = :platform')
            ->execute(['client_id' => $client_id, 'platform' => $platformName]);
        $pdo
            ->prepare('DELETE FROM analytics_cache WHERE client_id = :client_id AND platform = :platform')
            ->execute(['client_id' => $client_id, 'platform' => $platformName]);

        $pdo->commit();
        log_message('info', "Platform {$platformName} disconnected for client {$client_id}", ['connection_id' => $connId]);

        echo json_encode([
            'success' => true,
            'message' => 'Disconnected ' . ucfirst($platformName) . ' successfully.'
        ]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_message('error', "Failed to disconnect connection ID {$connId} for client {$client_id}", ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to disconnect platform connection.']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
}
