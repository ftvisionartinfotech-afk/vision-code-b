<?php
/**
 * Hub API v1 Client Identity Handler
 * Endpoint: GET /api/v1/client/me
 */

require_once __DIR__ . '/../../authenticate_request.php'; // Enforces session token, sets $client_id and $user_id
$pdo = require __DIR__ . '/../../../db/connection.php';
require_once __DIR__ . '/../../../utils/logger.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit();
}

try {
    // 1. Fetch client details
    $clientName = 'Unknown Client';
    $clientStatus = 'inactive';
    $clientWebsite = '';
    $clientLocalDevUrl = '';
    if ($client_id > 0) {
        $stmt = $pdo->prepare("SELECT name, status, website_url, local_dev_url FROM clients WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $client_id]);
        $client = $stmt->fetch();
        if ($client) {
            $clientName = $client['name'];
            $clientStatus = $client['status'];
            $clientWebsite = $client['website_url'] ?? '';
            $clientLocalDevUrl = $client['local_dev_url'] ?? '';
        }
    } else {
        // Global admin/staff session
        $clientName = 'Agency Administrator';
        $clientStatus = 'active';
    }

    // 2. Fetch user details
    $email = '';
    $role = 'client';
    if ($user_id > 0) {
        $stmtUser = $pdo->prepare("SELECT email, role FROM users WHERE id = :id LIMIT 1");
        $stmtUser->execute(['id' => $user_id]);
        $user = $stmtUser->fetch();
        if ($user) {
            $email = $user['email'];
            $role = $user['role'];
        }
    }

    echo json_encode([
        'success'       => true,
        'client_id'     => $client_id > 0 ? $client_id : null,
        'user_id'       => $user_id > 0 ? $user_id : null,
        'client_name'   => $clientName,
        'client_status' => $clientStatus,
        'website_url'   => $clientWebsite,
        'local_dev_url' => $clientLocalDevUrl,
        'email'         => $email,
        'role'          => $role
    ]);

} catch (Exception $e) {
    log_message('error', 'Fetching me profile failed', ['error' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to retrieve profile.']);
}
