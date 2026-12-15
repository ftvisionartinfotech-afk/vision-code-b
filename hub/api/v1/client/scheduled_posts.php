<?php
/**
 * Hub API v1 Scheduled Posts Handler
 * Endpoint: GET /api/v1/client/scheduled-posts
 * Endpoint: POST /api/v1/client/scheduled-posts
 */

require_once __DIR__ . '/../../authenticate_request.php'; // Enforces session token, sets $client_id and $user_id
$pdo = require __DIR__ . '/../../../db/connection.php';
require_once __DIR__ . '/../../../utils/logger.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        // Fetch scheduled and queued posts
        $stmt = $pdo->prepare("
            SELECT p.id, p.content, p.title, p.media_temp_path as media_path, p.status, p.scheduled_at, p.created_at, pc.platform
            FROM posts p
            JOIN platform_connections pc ON p.platform_connection_id = pc.id
            WHERE p.client_id = :client_id AND p.status IN ('scheduled', 'queued', 'processing', 'publishing')
            ORDER BY p.scheduled_at ASC
        ");
        $stmt->execute(['client_id' => $client_id]);
        $posts = $stmt->fetchAll() ?: [];
        
        echo json_encode([
            'success' => true,
            'posts'   => $posts
        ]);
    } catch (Exception $e) {
        log_message('error', 'Fetching scheduled posts failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to retrieve scheduled posts.']);
    }
} elseif ($method === 'POST') {
    // Create scheduled post
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    
    $platform = strtolower(trim($input['platform'] ?? $input['platforms'] ?? ''));
    $content = $input['content'] ?? '';
    $mediaTempPath = $input['media_temp_path'] ?? null;
    $title = $input['title'] ?? null;
    $scheduledAt = trim($input['scheduled_at'] ?? '');
    
    $allowedPlatforms = ['facebook', 'instagram', 'youtube', 'google_business', 'search_console', 'linkedin'];
    if (empty($platform) || !in_array($platform, $allowedPlatforms, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid or missing platform.']);
        exit();
    }
    
    if (empty($scheduledAt)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'scheduled_at field is required.']);
        exit();
    }
    
    $schedTime = strtotime($scheduledAt);
    if (!$schedTime || $schedTime <= time()) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Scheduled release time must be in the future.']);
        exit();
    }
    
    // Limit scheduling to a maximum of 1 year in the future
    if ($schedTime > strtotime('+365 days')) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Scheduled release time must be within 1 year.']);
        exit();
    }
    
    $sqlScheduledAt = date('Y-m-d H:i:s', $schedTime);
    
    try {
        // Look up platform connection
        $stmtConn = $pdo->prepare("
            SELECT id FROM platform_connections 
            WHERE client_id = :client_id AND platform = :platform AND status = 'connected'
            LIMIT 1
        ");
        $stmtConn->execute([
            'client_id' => $client_id, // Derived from session token
            'platform'  => $platform
        ]);
        $connectionId = $stmtConn->fetchColumn();
        
        if (!$connectionId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => "No active connected integration found for {$platform}."]);
            exit();
        }
        
        // Validate platform-specific rules
        if ($platform === 'instagram' && empty($mediaTempPath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Instagram posts require an image or video attachment.']);
            exit();
        }
        if ($platform === 'youtube' && empty($mediaTempPath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'YouTube uploads require a video attachment.']);
            exit();
        }
        
        // Insert post row into posts table in 'scheduled' state
        $stmt = $pdo->prepare("
            INSERT INTO posts (client_id, platform_connection_id, content, title, media_temp_path, status, scheduled_at)
            VALUES (:client_id, :connection_id, :content, :title, :media_path, 'scheduled', :scheduled_at)
        ");
        $stmt->execute([
            'client_id'     => $client_id, // Derived from session token
            'connection_id' => $connectionId,
            'content'       => $content,
            'title'         => $title,
            'media_path'    => $mediaTempPath,
            'scheduled_at'  => $sqlScheduledAt
        ]);
        $postId = $pdo->lastInsertId();
        
        echo json_encode([
            'success' => true,
            'post_id' => (int)$postId,
            'status'  => 'scheduled',
            'scheduled_at' => $sqlScheduledAt
        ]);
    } catch (Exception $e) {
        log_message('error', 'Scheduled post creation failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to create scheduled post.']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
}
