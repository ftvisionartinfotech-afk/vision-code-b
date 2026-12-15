<?php
/**
 * Post Scheduler Job.
 * Scans for posts scheduled for release and queues them.
 * Runs via CLI or HTTP trigger secured with a token.
 */

// Allow long execution time and continue running even if HTTP client aborts/disconnects
ignore_user_abort(true);
set_time_limit(0);

// Track execution duration
$startTime = microtime(true);

// Non-blocking file-lock check to prevent concurrent runs
$lockFile = __DIR__ . '/scheduler.lock';
$lockHandle = fopen($lockFile, 'c');
if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    log_message('info', "Scheduler: Another instance is already running. Exiting.");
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
require_once __DIR__ . '/../utils/logger.php';

// 1. Endpoint Security
$isCli = (PHP_SAPI === 'cli');
$passedToken = $_SERVER['HTTP_X_CRON_SECRET'] ?? ($_GET['token'] ?? ($_POST['token'] ?? ''));

if (!$isCli && (empty($passedToken) || !hash_equals(CRON_SECRET, (string)$passedToken))) {
    http_response_code(403);
    log_message('warning', "Scheduler: Unauthorized execution attempt blocked from IP " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    echo json_encode(['success' => false, 'error' => 'Unauthorized: Invalid or missing X-Cron-Secret header.']);
    exit();
}

log_message('info', "Scheduler: Started execution.");

try {
    // 2. Self-Healing Stuck Post Recovery
    // Check for posts stuck in 'processing' or 'publishing' for more than 10 minutes.
    // IMPORTANT: Only recover posts with retry_count > 0 (previously attempted by queue_worker).
    // Fresh immediate API publishes (retry_count = 0) must not be recovered here — they are
    // in-flight direct calls from posts.php POST path and could take several minutes for
    // Facebook/Instagram media uploads. Recovering them too early causes double-posting.
    $stmtRecover = $pdo->prepare("
        SELECT id, status, retry_count FROM posts 
        WHERE status IN ('processing', 'publishing') 
          AND last_attempt_at IS NOT NULL 
          AND last_attempt_at <= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
          AND retry_count > 0
    ");
    $stmtRecover->execute();
    $stuckPosts = $stmtRecover->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($stuckPosts)) {
        foreach ($stuckPosts as $stuck) {
            $stuckId = $stuck['id'];
            $stuckStatus = $stuck['status'];
            $newRetry = (int)$stuck['retry_count'] + 1;

            if ($newRetry <= MAX_RETRIES) {
                // Reset back to 'scheduled' to retry in 1 minute
                $newScheduledTime = date('Y-m-d H:i:s', time() + 60);
                $stmtReset = $pdo->prepare("
                    UPDATE posts 
                    SET status = 'scheduled', retry_count = :retry, last_attempt_at = NOW(), scheduled_at = :sched_at
                    WHERE id = :id
                ");
                $stmtReset->execute([
                    'retry'    => $newRetry,
                    'sched_at' => $newScheduledTime,
                    'id'       => $stuckId
                ]);

                log_message('warning', "Scheduler Recovery: Post ID {$stuckId} was stuck in '{$stuckStatus}' status. Resetting to 'scheduled' (Retry #{$newRetry} at {$newScheduledTime})");
            } else {
                // Exceeded max retries, delete instead of marking failed
                $stmtFail = $pdo->prepare("
                    DELETE FROM posts WHERE id = :id
                ");
                $stmtFail->execute(['id' => $stuckId]);

                log_message('error', "Scheduler Recovery: Post ID {$stuckId} was stuck in '{$stuckStatus}' and exceeded MAX_RETRIES. Deleting failed post.");
            }
        }
    }

    // 3. Identify and Lock posts due for release using SELECT ... FOR UPDATE
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id FROM posts 
        WHERE status = 'scheduled' AND scheduled_at <= NOW() 
        FOR UPDATE
    ");
    $stmt->execute();
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($posts)) {
        $pdo->commit();
        $duration = round(microtime(true) - $startTime, 4);
        log_message('info', "Scheduler: No scheduled posts due for release. Finished.", ['execution_time_seconds' => $duration]);
        if (!$isCli) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'queued_posts_count' => 0, 'execution_time' => $duration]);
        }
        exit();
    }

    $postIds = array_column($posts, 'id');
    
    // 4. Mark posts as 'processing' immediately inside transaction to lock them
    $placeholders = implode(',', array_fill(0, count($postIds), '?'));
    $stmtUpdateProcessing = $pdo->prepare("
        UPDATE posts 
        SET status = 'processing', last_attempt_at = NOW() 
        WHERE id IN ($placeholders)
    ");
    $stmtUpdateProcessing->execute($postIds);

    $pdo->commit();

    // 5. Update posts to 'queued' state
    $queuedCount = 0;
    
    $stmtUpdateQueued = $pdo->prepare("
        UPDATE posts 
        SET status = 'queued' 
        WHERE id = ?
    ");

    foreach ($postIds as $id) {
        $stmtUpdateQueued->execute([$id]);
        $queuedCount++;
    }

    // 6. Prune logs older than 24 hours
    try {
        require_once __DIR__ . '/clear_logs.php';
    } catch (Exception $logCleanEx) {
        log_message('warning', "Scheduler: Failed to clean up app logs", ['error' => $logCleanEx->getMessage()]);
    }

    // Run automated 5-minute storage cleanup for local uploads
    try {
        require_once __DIR__ . '/../storage/StorageService.php';
        StorageService::cleanOrphanUploads($pdo);
    } catch (Exception $cleanEx) {
        log_message('warning', 'Scheduler: Automated 5-minute media cleanup warning', ['error' => $cleanEx->getMessage()]);
    }

    $duration = round(microtime(true) - $startTime, 4);
    log_message('info', "Scheduler: Successfully queued {$queuedCount} posts.", [
        'execution_time_seconds' => $duration,
        'queued_ids'             => $postIds
    ]);

    if (!$isCli) {
        header('Content-Type: application/json');
        echo json_encode([
            'success'            => true,
            'queued_posts_count' => $queuedCount,
            'queued_ids'         => $postIds,
            'execution_time'     => $duration
        ]);
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $duration = round(microtime(true) - $startTime, 4);
    log_message('error', "Scheduler: Job execution failed.", [
        'error'                  => $e->getMessage(),
        'trace'                  => $e->getTraceAsString(),
        'execution_time_seconds' => $duration
    ]);
    
    if (!$isCli) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'success'        => false,
            'error'          => $e->getMessage(),
            'execution_time' => $duration
        ]);
    }
}
