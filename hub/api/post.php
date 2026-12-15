<?php
/**
 * Publish Post Endpoint.
 * Endpoint: POST /api/post.php
 */

require_once __DIR__ . '/authenticate_request.php'; // Defines $client_id
$pdo = require __DIR__ . '/../db/connection.php';
require_once __DIR__ . '/../utils/encryption.php';
require_once __DIR__ . '/../utils/logger.php';
require_once __DIR__ . '/../utils/token_helper.php';
require_once __DIR__ . '/../storage/StorageService.php';

// Include all platform handlers
require_once __DIR__ . '/../platforms/FacebookHandler.php';
require_once __DIR__ . '/../platforms/InstagramHandler.php';
require_once __DIR__ . '/../platforms/YouTubeHandler.php';
require_once __DIR__ . '/../platforms/LinkedInHandler.php';
require_once __DIR__ . '/../platforms/GoogleBusinessHandler.php';

// Accept JSON input
$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

$platformsInput = $input['platforms'] ?? $input['platform'] ?? [];
$content = $input['content'] ?? '';
$mediaTempPath = $input['media_temp_path'] ?? null; // e.g. path inside B2
$title = $input['title'] ?? 'New Post'; // Used for YouTube title
if (empty($platformsInput)) {
    header('Content-Type: application/json', true, 400);
    echo json_encode(['success' => false, 'error' => 'Missing platform(s) field']);
    exit();
}

if (!is_array($platformsInput)) {
    $platformsInput = [$platformsInput];
}

$results = [];

foreach ($platformsInput as $platform) {
    try {
        // 1. Fetch connection details and access token
        $stmt = $pdo->prepare("
            SELECT pc.id as connection_id, pc.external_account_id, pt.access_token_encrypted, pt.refresh_token_encrypted 
            FROM platform_connections pc
            JOIN platform_tokens pt ON pc.id = pt.platform_connection_id
            WHERE pc.client_id = :client_id AND pc.platform = :platform AND pc.status = 'connected'
            LIMIT 1
        ");
        $stmt->execute([
            'client_id' => $client_id,
            'platform'  => $platform
        ]);
        
        $connection = $stmt->fetch();
        if (!$connection) {
            $results[$platform] = [
                'success' => false,
                'error'   => "No active connected account found for this client on {$platform}."
            ];
            continue;
        }

        $connectionId = $connection['connection_id'];
        $externalAccountId = $connection['external_account_id'];
        $token = get_valid_platform_token($pdo, $client_id, $platform);

        // Generate CDN public URL if media is supplied
        $mediaPublicUrl = $mediaTempPath ? StorageService::getPublicUrl($mediaTempPath) : null;
        
        $scheduledAt = !empty($input['scheduled_at']) ? $input['scheduled_at'] : null;
        $initialStatus = $scheduledAt ? 'scheduled' : 'queued';
        $title = !empty($input['title']) ? $input['title'] : null;

        // Define initial post entry
        $stmt = $pdo->prepare("
            INSERT INTO posts (client_id, platform_connection_id, content, title, media_temp_path, status, scheduled_at)
            VALUES (:client_id, :connection_id, :content, :title, :media_path, :status, :scheduled_at)
        ");
        $stmt->execute([
            'client_id'     => $client_id,
            'connection_id' => $connectionId,
            'content'       => $content,
            'title'          => $title,
            'media_path'    => $mediaTempPath,
            'status'        => $initialStatus,
            'scheduled_at'  => $scheduledAt
        ]);
        $postId = $pdo->lastInsertId();

        // All posts (scheduled and immediate) are processed asynchronously via the background queue worker.
        // This prevents synchronous platform API connection delays and timeouts for the user.
        $results[$platform] = [
            'success'      => true,
            'post_id'      => (int)$postId,
            'status'       => $initialStatus,
            'scheduled_at' => $scheduledAt
        ];
    } catch (Exception $e) {
        log_message('error', "Failed to create post record on {$platform}", ['message' => $e->getMessage()]);
        $results[$platform] = [
            'success' => false,
            'error'   => 'Failed to create post request.'
        ];
    }
}

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'results' => $results
]);
