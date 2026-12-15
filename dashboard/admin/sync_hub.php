<?php
/**
 * Central Sync Engine for Dashboard Plugins (Visionart & BM Shipping).
 * Can be executed:
 * 1. Via CLI (Cron Job once a day): php sync_hub.php
 * 2. Via Web Request: GET /dashboard/admin/sync_hub.php?cron_secret=YOUR_CRON_SECRET
 * 3. Via Admin/Client Session: "Refresh Data" button trigger
 */

@set_time_limit(0);
@ini_set('max_execution_time', '0');

require_once __DIR__ . '/../config/config.php';
$pdo = require __DIR__ . '/../db/connection.php';
require_once __DIR__ . '/../includes/hub_client.php';

// Authorization Check
$isCli = (PHP_SAPI === 'cli');
$cronSecret = $_GET['cron_secret'] ?? $_POST['cron_secret'] ?? '';
$isCronAuthed = (!empty($cronSecret) && defined('CRON_SECRET') && hash_equals(CRON_SECRET, $cronSecret));

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}

$isSessionAuthed = !empty($_SESSION['user_id']) || !empty($_SESSION['hub_session_key']);

if (!$isCli && !$isCronAuthed && !$isSessionAuthed) {
    header('Content-Type: application/json', true, 401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized sync request.']);
    exit();
}

/**
 * Ensures table schema has required columns.
 */
function ensurePluginDbTables(PDO $pdo) {
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `posts_cache` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `hub_post_id` VARCHAR(100) NULL DEFAULT NULL,
              `client_id` INT NOT NULL,
              `content` LONGTEXT NOT NULL,
              `title` VARCHAR(255) NULL DEFAULT NULL,
              `status` VARCHAR(50) NOT NULL DEFAULT 'draft',
              `platform` VARCHAR(50) NOT NULL,
              `media_path` TEXT DEFAULT NULL,
              `scheduled_at` DATETIME NULL DEFAULT NULL,
              `published_at` DATETIME NULL DEFAULT NULL,
              `external_post_id` VARCHAR(255) NULL DEFAULT NULL,
              `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
              `retry_count` INT NOT NULL DEFAULT 0,
              `last_attempt_at` DATETIME NULL DEFAULT NULL,
              `views_count` INT NOT NULL DEFAULT 0,
              `likes_count` INT NOT NULL DEFAULT 0,
              `comments_count` INT NOT NULL DEFAULT 0,
              `shares_count` INT NOT NULL DEFAULT 0,
              `impressions_count` INT NOT NULL DEFAULT 0,
              `reach_count` INT NOT NULL DEFAULT 0,
              `clicks_count` INT NOT NULL DEFAULT 0,
              `engagement_count` INT NOT NULL DEFAULT 0,
              `is_blog` TINYINT(1) NOT NULL DEFAULT 0,
              `blog_id` INT NULL DEFAULT NULL,
              `slug` VARCHAR(255) NULL DEFAULT NULL,
              `metrics_json` TEXT DEFAULT NULL,
              KEY `idx_client_platform` (`client_id`, `platform`),
              KEY `idx_status` (`status`),
              UNIQUE KEY `idx_client_plat_ext` (`client_id`, `platform`, `external_post_id`),
              KEY `idx_hub_post` (`hub_post_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `analytics_cache` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `client_id` INT NOT NULL,
              `platform` VARCHAR(50) NOT NULL,
              `metric_name` VARCHAR(100) NOT NULL,
              `metric_value` LONGTEXT NOT NULL,
              `period` VARCHAR(50) DEFAULT 'lifetime',
              `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              UNIQUE KEY `idx_client_plat_metric` (`client_id`, `platform`, `metric_name`, `period`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Schema upgrade for existing installations: ensure hub_post_id is VARCHAR(100)
        @$pdo->exec("ALTER TABLE posts_cache MODIFY COLUMN `hub_post_id` VARCHAR(100) NULL DEFAULT NULL");

        // Drop legacy unique constraint on hub_post_id if present (so string IDs & duplicates don't fail)
        try {
            $idxStmt = $pdo->query("SHOW INDEX FROM posts_cache WHERE Key_name = 'idx_hub_post' AND Non_unique = 0");
            if ($idxStmt && $idxStmt->fetch()) {
                @$pdo->exec("ALTER TABLE posts_cache DROP INDEX `idx_hub_post`");
                @$pdo->exec("ALTER TABLE posts_cache ADD INDEX `idx_hub_post` (`hub_post_id`)");
            }
        } catch (Throwable $idxEx) {
            // Ignore
        }

        // Safely add missing columns if upgrading existing table
        $columns = [
            'title'             => "VARCHAR(255) NULL DEFAULT NULL",
            'is_blog'           => "TINYINT(1) NOT NULL DEFAULT 0",
            'blog_id'           => "INT NULL DEFAULT NULL",
            'slug'              => "VARCHAR(255) NULL DEFAULT NULL",
            'metrics_json'      => "TEXT DEFAULT NULL",
            'media_path'        => "TEXT DEFAULT NULL",
            'views_count'       => "INT NOT NULL DEFAULT 0",
            'likes_count'       => "INT NOT NULL DEFAULT 0",
            'comments_count'    => "INT NOT NULL DEFAULT 0",
            'shares_count'      => "INT NOT NULL DEFAULT 0",
            'impressions_count' => "INT NOT NULL DEFAULT 0",
            'reach_count'       => "INT NOT NULL DEFAULT 0",
            'clicks_count'      => "INT NOT NULL DEFAULT 0",
            'engagement_count'  => "INT NOT NULL DEFAULT 0"
        ];
        
        $existingStmt = $pdo->query("SHOW COLUMNS FROM posts_cache");
        $existingCols = $existingStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        foreach ($columns as $col => $type) {
            if (!in_array($col, $existingCols, true)) {
                @$pdo->exec("ALTER TABLE posts_cache ADD COLUMN `{$col}` {$type}");
            }
        }
    } catch (Exception $e) {
        error_log("[sync_hub] DB migration error: " . $e->getMessage());
    }
}

ensurePluginDbTables($pdo);

$targetClientId = (isset($targetClientId) && (int)$targetClientId > 0) 
    ? (int)$targetClientId 
    : (isset($_GET['client_id']) ? (int)$_GET['client_id'] : ($_SESSION['client_id'] ?? 0));

if ($targetClientId <= 0 && !$isCli) {
    // If no specific client ID passed, try fetching client list from Hub
    $hubClients = hubListClients();
    if (!empty($hubClients['success']) && is_array($hubClients['clients'])) {
        $clientIds = array_column($hubClients['clients'], 'id');
    } else {
        $clientIds = [1];
    }
} elseif ($targetClientId > 0) {
    $clientIds = [$targetClientId];
} else {
    $clientIds = [1];
}

$syncSummary = [
    'success'      => true,
    'synced_at'    => date('Y-m-d H:i:s'),
    'clients'      => [],
    'total_posts'  => 0,
    'total_blogs'  => 0,
];

$upsertPostStmt = $pdo->prepare("
    INSERT INTO posts_cache (
        hub_post_id, client_id, content, title, status, platform, media_path,
        scheduled_at, published_at, external_post_id, created_at,
        views_count, likes_count, comments_count, shares_count, impressions_count,
        reach_count, clicks_count, engagement_count, is_blog, blog_id, slug, metrics_json
    ) VALUES (
        :hub_post_id, :client_id, :content, :title, :status, :platform, :media_path,
        :scheduled_at, :published_at, :external_post_id, :created_at,
        :views_count, :likes_count, :comments_count, :shares_count, :impressions_count,
        :reach_count, :clicks_count, :engagement_count, :is_blog, :blog_id, :slug, :metrics_json
    )
    ON DUPLICATE KEY UPDATE
        content           = VALUES(content),
        title             = VALUES(title),
        status            = VALUES(status),
        media_path        = VALUES(media_path),
        scheduled_at      = VALUES(scheduled_at),
        published_at      = VALUES(published_at),
        views_count       = VALUES(views_count),
        likes_count       = VALUES(likes_count),
        comments_count    = VALUES(comments_count),
        shares_count      = VALUES(shares_count),
        impressions_count = VALUES(impressions_count),
        reach_count       = VALUES(reach_count),
        clicks_count      = VALUES(clicks_count),
        engagement_count  = VALUES(engagement_count),
        is_blog           = VALUES(is_blog),
        blog_id           = VALUES(blog_id),
        slug              = VALUES(slug),
        metrics_json      = VALUES(metrics_json)
");

$upsertMetricStmt = $pdo->prepare("
    INSERT INTO analytics_cache (client_id, platform, metric_name, metric_value, period, updated_at)
    VALUES (:client_id, :platform, :metric_name, :metric_value, :period, NOW())
    ON DUPLICATE KEY UPDATE
        metric_value = VALUES(metric_value),
        updated_at   = NOW()
");

foreach ($clientIds as $cid) {
    $cid = (int)$cid;
    if ($cid <= 0) continue;

    $cSummary = ['client_id' => $cid, 'posts_synced' => 0, 'blogs_synced' => 0];

    // 1. Fetch live platform posts from Hub
    try {
        $hubRes = hubGetPlatformPosts($cid, 500, true);
        $syncedExtIds = [];
        $syncedHubIds = [];
        if (!empty($hubRes['success']) && is_array($hubRes['posts'])) {
            foreach ($hubRes['posts'] as $p) {
                $plat = strtolower(trim($p['platform'] ?? 'facebook'));
                $extId = (string)($p['external_post_id'] ?? '');
                $rawId = (string)($p['id'] ?? ($p['hub_post_id'] ?? ''));

                if (empty($extId) && empty($rawId)) continue;

                $hubPId = $rawId !== '' ? $rawId : null;

                $content = $p['content'] ?? ($p['message'] ?? '');
                $title = $p['title'] ?? '';
                $status = strtolower($p['status'] ?? 'published');

                // Media URL (Cloudflare CDN / Meta URL / YouTube thumbnail)
                $mediaPath = $p['media_path'] ?? ($p['picture'] ?? '');

                $pubAt = !empty($p['published_at']) ? date('Y-m-d H:i:s', strtotime($p['published_at'])) : null;
                $schedAt = !empty($p['scheduled_at']) ? date('Y-m-d H:i:s', strtotime($p['scheduled_at'])) : null;
                $createAt = !empty($p['created_at']) ? date('Y-m-d H:i:s', strtotime($p['created_at'])) : date('Y-m-d H:i:s');

                $metrics = is_array($p['metrics'] ?? null) ? $p['metrics'] : [];
                $views = (int)($p['views_count'] ?? $metrics['views'] ?? $metrics['view_count'] ?? $metrics['impressions'] ?? 0);
                $likes = (int)($p['likes_count'] ?? $metrics['likes'] ?? $metrics['like_count'] ?? 0);
                $comments = (int)($p['comments_count'] ?? $metrics['comments'] ?? $metrics['comment_count'] ?? 0);
                $shares = (int)($metrics['shares'] ?? 0);
                $impressions = (int)($metrics['impressions'] ?? $views);
                $reach = (int)($metrics['reach'] ?? $impressions);
                $clicks = (int)($metrics['clicks'] ?? 0);
                $engagement = (int)($metrics['engagement'] ?? ($likes + $comments + $shares));

                $metricsJson = !empty($metrics) ? json_encode($metrics) : null;

                try {
                    $upsertPostStmt->execute([
                        'hub_post_id'       => $hubPId,
                        'client_id'         => $cid,
                        'content'           => $content,
                        'title'             => $title,
                        'status'            => $status,
                        'platform'          => $plat,
                        'media_path'        => $mediaPath,
                        'scheduled_at'      => $schedAt,
                        'published_at'      => $pubAt,
                        'external_post_id'  => $extId ?: null,
                        'created_at'        => $createAt,
                        'views_count'       => $views,
                        'likes_count'       => $likes,
                        'comments_count'    => $comments,
                        'shares_count'      => $shares,
                        'impressions_count' => $impressions,
                        'reach_count'       => $reach,
                        'clicks_count'      => $clicks,
                        'engagement_count'  => $engagement,
                        'is_blog'           => 0,
                        'blog_id'           => null,
                        'slug'              => null,
                        'metrics_json'      => $metricsJson
                    ]);

                    if ($extId !== '') {
                        $syncedExtIds[] = $extId;
                    }
                    if ($hubPId !== null) {
                        $syncedHubIds[] = $hubPId;
                    }

                    $cSummary['posts_synced']++;
                    $syncSummary['total_posts']++;
                } catch (Throwable $itemEx) {
                    error_log("[sync_hub] Failed inserting post item: " . $itemEx->getMessage());
                }
            }

            // Safe cleanup: delete only social posts no longer in the active sync batch
            if (!empty($syncedExtIds) || !empty($syncedHubIds)) {
                try {
                    $allValidExt = array_values(array_unique(array_filter($syncedExtIds)));
                    $allValidHub = array_values(array_unique(array_filter($syncedHubIds)));
                    $whereOr = [];
                    $binds = [$cid];

                    if (!empty($allValidExt)) {
                        $inExt = implode(',', array_fill(0, count($allValidExt), '?'));
                        $whereOr[] = "external_post_id NOT IN ($inExt)";
                        $binds = array_merge($binds, $allValidExt);
                    }
                    if (!empty($allValidHub)) {
                        $inHub = implode(',', array_fill(0, count($allValidHub), '?'));
                        $whereOr[] = "hub_post_id NOT IN ($inHub)";
                        $binds = array_merge($binds, $allValidHub);
                    }

                    if (!empty($whereOr)) {
                        $delSql = "DELETE FROM posts_cache WHERE client_id = ? AND is_blog = 0 AND (" . implode(' AND ', $whereOr) . ")";
                        $delStmt = $pdo->prepare($delSql);
                        $delStmt->execute($binds);
                    }
                } catch (Throwable $cleanEx) {
                    // Non-blocking
                }
            }
        }
    } catch (Exception $exHub) {
        error_log("[sync_hub] Failed fetching Hub posts for client {$cid}: " . $exHub->getMessage());
    }

    // 2. Fetch local blog posts from tbl_blog (Universal extraction for category and category-less DBs)
    try {
        $blogPdo = getBlogPdoConnection();
        if ($blogPdo instanceof PDO) {
            $stmtB = $blogPdo->query("SELECT * FROM tbl_blog ORDER BY id DESC");
            $blogRows = $stmtB->fetchAll() ?: [];

            foreach ($blogRows as $blog) {
                $blogId = (int)($blog['id'] ?? 0);
                if ($blogId <= 0) continue;

                $rawStatus = strtolower(trim((string)($blog['status'] ?? '1')));
                $status = ($rawStatus === '1' || $rawStatus === 'published' || $rawStatus === 'active') ? 'published' : 'scheduled';

                $rawDate = !empty($blog['date']) && $blog['date'] !== '0000-00-00' ? (string)$blog['date'] : (!empty($blog['created_at']) ? (string)$blog['created_at'] : null);
                $dateTs = $rawDate ? strtotime($rawDate) : time();
                $createdAt = date('Y-m-d H:i:s', ($dateTs !== false && $dateTs > 0) ? $dateTs : time());

                $scheduledAt = (!empty($blog['scheduled_at']) && $blog['scheduled_at'] !== '0000-00-00 00:00:00') ? date('Y-m-d H:i:s', strtotime($blog['scheduled_at'])) : null;
                $publishedAt = ($status === 'published') ? ($scheduledAt ?: $createdAt) : null;

                // Robust multi-field content extraction (des_1, des_2, description, content, details, body)
                $contentParts = [];
                foreach (['des_1', 'des_2', 'description', 'content', 'details', 'body', 'short_description'] as $field) {
                    if (!empty($blog[$field])) {
                        $cleanField = trim(strip_tags((string)$blog[$field]));
                        if (!empty($cleanField)) {
                            $contentParts[] = $cleanField;
                        }
                    }
                }
                $fullContent = !empty($contentParts) ? implode("\n\n", array_unique($contentParts)) : ($blog['title'] ?? ($blog['name'] ?? 'Untitled Blog Post'));

                // Robust multi-field image extraction (image1, image, thumbnail, photo, featured_image)
                $rawImg = '';
                foreach (['image1', 'image', 'thumbnail', 'photo', 'featured_image', 'feature_image', 'img', 'banner'] as $imgField) {
                    if (!empty($blog[$imgField])) {
                        $rawImg = (string)$blog[$imgField];
                        break;
                    }
                }

                $mediaPath = '';
                if (!empty($rawImg)) {
                    if (preg_match('/^(https?:)?\/\//i', $rawImg)) {
                        $mediaPath = $rawImg;
                    } else {
                        $imgName = ltrim($rawImg, '/\\');
                        if (strpos($imgName, 'upload/blog/') !== false) {
                            $imgName = substr($imgName, strpos($imgName, 'upload/blog/') + strlen('upload/blog/'));
                        } elseif (strpos($imgName, 'upload/') !== false) {
                            $imgName = substr($imgName, strpos($imgName, 'upload/') + strlen('upload/'));
                        } else {
                            $imgName = basename($imgName);
                        }
                        $mediaPath = DASHBOARD_BASE_URL . '/../upload/blog/' . ltrim($imgName, '/\\');
                    }
                }

                $upsertPostStmt->execute([
                    'hub_post_id'       => 'blog_' . $blogId,
                    'client_id'         => $cid,
                    'content'           => $fullContent,
                    'title'             => $blog['title'] ?? ($blog['name'] ?? ''),
                    'status'            => $status,
                    'platform'          => 'website_blog',
                    'media_path'        => $mediaPath,
                    'scheduled_at'      => $scheduledAt,
                    'published_at'      => $publishedAt,
                    'external_post_id'  => (string)$blogId,
                    'created_at'        => $createdAt,
                    'views_count'       => 0,
                    'likes_count'       => 0,
                    'comments_count'    => 0,
                    'shares_count'      => 0,
                    'impressions_count' => 0,
                    'reach_count'       => 0,
                    'clicks_count'      => 0,
                    'engagement_count'  => 0,
                    'is_blog'           => 1,
                    'blog_id'           => $blogId,
                    'slug'              => $blog['slug'] ?? '',
                    'metrics_json'      => null
                ]);

                $cSummary['blogs_synced']++;
                $syncSummary['total_blogs']++;
            }
        }
    } catch (Exception $exBlog) {
        error_log("[sync_hub] Failed fetching blog posts for client {$cid}: " . $exBlog->getMessage());
    }

    // 3. Aggregate metrics into analytics_cache table
    try {
        $stmtAgg = $pdo->prepare("
            SELECT 
                COUNT(*) as total_posts,
                SUM(IF(status = 'published', 1, 0)) as published_posts,
                SUM(IF(status = 'scheduled', 1, 0)) as scheduled_posts,
                SUM(views_count) as total_views,
                SUM(likes_count) as total_likes,
                SUM(comments_count) as total_comments,
                SUM(shares_count) as total_shares,
                SUM(impressions_count) as total_impressions,
                SUM(reach_count) as total_reach,
                SUM(engagement_count) as total_engagement
            FROM posts_cache
            WHERE client_id = :cid
        ");
        $stmtAgg->execute(['cid' => $cid]);
        $agg = $stmtAgg->fetch() ?: [];

        foreach ($agg as $metricName => $val) {
            $upsertMetricStmt->execute([
                'client_id'    => $cid,
                'platform'     => 'overall',
                'metric_name'  => $metricName,
                'metric_value' => (string)($val ?? 0),
                'period'       => 'lifetime'
            ]);
        }

        // Store connected platforms count
        $connRes = hubGetConnectionsStatus($cid);
        $connCount = 0;
        if (!empty($connRes['success']) && is_array($connRes['connections'])) {
            $activePlats = [];
            foreach ($connRes['connections'] as $cn) {
                if (($cn['status'] ?? '') === 'connected') {
                    $activePlats[] = $cn['platform'];
                }
            }
            $connCount = count(array_unique($activePlats));
        }

        $upsertMetricStmt->execute([
            'client_id'    => $cid,
            'platform'     => 'overall',
            'metric_name'  => 'connections_count',
            'metric_value' => (string)$connCount,
            'period'       => 'lifetime'
        ]);

        $upsertMetricStmt->execute([
            'client_id'    => $cid,
            'platform'     => 'overall',
            'metric_name'  => 'last_synced_at',
            'metric_value' => date('Y-m-d H:i:s'),
            'period'       => 'lifetime'
        ]);

    } catch (Exception $exMetric) {
        error_log("[sync_hub] Failed saving metrics for client {$cid}: " . $exMetric->getMessage());
    }

    $syncSummary['clients'][] = $cSummary;
}

if ($isCli) {
    echo sprintf("[%s] Sync completed. Posts: %d, Blogs: %d\n", date('Y-m-d H:i:s'), $syncSummary['total_posts'], $syncSummary['total_blogs']);
    exit(0);
}

header('Content-Type: application/json');
echo json_encode($syncSummary);
exit();
