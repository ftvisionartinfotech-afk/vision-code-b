<?php
/**
 * Log Cleanup Utility.
 * Prunes log entries older than 24 hours from both the hub and dashboard log files.
 * Can be run via command line or included in the scheduler.
 */

date_default_timezone_set('Asia/Kolkata');

function pruneLogFile($filePath) {
    if (!file_exists($filePath) || !is_writable($filePath)) {
        return;
    }

    $lines = file($filePath);
    if ($lines === false) {
        return;
    }

    $oneDayAgo = time() - 86400; // 24 hours in seconds
    $newLines = [];
    $prunedCount = 0;

    foreach ($lines as $line) {
        // Match timestamp [YYYY-MM-DD HH:MM:SS] at the start of the line
        if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/', $line, $matches)) {
            $logTime = strtotime($matches[1]);
            if ($logTime && $logTime < $oneDayAgo) {
                $prunedCount++;
                continue; // Skip lines older than 1 day
            }
        }
        $newLines[] = $line;
    }

    if ($prunedCount > 0) {
        file_put_contents($filePath, implode('', $newLines), LOCK_EX);
    }
}

// Prune Hub app log
$hubLog = __DIR__ . '/../logs/app.log';
pruneLogFile($hubLog);

// Prune Dashboard app log
$dashboardLog = __DIR__ . '/../../dashboard/logs/app.log';
pruneLogFile($dashboardLog);

if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'Logs pruned successfully.']);
}
