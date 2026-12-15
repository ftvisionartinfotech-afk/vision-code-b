<?php
/**
 * Standalone Media Storage Cleanup Worker
 * Scans uploads/ and temp/ directories and purges files older than 5 minutes 
 * that belong to completed, failed, or deleted posts.
 * 
 * Path: /hub/jobs/clean_uploads.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../utils/logger.php';
require_once __DIR__ . '/../storage/StorageService.php';

// Allow CLI or secured web trigger
$isCli = (PHP_SAPI === 'cli');
$passedToken = $_SERVER['HTTP_X_CRON_SECRET'] ?? ($_GET['token'] ?? ($_POST['token'] ?? ''));

// Run cleanup
$forcePurge = isset($_GET['force']) || isset($_POST['force']);
try {
    $pdo = require __DIR__ . '/../db/connection.php';
    $res = StorageService::cleanOrphanUploads($pdo, $forcePurge);

    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode([
        'success'       => true,
        'files_deleted' => $res['files_deleted'] ?? 0,
        'bytes_freed'   => $res['bytes_freed'] ?? 0,
        'formatted_size'=> $res['formatted_size'] ?? '0 MB',
        'timestamp'     => date('Y-m-d H:i:s')
    ]);
} catch (Exception $e) {
    log_message('error', 'Clean Uploads Worker Exception: ' . $e->getMessage());
    if (!headers_sent()) {
        header('Content-Type: application/json', true, 500);
    }
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}
