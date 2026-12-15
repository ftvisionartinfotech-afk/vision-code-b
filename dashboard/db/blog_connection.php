<?php
/** Blog PDO Database Connection (Localhost DB). */
require_once __DIR__ . '/../config/config.php';

if (isset($GLOBALS['blog_pdo']) && $GLOBALS['blog_pdo'] instanceof PDO) {
    try {
        @$GLOBALS['blog_pdo']->query('SELECT 1');
        return $GLOBALS['blog_pdo'];
    } catch (PDOException $e) {
        unset($GLOBALS['blog_pdo']);
    }
}

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        BLOG_DB_HOST,
        BLOG_DB_PORT,
        BLOG_DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, BLOG_DB_USER, BLOG_DB_PASS, $options);
    try {
        $pdo->exec("SET time_zone = '+05:30'");
    } catch (Exception $tzEx) {
        // Gracefully ignore if database doesn't support setting timezone
    }

    // Auto-activate scheduled blog posts whose release time has arrived.
    // Uses exact scheduled_at datetime when available, falls back to date for legacy posts.
    try {
        $nowStr = date('Y-m-d H:i:s');
        $todayStr = date('Y-m-d');
        $stmtActive = $pdo->prepare("
            UPDATE tbl_blog
            SET status = '1'
            WHERE status = '0'
              AND (
                (scheduled_at IS NOT NULL AND scheduled_at <= :now)
                OR
                (scheduled_at IS NULL AND `date` <= :today)
              )
        ");
        $stmtActive->execute(['now' => $nowStr, 'today' => $todayStr]);
    } catch (Exception $updateEx) {
        // Gracefully ignore if table doesn't exist or column not yet added
    }

    $GLOBALS['blog_pdo'] = $pdo;

    return $pdo;
} catch (PDOException $e) {
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
        (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if ($isAjax && !headers_sent()) {
        header('Content-Type: application/json', true, 500);
        echo json_encode([
            'success' => false,
            'error' => 'Blog database connection failure',
            'details' => $e->getMessage()
        ]);
        exit();
    } else {
        throw new PDOException($e->getMessage(), (int) $e->getCode());
    }
}
