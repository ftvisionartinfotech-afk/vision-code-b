<?php

/**
 * Queue Worker Job.
 * Processes batches of queued posts using transaction-level locking.
 * Runs via CLI or HTTP trigger secured with a token.
 */

// Allow long execution time and continue running even if HTTP client aborts/disconnects
ignore_user_abort(true);
set_time_limit(0);

$startTime = microtime(true);

// Non-blocking file-lock check to prevent concurrent runs
$lockFile = __DIR__ . '/queue_worker.lock';
$lockHandle = fopen($lockFile, 'c');
if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    log_message('info', "Queue Worker: Another instance is already running. Exiting.");
    if (PHP_SAPI !== 'cli') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Another instance is already running.']);
    }
    exit();
}

register_shutdown_function(function() use ($lockHandle, $lockFile) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    @unlink($lockFile);
});

$pdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : require __DIR__ . '/../db/connection.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../utils/encryption.php';
require_once __DIR__ . '/../utils/logger.php';
require_once __DIR__ . '/../storage/StorageService.php';
require_once __DIR__ . '/../utils/token_helper.php';

// Include Platform Handlers (WhatsAppHandler removed)
require_once __DIR__ . '/../platforms/FacebookHandler.php';
require_once __DIR__ . '/../platforms/InstagramHandler.php';
require_once __DIR__ . '/../platforms/YouTubeHandler.php';
require_once __DIR__ . '/../platforms/LinkedInHandler.php';
require_once __DIR__ . '/../platforms/GoogleBusinessHandler.php';

// 1. Endpoint Security
$isCli = (PHP_SAPI === 'cli');
$passedToken = $_SERVER['HTTP_X_CRON_SECRET'] ?? ($_GET['token'] ?? ($_POST['token'] ?? ''));

if (!$isCli && (empty($passedToken) || !hash_equals(CRON_SECRET, (string)$passedToken))) {
    http_response_code(403);
    log_message('warning', 'Queue Worker: Unauthorized execution attempt blocked from IP ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    echo json_encode(['success' => false, 'error' => 'Unauthorized: Invalid or missing X-Cron-Secret header.']);
    exit();
}

log_message('info', 'Queue Worker: Started execution.');

$selectTitleColumn = 'p.title, ';
$selectVisibilityColumn = 'p.visibility, ';

// --- ASYNC DELETIONS PROCESSING ---
try {
    // Fetch posts marked for async deletion
    $stmtDel = $pdo->query("
        SELECT p.id as post_id, p.client_id, p.media_temp_path, p.external_post_id,
               pc.platform
        FROM posts p
        JOIN platform_connections pc ON p.platform_connection_id = pc.id
        WHERE p.status = 'pending_delete'
    ");
    $deletingPosts = $stmtDel->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($deletingPosts)) {
        log_message('info', 'Queue Worker: Found ' . count($deletingPosts) . ' pending deletes.');

        // Dashboard DB connection removed

        foreach ($deletingPosts as $dp) {
            $postId = (int) $dp['post_id'];
            $clientId = (int) $dp['client_id'];
            $platform = $dp['platform'];
            $externalPostId = $dp['external_post_id'];
            $mediaPath = $dp['media_temp_path'] ?? '';

            log_message('info', "Queue Worker Deletes: Processing deletion for Post ID {$postId} on {$platform}");

            $externalDeleteSucceeded = true;

            if (!empty($externalPostId)) {
                $token = get_valid_platform_token($pdo, $clientId, $platform);
                try {
                    switch ($platform) {
                        case 'facebook':
                            $fbPostId = ensureFacebookCompositeId($pdo, $clientId, $externalPostId);
                            FacebookHandler::deletePost($token, $fbPostId);
                            break;

                        case 'instagram':
                            if (empty($token)) {
                                $token = get_valid_platform_token($pdo, $clientId, 'facebook');
                            }
                            InstagramHandler::deletePost($token, $externalPostId);
                            break;

                        case 'linkedin':
                            LinkedInHandler::deletePost($token, $externalPostId);
                            break;

                        case 'google_business':
                            GoogleBusinessHandler::deletePost($token, $externalPostId);
                            break;

                        case 'youtube':
                            YouTubeHandler::deleteVideo($token, $externalPostId);
                            break;
                    }
                } catch (Exception $platEx) {
                    $err = $platEx->getMessage();
                    $alreadyDeleted = false;
                    $deletedPhrases = ['not found', 'does not exist', 'invalid object', 'unsupported get request', 'cannot be found'];
                    foreach ($deletedPhrases as $phrase) {
                        if (stripos($err, $phrase) !== false) {
                            $alreadyDeleted = true;
                            break;
                        }
                    }
                    if (!$alreadyDeleted) {
                        $externalDeleteSucceeded = false;
                        log_message('error', "Queue Worker Deletes: Platform API delete failed for Post ID {$postId}", ['error' => $err]);
                    }
                }
            }

            if ($externalDeleteSucceeded) {
                // Delete media file (only if no other posts are using it)
                if (!empty($mediaPath)) {
                    $stmtCheckMedia = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE media_temp_path = :media_path AND id != :post_id");
                    $stmtCheckMedia->execute(['media_path' => $mediaPath, 'post_id' => $postId]);
                    $isUsedByOther = ($stmtCheckMedia->fetchColumn() > 0);
                    if (!$isUsedByOther) {
                        StorageService::deletePostMedia($mediaPath, $clientId);
                    }
                }

                // Delete from posts table
                $pdo->prepare('DELETE FROM posts WHERE id = :post_id')->execute(['post_id' => $postId]);

                // Clear from platform_posts cache table as well
                if (!empty($externalPostId)) {
                    $pdo->prepare('
                        DELETE FROM platform_posts 
                        WHERE platform = :platform AND platform_post_id = :external_post_id AND client_id = :client_id
                    ')->execute([
                        'platform' => $platform,
                        'external_post_id' => $externalPostId,
                        'client_id' => $clientId
                    ]);
                }
                log_message('info', "Queue Worker Deletes: Hard deleted Post ID {$postId} from Hub database and cleared platform_posts cache.");

                // Delete from Dashboard posts_cache table
                // Dashboard cache delete removed
            } else {
                // Mark as failed delete so it doesn't loop forever
                $pdo->prepare("UPDATE posts SET status = 'delete_failed' WHERE id = :post_id")->execute(['post_id' => $postId]);
            }
        }
    }
} catch (Exception $delEx) {
    log_message('error', 'Queue Worker Deletes: Error in deletion loop: ' . $delEx->getMessage());
}
// --- END ASYNC DELETIONS ---

try {
    $pdo->beginTransaction();

    // 2. Fetch and Lock queued posts limited by batch size
    $stmt = $pdo->prepare("
        SELECT p.id as post_id, p.client_id, p.content, {$selectTitleColumn}{$selectVisibilityColumn}p.media_temp_path, 
               pc.platform, pc.external_account_id, pt.access_token_encrypted,
               p.retry_count
        FROM posts p
        JOIN platform_connections pc ON p.platform_connection_id = pc.id
        JOIN platform_tokens pt ON pc.id = pt.platform_connection_id
        WHERE p.status = 'queued'
        LIMIT :batch_size
        FOR UPDATE
    ");
    $stmt->bindValue(':batch_size', QUEUE_BATCH_SIZE, PDO::PARAM_INT);
    $stmt->execute();
    $queuedPosts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($queuedPosts)) {
        $pdo->commit();
        $duration = round(microtime(true) - $startTime, 4);
        log_message('info', 'Queue Worker: No queued posts found. Finished.', ['execution_time_seconds' => $duration]);
        if (!$isCli) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'processed_posts_count' => 0, 'execution_time' => $duration]);
        }
        exit();
    }

    $postIds = array_column($queuedPosts, 'post_id');
    $placeholders = implode(',', array_fill(0, count($postIds), '?'));

    // 3. Mark posts as 'publishing' immediately to prevent overlapping workers
    $stmtUpdatePublishing = $pdo->prepare("
        UPDATE posts 
        SET status = 'publishing', last_attempt_at = NOW() 
        WHERE id IN ($placeholders)
    ");
    $stmtUpdatePublishing->execute($postIds);

    $pdo->commit();

    // Connect to Dashboard Database for Cache Updates
    $dashPdo = null;
    try {
        $dashPdo = new PDO(
            'mysql:host=' . DASHBOARD_DB_HOST . ';port=3306;dbname=' . DASHBOARD_DB_NAME . ';charset=utf8mb4',
            DASHBOARD_DB_USER,
            DASHBOARD_DB_PASS
        );
        $dashPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            $dashPdo->exec("SET time_zone = '+05:30'");
        } catch (Exception $tzEx) {
            // Ignore
        }
    } catch (Exception $e) {
        log_message('error', 'Queue Worker: Failed to connect to dashboard_db during cache sync', ['error' => $e->getMessage()]);
    }

    $stmtUpdateCacheStatus = $dashPdo ? $dashPdo->prepare("
        UPDATE posts_cache 
        SET status = 'publishing', last_attempt_at = NOW() 
        WHERE hub_post_id = ?
    ") : null;

    if ($stmtUpdateCacheStatus) {
        foreach ($postIds as $id) {
            try {
                $stmtUpdateCacheStatus->execute([$id]);
            } catch (Exception $ex) {
                log_message('error', "Queue Worker: Failed to update status to publishing in posts_cache for post ID {$id}", ['error' => $ex->getMessage()]);
            }
        }
    }

    // 4. Process each post
    $processedCount = 0;

    foreach ($queuedPosts as $post) {
        $postId = $post['post_id'];
        $clientId = $post['client_id'];
        $platform = $post['platform'];
        $content = $post['content'];
        $title = isset($post['title']) && $post['title'] !== '' ? $post['title'] : null;
        $mediaTempPath = $post['media_temp_path'];
        $externalAccountId = $post['external_account_id'];
        $currentRetryCount = (int) $post['retry_count'];

        $pdo = verifyAndReconnectDb($pdo, $dashPdo, $clientId);
        $token = get_valid_platform_token($pdo, $clientId, $platform);
        $mediaPublicUrl = $mediaTempPath ? StorageService::getPublicUrl($mediaTempPath) : null;

        // Perform public sync if the file is local (to ensure Meta can reach it immediately)
        if (!empty($mediaTempPath)) {
            $localPath = StorageService::resolveSafeLocalPath($mediaTempPath, $clientId);
            if ($localPath && file_exists($localPath)) {
                $isLocalUrl = (empty($mediaPublicUrl) || strpos($mediaPublicUrl, 'localhost') !== false || strpos($mediaPublicUrl, '127.0.0.1') !== false);
                if ($isLocalUrl) {
                    log_message('info', "Queue Worker: Local media file detected. Syncing to live public storage...", ['local_file' => $localPath]);
                    $syncedUrl = InstagramHandler::syncLocalMediaToRemotePublic($localPath);
                    if ($syncedUrl) {
                        $mediaPublicUrl = $syncedUrl;
                        log_message('info', "Queue Worker: Media synced successfully. Public URL: {$mediaPublicUrl}");
                    }
                }
            }
        }

        $externalPostId = null;
        $responseBody = '';
        $httpStatusCode = 200;
        $success = false;

        if (empty($token)) {
            $token = '';  // fallback
        }

        try {
            if (empty($token)) {
                throw new Exception('Authentication token is invalid or expired, and could not be refreshed. Please reconnect the platform connection in settings.', 401);
            }
            // Publish using platform handler
            switch ($platform) {
                case 'facebook':
                    $localPath = $mediaTempPath ? StorageService::resolveSafeLocalPath($mediaTempPath, $clientId) : null;
                    $res = FacebookHandler::publishPost($token, $externalAccountId, $content, $mediaPublicUrl, $localPath);
                    $externalPostId = $res['id'] ?? ($res['post_id'] ?? ($res['video_id'] ?? null));
                    $responseBody = json_encode([
                        'platform'         => $platform,
                        'status'           => 'published',
                        'external_post_id' => $externalPostId,
                        'http_status_code' => 200,
                        'published_at'     => date('Y-m-d H:i:s')
                    ]);
                    $success = true;
                    break;

                case 'instagram':
                    if (empty($mediaPublicUrl)) {
                        throw new Exception('Instagram requires media. No media provided.');
                    }
                    $res = InstagramHandler::publishPost($token, $externalAccountId, $content, $mediaPublicUrl);
                    $externalPostId = $res['id'] ?? null;
                    $responseBody = json_encode([
                        'platform'         => $platform,
                        'status'           => 'published',
                        'external_post_id' => $externalPostId,
                        'http_status_code' => 200,
                        'published_at'     => date('Y-m-d H:i:s')
                    ]);
                    $success = true;
                    break;


                case 'youtube':
                    $localPath = StorageService::resolveSafeLocalPath($mediaTempPath, $clientId);
                    if (!$localPath || !file_exists($localPath)) {
                        throw new Exception("YouTube video file could not be securely resolved on the server.");
                    }
                    $ytVisibility = $post["visibility"] ?? $post["privacy_status"] ?? $post["youtube_visibility"] ?? 'public';
                    $validYtStatuses = ['public', 'private', 'unlisted'];
                    if (empty($ytVisibility) || !in_array(strtolower((string)$ytVisibility), $validYtStatuses, true)) {
                        $ytVisibility = 'public';
                    }
                    $res = YouTubeHandler::uploadVideo($token, $localPath, $title, $content, $ytVisibility);
                    $externalPostId = $res['id'] ?? null;
                    $responseBody = json_encode([
                        'platform'         => $platform,
                        'status'           => 'published',
                        'external_post_id' => $externalPostId,
                        'http_status_code' => 200,
                        'published_at'     => date('Y-m-d H:i:s')
                    ]);
                    $success = true;
                    break;

                case 'linkedin':
                    $localPath = $mediaTempPath ? StorageService::resolveSafeLocalPath($mediaTempPath, $clientId) : null;
                    $res = LinkedInHandler::publishPost($token, $externalAccountId, $content, $localPath);
                    $externalPostId = $res['id'] ?? null;
                    $responseBody = json_encode([
                        'platform'         => $platform,
                        'status'           => 'published',
                        'external_post_id' => $externalPostId,
                        'http_status_code' => 200,
                        'published_at'     => date('Y-m-d H:i:s')
                    ]);
                    $success = true;
                    break;

                case 'google_business':
                    $res = GoogleBusinessHandler::createPost($token, $externalAccountId, $content, $mediaPublicUrl);
                    $externalPostId = $res['name'] ?? null;
                    $responseBody = json_encode([
                        'platform'         => $platform,
                        'status'           => 'published',
                        'external_post_id' => $externalPostId,
                        'http_status_code' => 200,
                        'published_at'     => date('Y-m-d H:i:s')
                    ]);
                    $success = true;
                    break;

                default:
                    throw new Exception("Unsupported platform: {$platform}");
            }

            verifyAndReconnectDb($pdo, $dashPdo, $clientId);
            try {
                $pdo->beginTransaction();

                // Verify the post still exists in posts table before inserting log
                $stmtCheck = $pdo->prepare('SELECT id FROM posts WHERE id = ? FOR UPDATE');
                $stmtCheck->execute([$postId]);
                if ($stmtCheck->fetch()) {
                    $stmtUpdate = $pdo->prepare("
                        UPDATE posts 
                        SET status = 'published', external_post_id = :ext_id, published_at = CURRENT_TIMESTAMP, retry_count = 0
                        WHERE id = :post_id
                    ");
                    $stmtUpdate->execute([
                        'ext_id' => $externalPostId,
                        'post_id' => $postId
                    ]);

                    $stmtLog = $pdo->prepare('
                        INSERT INTO post_logs (post_id, http_status_code, response_body, success)
                        VALUES (:post_id, 200, :response, 1)
                    ');
                    $stmtLog->execute([
                        'post_id' => $postId,
                        'response' => $responseBody
                    ]);

                    // Sync with Dashboard Cache removed

                    log_message('info', "Queue Worker: Published post ID {$postId} successfully on {$platform}");
                    $processedCount++;
                } else {
                    log_message('warning', "Queue Worker: Post ID {$postId} was deleted externally during processing. Skipping DB success updates.");
                }

                $pdo->commit();

                // Media file is preserved in uploads/ for multi-platform posting, post feed previews, and analytics history.
            } catch (Exception $dbEx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                log_message('error', "Queue Worker: DB update failed for successful post ID {$postId}", ['error' => $dbEx->getMessage()]);
            }
        } catch (Exception $e) {
            $httpStatusCode = $e->getCode() ?: 500;
            $errorCode = $e->getCode() ?: null;
            $responseBody = $e->getMessage();

            // Simplify error message to raw simple text
            $cleanErrorMsg = $responseBody;
            if (strpos($cleanErrorMsg, '{') !== false) {
                $decoded = json_decode($cleanErrorMsg, true);
                if (!empty($decoded['error']['message'])) {
                    $cleanErrorMsg = $decoded['error']['message'];
                } elseif (!empty($decoded['error_description'])) {
                    $cleanErrorMsg = $decoded['error_description'];
                }
            }
            $cleanErrorMsg = preg_replace('/(?:Exception|Error):\s*/i', '', $cleanErrorMsg);
            $cleanErrorMsg = str_ireplace([
                'Instagram Graph Exception',
                'Facebook Graph API Exception',
                'YouTube API Exception',
                'LinkedIn API Exception'
            ], '', $cleanErrorMsg);
            $cleanErrorMsg = trim(preg_replace('/\(Code:\s*\d+\)/i', '', $cleanErrorMsg));
            $cleanErrorMsg = trim(preg_replace('/Code\s*\d+\s*:/i', '', $cleanErrorMsg));
            $cleanErrorMsg = trim(preg_replace('/#\d+/i', '', $cleanErrorMsg));
            $cleanErrorMsg = ltrim($cleanErrorMsg, ': ');
            $cleanErrorMsg = ucfirst($platform) . ' error: ' . $cleanErrorMsg;

            log_message('error', "Queue Worker: Failed publishing post ID {$postId} on {$platform}", ['error' => $cleanErrorMsg]);

            // Treat execution errors as retryable by default to ensure scheduled posts never fail prematurely
            $isRetryable = true;

            verifyAndReconnectDb($pdo, $dashPdo, $clientId);
            try {
                $pdo->beginTransaction();

                // Verify the post still exists in posts table before inserting log
                $stmtCheck = $pdo->prepare('SELECT id FROM posts WHERE id = ? FOR UPDATE');
                $stmtCheck->execute([$postId]);
                if ($stmtCheck->fetch()) {
                    if ($currentRetryCount < MAX_RETRIES) {
                        $newRetryCount = $currentRetryCount + 1;
                        // Schedule retry after 1 minute (60s)
                        $newScheduledTime = date('Y-m-d H:i:s', time() + 60);

                        $stmtRetry = $pdo->prepare("
                            UPDATE posts 
                            SET status = 'scheduled', scheduled_at = :sched_at, retry_count = :retry_cnt, last_attempt_at = CURRENT_TIMESTAMP
                            WHERE id = :post_id
                        ");
                        $stmtRetry->execute([
                            'sched_at' => $newScheduledTime,
                            'retry_cnt' => $newRetryCount,
                            'post_id' => $postId
                        ]);

                        $stmtLog = $pdo->prepare('
                            INSERT INTO post_logs (post_id, http_status_code, response_body, success)
                            VALUES (:post_id, :http_code, :response, 0)
                        ');
                        $stmtLog->execute([
                            'post_id' => $postId,
                            'http_code' => $httpStatusCode,
                            'response' => json_encode([
                                'provider'           => $platform,
                                'operation'          => 'publish_retry',
                                'http_status'        => (int)$httpStatusCode,
                                'provider_post_id'   => null,
                                'provider_error_code'=> $errorCode ?: null,
                                'safe_error_message' => $cleanErrorMsg,
                                'retry_count'        => $newRetryCount,
                                'scheduled_retry_at' => $newScheduledTime,
                                'timestamp'          => date('Y-m-d H:i:s')
                            ], JSON_UNESCAPED_SLASHES)
                        ]);

                        log_message('info', "Queue Worker: Scheduled retry #{$newRetryCount} for post ID {$postId} at {$newScheduledTime}");
                    } else {
                        // Max retries exceeded -> permanent failure. Mark this post failed & roll back sister posts in same scheduled batch
                        $stmtFail = $pdo->prepare("
                            UPDATE posts 
                            SET status = 'failed', last_attempt_at = CURRENT_TIMESTAMP
                            WHERE id = :post_id
                        ");
                        $stmtFail->execute(['post_id' => $postId]);

                        $stmtLog = $pdo->prepare('
                            INSERT INTO post_logs (post_id, http_status_code, response_body, success)
                            VALUES (:post_id, :http_code, :response, 0)
                        ');
                        $stmtLog->execute([
                            'post_id' => $postId,
                            'http_code' => $httpStatusCode,
                            'response' => json_encode([
                                'provider'           => $platform,
                                'operation'          => 'publish_failure',
                                'http_status'        => (int)$httpStatusCode,
                                'provider_post_id'   => null,
                                'provider_error_code'=> $errorCode ?: null,
                                'safe_error_message' => $cleanErrorMsg,
                                'timestamp'          => date('Y-m-d H:i:s')
                            ], JSON_UNESCAPED_SLASHES)
                        ]);

                        log_message('error', "Queue Worker: Permanent publication failure for post ID {$postId} on {$platform}. Error: {$cleanErrorMsg}");

                        // MULTI-PLATFORM BATCH ROLLBACK:
                        // If one platform in a multi-platform scheduled post batch fails permanently, revert/unpublish sister posts
                        $schedAt = $post['scheduled_at'] ?? null;
                        if (!empty($mediaTempPath) || !empty($schedAt)) {
                            $stmtSisters = $pdo->prepare("
                                SELECT p.id, p.platform_connection_id, p.external_post_id, p.status, pc.platform
                                FROM posts p
                                JOIN platform_connections pc ON p.platform_connection_id = pc.id
                                WHERE p.client_id = :client_id 
                                  AND p.id != :post_id
                                  AND (
                                      (p.media_temp_path IS NOT NULL AND p.media_temp_path != '' AND p.media_temp_path = :media_path)
                                      OR (p.scheduled_at IS NOT NULL AND ABS(TIMESTAMPDIFF(SECOND, p.scheduled_at, :sched_at)) <= 300)
                                  )
                            ");
                            $stmtSisters->execute([
                                'client_id'  => $clientId,
                                'post_id'    => $postId,
                                'media_path' => $mediaTempPath,
                                'sched_at'   => $schedAt ?: date('Y-m-d H:i:s')
                            ]);
                            $sisterPosts = $stmtSisters->fetchAll(PDO::FETCH_ASSOC);

                            if (!empty($sisterPosts)) {
                                foreach ($sisterPosts as $sister) {
                                    $sisterId = (int)$sister['id'];
                                    $sisterPlat = $sister['platform'];
                                    $sisterExtId = $sister['external_post_id'];
                                    $sisterStatus = $sister['status'];

                                    // If sister post was already published, unpublish/delete from live platform API
                                    if ($sisterStatus === 'published' && !empty($sisterExtId)) {
                                        $sisterToken = get_valid_platform_token($pdo, $clientId, $sisterPlat);
                                        try {
                                            switch ($sisterPlat) {
                                                case 'facebook':
                                                    $fbId = ensureFacebookCompositeId($pdo, $clientId, $sisterExtId);
                                                    FacebookHandler::deletePost($sisterToken, $fbId);
                                                    break;
                                                case 'instagram':
                                                    InstagramHandler::deletePost($sisterToken, $sisterExtId);
                                                    break;
                                                case 'youtube':
                                                    YouTubeHandler::deleteVideo($sisterToken, $sisterExtId);
                                                    break;
                                                case 'linkedin':
                                                    LinkedInHandler::deletePost($sisterToken, $sisterExtId);
                                                    break;
                                            }
                                            log_message('info', "Batch Rollback: Deleted live published sister post ID {$sisterId} on {$sisterPlat} because {$platform} post ID {$postId} failed permanently.");
                                        } catch (Exception $rollbackEx) {
                                            log_message('warning', "Batch Rollback Warning: Could not unpublish sister post ID {$sisterId} on {$sisterPlat}: " . $rollbackEx->getMessage());
                                        }
                                    }

                                    // Mark sister post as failed due to batch rollback
                                    $stmtRollbackSister = $pdo->prepare("
                                        UPDATE posts 
                                        SET status = 'failed', last_attempt_at = CURRENT_TIMESTAMP
                                        WHERE id = :sister_id
                                    ");
                                    $stmtRollbackSister->execute(['sister_id' => $sisterId]);

                                    $pdo->prepare('
                                        INSERT INTO post_logs (post_id, http_status_code, response_body, success)
                                        VALUES (:post_id, 500, :response, 0)
                                    ')->execute([
                                        'post_id' => $sisterId,
                                        'response' => json_encode([
                                            'provider'           => $sisterPlat,
                                            'operation'          => 'batch_rollback',
                                            'http_status'        => 500,
                                            'safe_error_message' => "Multi-platform batch rolled back because {$platform} post failed permanently: {$cleanErrorMsg}",
                                            'timestamp'          => date('Y-m-d H:i:s')
                                        ], JSON_UNESCAPED_SLASHES)
                                    ]);
                                }
                            }

                            // Roll back matching blog post in tbl_blog if present
                            try {
                                $blogDbPath = __DIR__ . '/../../visionartinfotech/03082026/dashboard/db/blog_connection.php';
                                if (file_exists($blogDbPath)) {
                                    $blogPdo = require $blogDbPath;
                                    if ($blogPdo instanceof PDO) {
                                        $postTitle = $post['title'] ?? '';
                                        if (!empty($postTitle) || !empty($schedAt)) {
                                            $stmtBlogRollback = $blogPdo->prepare("
                                                DELETE FROM tbl_blog 
                                                WHERE (title IS NOT NULL AND title != '' AND title = :title)
                                                   OR (scheduled_at IS NOT NULL AND ABS(TIMESTAMPDIFF(SECOND, scheduled_at, :sched_at)) <= 300)
                                            ");
                                            $stmtBlogRollback->execute([
                                                'title'    => $postTitle,
                                                'sched_at' => $schedAt ?: date('Y-m-d H:i:s')
                                            ]);
                                            log_message('info', "Batch Rollback: Deleted sister blog post from tbl_blog matching title '{$postTitle}'.");
                                        }
                                    }
                                }
                            } catch (Throwable $blogRbEx) {
                                log_message('warning', "Batch Rollback Blog Warning: Could not rollback tbl_blog post: " . $blogRbEx->getMessage());
                            }
                        }
                    }
                } else {
                    log_message('warning', "Queue Worker: Post ID {$postId} was deleted externally during processing. Skipping DB failure updates.");
                }

                $pdo->commit();
            } catch (Exception $dbEx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                log_message('error', "Queue Worker: DB update failed for failed post ID {$postId}", ['error' => $dbEx->getMessage()]);
            }

            // Introduce a brief 2-second sleep/delay between processing posts to publish them sequentially one by one
            sleep(2);
        }
    }

    // Run automated 5-minute storage cleanup for local uploads
    try {
        require_once __DIR__ . '/../storage/StorageService.php';
        StorageService::cleanOrphanUploads($pdo);
    } catch (Exception $cleanEx) {
        log_message('warning', 'Queue Worker: Automated 5-minute media cleanup warning', ['error' => $cleanEx->getMessage()]);
    }

    $duration = round(microtime(true) - $startTime, 4);
    log_message('info', 'Queue Worker: Execution completed.', [
        'processed_posts_count' => $processedCount,
        'execution_time_seconds' => $duration
    ]);

    if (!$isCli) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'processed_posts_count' => $processedCount,
            'execution_time' => $duration
        ]);
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $duration = round(microtime(true) - $startTime, 4);
    log_message('error', 'Queue Worker: Execution failed.', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
        'execution_time_seconds' => $duration
    ]);

    if (!$isCli) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage(),
            'execution_time' => $duration
        ]);
    }
}

function verifyAndReconnectDb(&$pdo, &$dashPdo, $client_id)
{
    // 1. Verify Hub PDO
    try {
        if ($pdo instanceof PDO) {
            $pdo->query('SELECT 1');
        } else {
            throw new Exception('PDO is invalid or null');
        }
    } catch (Exception $e) {
        log_message('info', 'Queue Worker: Reconnecting Hub database due to timeout: ' . $e->getMessage());
        $GLOBALS['hub_pdo'] = null;  // Clear cached connection
        $pdo = require __DIR__ . '/../db/connection.php';
    }

    return $pdo;
}
