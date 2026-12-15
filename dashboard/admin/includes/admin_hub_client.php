<?php
/**
 * Vision Code B Super Admin Hub API Client Helper.
 * Restricted to Main Server Super Admin Dashboard ONLY.
 * NEVER shipped or included in Client Plugin packages.
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/hub_client.php';

if (!defined('APP_MODE') || APP_MODE !== 'super_admin') {
    http_response_code(403);
    die('Forbidden: Admin API client is restricted to Super Admin environment.');
}

/**
 * Registers a new client on the Hub (Super Admin).
 */
function hubRegisterClient($name, $websiteUrl, $localDevUrl = null, $email = null) {
    $url = HUB_BASE_URL . '/api/clients.php';
    $payload = [
        'name'        => $name,
        'website_url' => $websiteUrl
    ];
    if ($localDevUrl !== null) {
        $payload['local_dev_url'] = $localDevUrl;
    }
    if (!empty($email)) {
        $payload['email'] = $email;
    }

    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $headers = ['Content-Type: application/json'];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }

    return executeCurl($url, 'POST', $payload, $headers);
}

/**
 * Updates an existing client details in the Hub (Super Admin).
 */
function hubUpdateClient($clientId, $name, $websiteUrl, $localDevUrl = null) {
    $url = HUB_BASE_URL . '/api/clients.php';
    $payload = [
        'action'      => 'update',
        'client_id'   => (int)$clientId,
        'name'        => $name,
        'website_url' => $websiteUrl
    ];
    if ($localDevUrl !== null) {
        $payload['local_dev_url'] = $localDevUrl;
    }

    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $headers = ['Content-Type: application/json'];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }

    return executeCurl($url, 'POST', $payload, $headers);
}

/**
 * Fetches client profile details as Super Admin using master key.
 */
function hubGetAdminClient($clientId) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    if (!empty($adminKey) && $clientId > 0) {
        $url = HUB_BASE_URL . '/api/clients.php?client_id=' . (int)$clientId;
        return executeCurl($url, 'GET', [], [
            'X-Hub-Admin-Key: ' . $adminKey
        ]);
    }
    return ['success' => false, 'error' => 'Super Admin master key not configured.'];
}

/**
 * Sends a POST request to permanently delete a client from the Hub (Super Admin).
 */
function hubDeleteClient($clientId) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'POST', [
        'action'    => 'delete',
        'client_id' => (int)$clientId
    ], $headers);
}

/**
 * Sends a POST request to extend a client's subscription by 1 year (Super Admin).
 */
function hubExtendClient($clientId) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'POST', [
        'action'    => 'extend',
        'client_id' => (int)$clientId
    ], $headers);
}

/**
 * Sends a POST request to change a client's status (Super Admin).
 */
function hubToggleClientStatus($clientId, $status) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'POST', [
        'action'    => 'status',
        'status'    => $status,
        'client_id' => (int)$clientId
    ], $headers);
}

/**
 * Lists all clients onboarded on the Hub (Super Admin).
 */
function hubListClients() {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'GET', [], $headers);
}

/**
 * Fetches cross-client system health metrics from the Hub (Super Admin).
 */
function hubGetSystemHealth() {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/system_health.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'GET', [], $headers);
}
