<?php
/**
 * Media Cleanup Job.
 * Daily cron job enforcing the 90-day media retention policy.
 * Run via cron: 0 1 * * * php /path/to/hub/jobs/media_cleanup.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../utils/logger.php';

// 1. Endpoint Security
$isCli = (PHP_SAPI === 'cli');
$passedToken = $_SERVER['HTTP_X_CRON_SECRET'] ?? ($_GET['token'] ?? ($_POST['token'] ?? ''));

if (!$isCli && (empty($passedToken) || !hash_equals(CRON_SECRET, (string)$passedToken))) {
    http_response_code(403);
    log_message('warning', "Media Cleanup: Unauthorized execution attempt blocked from IP " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode(['success' => false, 'error' => 'Unauthorized: Invalid or missing X-Cron-Secret header.']);
    exit();
}

$pdo = require_once __DIR__ . '/../db/connection.php';
require_once __DIR__ . '/../storage/StorageService.php';

try {
    // 1. Fetch expired media entries
    $stmt = $pdo->prepare("
        SELECT id, storage_path, file_size_bytes FROM media_files 
        WHERE delete_after <= CURRENT_TIMESTAMP
    ");
    $stmt->execute();
    $expiredMedia = $stmt->fetchAll();

    $deletedCount = 0;
    $bytesCleaned = 0;

    if (!empty($expiredMedia)) {
        $stmtDelete = $pdo->prepare("
            DELETE FROM media_files 
            WHERE id = :id
        ");

        foreach ($expiredMedia as $media) {
            $fileId = $media['id'];
            $path = $media['storage_path'];
            $size = (int)$media['file_size_bytes'];

            // A. Remove physical file from storage
            $removed = StorageService::deleteFile($path);
            
            if ($removed) {
                // B. Delete DB tracking row
                $stmtDelete->execute(['id' => $fileId]);
                $deletedCount++;
                $bytesCleaned += $size;
            } else {
                log_message('error', "Media cleanup job failed to delete file: {$path}. DB row was preserved.");
            }
        }

        $mbCleaned = round($bytesCleaned / (1024 * 1024), 2);
        log_message('info', "Media cleanup job completed: deleted {$deletedCount} files, freeing {$mbCleaned} MB.");
    }

    // B. Enforce 5-minute media cleanup for local upload files
    StorageService::cleanOrphanUploads($pdo);

    // C. Centralized Cache and Tokens Cleanup (F1 Retention)
    $cleanedAnalytics = $pdo->exec("DELETE FROM analytics_cache WHERE fetched_at < NOW() - INTERVAL 15 DAY");
    $cleanedPosts = $pdo->exec("DELETE FROM platform_posts WHERE last_synced_at < NOW() - INTERVAL 15 DAY");
    $cleanedOAuth = $pdo->exec("DELETE FROM oauth_transactions WHERE created_at < NOW() - INTERVAL 1 DAY");
    $cleanedAdminSSO = $pdo->exec("DELETE FROM admin_sso_tokens WHERE expires_at < NOW()");
    $cleanedHubSSO = $pdo->exec("DELETE FROM hub_sso_sessions WHERE expires_at < NOW()");

    // D. Centralized Client Expirations and Purging
    $pdo->prepare("
        UPDATE clients 
        SET status = 'inactive', inactive_since = NOW() 
        WHERE status = 'active' AND expiry_date < NOW()
    ")->execute();

    $stmtExpired = $pdo->prepare("
        SELECT id FROM clients 
        WHERE status = 'inactive' AND inactive_since < DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmtExpired->execute();
    $expiredClientIds = $stmtExpired->fetchAll(PDO::FETCH_COLUMN) ?: [];

    if (!empty($expiredClientIds)) {
        foreach ($expiredClientIds as $cId) {
            $cId = (int)$cId;
            // Purge media files for client
            $stmtMedia = $pdo->prepare("
                SELECT m.storage_path FROM media_files m
                JOIN posts p ON m.post_id = p.id
                WHERE p.client_id = :id
            ");
            $stmtMedia->execute(['id' => $cId]);
            foreach ($stmtMedia->fetchAll(PDO::FETCH_COLUMN) as $mPath) {
                StorageService::deleteFile($mPath);
            }
            $pdo->prepare("
                DELETE FROM media_files 
                WHERE post_id IN (SELECT id FROM posts WHERE client_id = :id)
            ")->execute(['id' => $cId]);
            $pdo->prepare("DELETE FROM platform_posts WHERE client_id = :id")->execute(['id' => $cId]);
            $pdo->prepare("DELETE FROM analytics_cache WHERE client_id = :id")->execute(['id' => $cId]);
            $pdo->prepare("DELETE FROM platform_tokens WHERE platform_connection_id IN (SELECT id FROM platform_connections WHERE client_id = :id)")->execute(['id' => $cId]);
            $pdo->prepare("DELETE FROM platform_connections WHERE client_id = :id")->execute(['id' => $cId]);
            $pdo->prepare("DELETE FROM posts WHERE client_id = :id")->execute(['id' => $cId]);
            $pdo->prepare("DELETE FROM oauth_transactions WHERE client_id = :id")->execute(['id' => $cId]);
            $pdo->prepare("DELETE FROM clients WHERE id = :id")->execute(['id' => $cId]);
            log_message('info', "Cron: Permanently purged expired client data for client ID {$cId}");
        }
    }

    log_message('info', "Retention cleanup completed: cleaned {$cleanedAnalytics} analytics cache rows, {$cleanedPosts} cached posts, {$cleanedOAuth} oauth transactions, {$cleanedAdminSSO} admin SSO tokens, {$cleanedHubSSO} hub sessions, " . count($expiredClientIds) . " expired clients purged.");

} catch (Exception $e) {
    log_message('error', "Media and database cleanup job execution failed", ['error' => $e->getMessage()]);
}
