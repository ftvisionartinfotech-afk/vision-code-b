<?php
/**
 * Dashboard PDO Database Connection.
 * Decoupled from the Hub database connection.
 */

require_once __DIR__ . '/../config/config.php';

if (isset($GLOBALS['dashboard_pdo']) && $GLOBALS['dashboard_pdo'] instanceof PDO) {
    try {
        @$GLOBALS['dashboard_pdo']->query('SELECT 1');
        return $GLOBALS['dashboard_pdo'];
    } catch (PDOException $e) {
        unset($GLOBALS['dashboard_pdo']);
    }
}

try {
    $dsn = sprintf(
        "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
        DASHBOARD_DB_HOST,
        DASHBOARD_DB_PORT,
        DASHBOARD_DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DASHBOARD_DB_USER, DASHBOARD_DB_PASS, $options);
    try {
        $pdo->exec("SET time_zone = '+05:30'");
    } catch (Exception $tzEx) {
        // Gracefully ignore if database doesn't support setting timezone
    }
    $GLOBALS['dashboard_pdo'] = $pdo;

    // Lazy Cron: Sync website_blog posts_cache status to 'published' when their
    // scheduled time has passed. Runs once per 5 minutes per process (session-throttled).
    if (empty($_SESSION['_blog_cache_synced']) || (time() - $_SESSION['_blog_cache_synced']) > 300) {
        try {
            $nowStr = date('Y-m-d H:i:s');
            $stmtSync = $pdo->prepare("
                UPDATE posts_cache
                SET status = 'published', published_at = :now1
                WHERE platform = 'website_blog'
                  AND status = 'scheduled'
                  AND scheduled_at IS NOT NULL
                  AND scheduled_at <= :now2
            ");
            $stmtSync->execute(['now1' => $nowStr, 'now2' => $nowStr]);
            $_SESSION['_blog_cache_synced'] = time();
        } catch (Exception $_syncEx) {
            // Silently ignore - non-critical background sync
        }
    }

    return $pdo;
} catch (PDOException $e) {
    error_log("[Dashboard DB Error] " . $e->getMessage());

    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if ($isAjax && !headers_sent()) {
        header('Content-Type: application/json', true, 500);
        echo json_encode([
            'success' => false,
            'error'   => 'Database service unavailable. Please try again later.'
        ]);
        exit();
    } else {
        throw new PDOException('Database connection failure', (int)$e->getCode());
    }
}
