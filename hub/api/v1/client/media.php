<?php
/**
 * Hub API v1 Media Upload Handler
 * Endpoint: POST /api/v1/client/media
 */

ob_start();

require_once __DIR__ . '/../../authenticate_request.php'; // Enforces session token, sets $client_id and $user_id
require_once __DIR__ . '/../../../storage/StorageService.php';
require_once __DIR__ . '/../../../utils/logger.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ob_end_clean();
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit();
}

if (empty($_FILES['media'])) {
    ob_end_clean();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No media file provided in upload.']);
    exit();
}

$file = $_FILES['media'];

// Validate file upload error code
if ($file['error'] !== UPLOAD_ERR_OK) {
    ob_end_clean();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'File upload error code: ' . $file['error']]);
    exit();
}

try {
    // Generate a temporary folder inside hub if it does not exist
    $tempDir = __DIR__ . '/../../../storage/temp';
    if (!is_dir($tempDir)) {
        mkdir($tempDir, 0755, true);
    }

    // Sanitize the original filename
    $rawName     = basename($file['name']);
    $sanitized   = strtolower(preg_replace('/[^a-zA-Z0-9.\-_]/', '_', $rawName));
    $sanitized   = preg_replace('/_+/', '_', $sanitized); // collapse consecutive underscores
    $tempLocalPath = $tempDir . '/' . time() . '_' . $sanitized;
    
    // Move uploaded file to temporary location
    if (!move_uploaded_file($file['tmp_name'], $tempLocalPath)) {
        throw new Exception("Failed to move uploaded file to temporary directory.");
    }

    // StorageService handles file copy and temp cleaning
    $storagePath = StorageService::uploadTempFile($tempLocalPath, $client_id);

    if (!$storagePath) {
        if (file_exists($tempLocalPath)) {
            @unlink($tempLocalPath);
        }
        throw new Exception("Media upload failed via StorageService (unsupported format or size exceeded).");
    }

    if (file_exists($tempLocalPath)) {
        @unlink($tempLocalPath);
    }

    ob_end_clean();
    http_response_code(201);
    echo json_encode([
        'success'         => true,
        'media_temp_path' => $storagePath,
        'public_url'      => StorageService::getPublicUrl($storagePath)
    ]);

} catch (Exception $e) {
    log_message('error', 'API upload failure', ['exception' => $e->getMessage()]);
    if (isset($tempLocalPath) && file_exists($tempLocalPath)) {
        @unlink($tempLocalPath);
    }
    
    ob_end_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Media upload failed: ' . $e->getMessage()
    ]);
}
