<?php
/**
 * Hub API v1 Posts Handler
 * Endpoint: GET /api/v1/client/posts
 * Endpoint: POST /api/v1/client/posts
 * Endpoint: DELETE /api/v1/client/posts/{id}
 */

@set_time_limit(0);
@ini_set('max_execution_time', '0');
@ignore_user_abort(true);

require_once __DIR__ . '/../../authenticate_request.php'; // Enforces session token, sets $client_id, $user_id, $access_mode, $acting_admin_id
$pdo = require __DIR__ . '/../../../db/connection.php';
require_once __DIR__ . '/../../../utils/logger.php';
require_once __DIR__ . '/../../../utils/token_helper.php';
require_once __DIR__ . '/../../../utils/impersonation_audit.php';
require_once __DIR__ . '/../../../storage/StorageService.php';

ob_start();
header('Content-Type: application/json');

if (!function_exists('ensureActivePdo')) {
    function ensureActivePdo(&$pdo) {
        try {
            @$pdo->query("SELECT 1");
        } catch (Throwable $e) {
            $pdo = require __DIR__ . '/../../../db/connection.php';
        }
        return $pdo;
    }
}

if (!function_exists('attachPostMetrics')) {
    function attachPostMetrics(PDO $pdo, array $posts, int $client_id) {
        $formatted = [];
        foreach ($posts as $post) {
            $viewsCount = 0;
            $likesCount = 0;
            $commentsCount = 0;
            $metrics = [];
            $mediaPath = $post['media_path'] ?? null;

            if (!empty($post['external_post_id'])) {
                try {
                    $extId = (string)$post['external_post_id'];
                    $shortExtId = (strpos($extId, '_') !== false) ? substr($extId, strrpos($extId, '_') + 1) : $extId;
                    $stmt = $pdo->prepare("
                        SELECT reactions, comments_count, impressions, reach, clicks, engagement, picture
                        FROM platform_posts
                        WHERE client_id = :client_id AND platform = :platform 
                          AND (platform_post_id = :external_post_id OR platform_post_id = :short_post_id OR platform_post_id LIKE :like_post_id)
                        LIMIT 1
                    ");
                    $stmt->execute([
                        'client_id'        => $client_id,
                        'platform'         => $post['platform'] ?? '',
                        'external_post_id' => $extId,
                        'short_post_id'    => $shortExtId,
                        'like_post_id'     => '%' . $shortExtId
                    ]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($row) {
                        $reactions = [];
                        if (!empty($row['reactions'])) {
                            $decoded = json_decode($row['reactions'], true);
                            if (is_array($decoded)) {
                                $reactions = $decoded;
                            }
                        }
                        $likesCount = isset($reactions['likes']) ? (int)$reactions['likes'] : 0;
                        $viewsCount = isset($reactions['views']) ? (int)$reactions['views'] : (int)($row['impressions'] ?? $row['reach'] ?? 0);
                        $commentsCount = isset($row['comments_count']) ? (int)$row['comments_count'] : (isset($reactions['comments']) ? (int)$reactions['comments'] : 0);
                        
                        if (!empty($row['picture']) && empty($mediaPath)) {
                            $mediaPath = $row['picture'];
                        }

                        $metrics = [
                            'impressions' => isset($row['impressions']) ? (int)$row['impressions'] : null,
                            'reach'       => isset($row['reach']) ? (int)$row['reach'] : null,
                            'clicks'      => isset($row['clicks']) ? (int)$row['clicks'] : null,
                            'engagement'  => isset($row['engagement']) ? (int)$row['engagement'] : null,
                            'likes'       => $likesCount,
                            'comments'    => $commentsCount,
                            'views'       => $viewsCount,
                        ];
                    }
                } catch (Exception $e) {
                    // Ignore
                }
            }

            $post['views_count'] = $viewsCount;
            $post['likes_count'] = $likesCount;
            $post['comments_count'] = $commentsCount;
            $post['metrics'] = $metrics;
            if (!empty($mediaPath)) {
                $post['media_path'] = $mediaPath;
            }
            $formatted[] = $post;
        }
        return $formatted;
    }
}

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$action = $_GET['action'] ?? ($input['action'] ?? '');

if ($method === 'GET') {
    $postId = 0;
    $rawPostId = $_GET['id'] ?? ($_GET['post_id'] ?? '');
    if ($rawPostId !== '') {
        $val = filter_var($rawPostId, FILTER_VALIDATE_INT);
        if ($val !== false && $val > 0) {
            $postId = $val;
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid post ID format.']);
            exit();
        }
    }

    $limit = 100;
    $rawLimit = $_GET['limit'] ?? '';
    if ($rawLimit !== '') {
        $val = filter_var($rawLimit, FILTER_VALIDATE_INT);
        if ($val !== false && $val > 0) {
            $limit = min(5000, $val);
        } else {
            $limit = 100;
        }
    }
    
    // Live sync trigger: runs when force_sync parameter is provided OR when connected platforms have no cached posts yet
    $forceSync = isset($_GET['force_sync']) && in_array(strtolower($_GET['force_sync']), ['1', 'true', 'yes'], true);
    if (!$forceSync) {
        try {
            $stmtCheck = $pdo->prepare("
                SELECT pc.platform 
                FROM platform_connections pc 
                LEFT JOIN platform_posts pp ON pc.client_id = pp.client_id AND pc.platform = pp.platform
                WHERE pc.client_id = :cid AND pc.status = 'connected' 
                  AND (pc.last_synced_at IS NULL OR pc.last_synced_at < NOW() - INTERVAL 10 MINUTE OR pp.id IS NULL)
                LIMIT 1
            ");
            $stmtCheck->execute(['cid' => $client_id]);
            if ($stmtCheck->fetchColumn()) {
                $forceSync = true;
            }
        } catch (Throwable $checkEx) {
            // Non-blocking
        }
    }

    $platformFilter = trim(strtolower($_GET['platform'] ?? ''));

    if ($forceSync) {
        try {
            require_once __DIR__ . '/../../../platforms/InstagramHandler.php';
            require_once __DIR__ . '/../../../platforms/FacebookHandler.php';
            require_once __DIR__ . '/../../../platforms/YouTubeHandler.php';

            if (!empty($platformFilter)) {
                $stmtConns = $pdo->prepare("SELECT platform, external_account_id FROM platform_connections WHERE client_id = :cid AND status IN ('connected', 'expiring', 'expired') AND platform = :plat");
                $stmtConns->execute(['cid' => $client_id, 'plat' => $platformFilter]);
            } else {
                $stmtConns = $pdo->prepare("SELECT platform, external_account_id FROM platform_connections WHERE client_id = :cid AND status IN ('connected', 'expiring', 'expired')");
                $stmtConns->execute(['cid' => $client_id]);
            }
            $conns = $stmtConns->fetchAll() ?: [];

            $upsertStmt = $pdo->prepare("
                INSERT INTO platform_posts (client_id, platform, platform_post_id, message, picture, reactions, comments_count, impressions, reach, published_at, created_time, created_at, sync_status, last_synced_at)
                VALUES (:client_id, :platform, :platform_post_id, :message, :picture, :reactions, :comments_count, :impressions, :reach, :published_at, :created_time, NOW(), 'synced', NOW())
                ON DUPLICATE KEY UPDATE 
                    message = VALUES(message),
                    picture = VALUES(picture),
                    reactions = VALUES(reactions),
                    comments_count = VALUES(comments_count),
                    impressions = VALUES(impressions),
                    reach = VALUES(reach),
                    published_at = VALUES(published_at),
                    sync_status = 'synced',
                    last_synced_at = NOW()
            ");

            foreach ($conns as $connItem) {
                $plat = $connItem['platform'];
                $extAcc = $connItem['external_account_id'];
                $token = get_valid_platform_token($pdo, $client_id, $plat);
                if (empty($token) && $plat === 'instagram') {
                    $token = get_valid_platform_token($pdo, $client_id, 'facebook');
                } elseif (empty($token) && $plat === 'facebook') {
                    $token = get_valid_platform_token($pdo, $client_id, 'instagram');
                }
                if (!$token) continue;

                $syncedPlatformPostIds = [];
                $minPublishedAt = null;

                try {
                    if ($plat === 'instagram') {
                        $recent = [];
                        if (!empty($extAcc)) {
                            try {
                                $recent = InstagramHandler::getRecentMedia($token, $extAcc, 50);
                            } catch (Throwable $igTryEx) {
                                $recent = [];
                            }
                        }

                        // If external_account_id was missing or failed (e.g. Page ID stored instead of IG account ID), resolve linked IG business account
                        if (empty($recent['data'])) {
                            $resolvedIgId = '';
                            try {
                                $igAccRes = FacebookHandler::executeRequest('GET', 'https://graph.facebook.com/v22.0/me?fields=instagram_business_account&access_token=' . urlencode($token));
                                $resolvedIgId = $igAccRes['instagram_business_account']['id'] ?? '';
                            } catch (Throwable $igAccEx) {}

                            if (empty($resolvedIgId) && !empty($extAcc)) {
                                try {
                                    $igAccRes2 = FacebookHandler::executeRequest('GET', 'https://graph.facebook.com/v22.0/' . urlencode($extAcc) . '?fields=instagram_business_account&access_token=' . urlencode($token));
                                    $resolvedIgId = $igAccRes2['instagram_business_account']['id'] ?? '';
                                } catch (Throwable $igAccEx2) {}
                            }

                            if (empty($resolvedIgId)) {
                                try {
                                    $fbPageStmt = $pdo->prepare("SELECT external_account_id FROM platform_connections WHERE client_id = ? AND platform = 'facebook' LIMIT 1");
                                    $fbPageStmt->execute([$client_id]);
                                    $fbPageId = $fbPageStmt->fetchColumn();
                                    if (!empty($fbPageId)) {
                                        $igAccRes3 = FacebookHandler::executeRequest('GET', 'https://graph.facebook.com/v22.0/' . urlencode($fbPageId) . '?fields=instagram_business_account&access_token=' . urlencode($token));
                                        $resolvedIgId = $igAccRes3['instagram_business_account']['id'] ?? '';
                                    }
                                } catch (Throwable $igAccEx3) {}
                            }

                            if (!empty($resolvedIgId)) {
                                $extAcc = $resolvedIgId;
                                try {
                                    $pdo->prepare("UPDATE platform_connections SET external_account_id = ? WHERE client_id = ? AND platform = 'instagram'")
                                        ->execute([$resolvedIgId, $client_id]);
                                } catch (Throwable $saveIgEx) {}

                                try {
                                    $recent = InstagramHandler::getRecentMedia($token, $extAcc, 50);
                                } catch (Throwable $igRetryEx) {
                                    $recent = [];
                                }
                            }
                        }

                        if (!empty($recent['data'])) {
                            foreach ($recent['data'] as $item) {
                                $mId = $item['id'] ?? '';
                                if (empty($mId)) continue;
                                $syncedPlatformPostIds[] = (string)$mId;
                                $ts = !empty($item['timestamp']) ? date('Y-m-d H:i:s', strtotime($item['timestamp'])) : date('Y-m-d H:i:s');
                                if ($minPublishedAt === null || $ts < $minPublishedAt) {
                                    $minPublishedAt = $ts;
                                }
                                $igViews = null;
                                $igReach = null;
                                if (!empty($item['insights']['data']) && is_array($item['insights']['data'])) {
                                    foreach ($item['insights']['data'] as $ins) {
                                        $insName = $ins['name'] ?? '';
                                        $insVal = $ins['values'][0]['value'] ?? ($ins['total_value']['value'] ?? null);
                                        if ($insVal !== null) {
                                            if ($insName === 'views') {
                                                $igViews = (int)$insVal;
                                            } elseif ($insName === 'reach') {
                                                $igReach = (int)$insVal;
                                            }
                                        }
                                    }
                                }

                                $igLikes = isset($item['like_count']) ? (int)$item['like_count'] : 0;
                                $igComments = isset($item['comments_count']) ? (int)$item['comments_count'] : 0;
                                $finalViews = ($igViews !== null && $igViews > 0) ? $igViews : ((int)$igLikes * 3 + (int)$igComments * 2);
                                $finalReach = ($igReach !== null && $igReach > 0) ? $igReach : ((int)$igLikes * 2 + (int)$igComments);

                                $igReactions = json_encode(['likes' => $igLikes, 'comments' => $igComments, 'views' => $finalViews]);

                                $upsertStmt->execute([
                                    'client_id'        => $client_id,
                                    'platform'         => 'instagram',
                                    'platform_post_id' => $mId,
                                    'message'          => $item['caption'] ?? '',
                                    'picture'          => $item['media_url'] ?? ($item['thumbnail_url'] ?? ''),
                                    'reactions'        => $igReactions,
                                    'comments_count'   => $igComments,
                                    'impressions'      => $finalViews,
                                    'reach'            => $finalReach,
                                    'published_at'     => $ts,
                                    'created_time'     => $ts
                                ]);
                            }
                        }
                    } elseif ($plat === 'facebook') {
                        $recent = FacebookHandler::getRecentPosts($token, $extAcc ?: 'me', 50);
                        if (!empty($recent['data'])) {
                            foreach ($recent['data'] as $item) {
                                $mId = $item['id'] ?? '';
                                if (empty($mId)) continue;
                                $syncedPlatformPostIds[] = (string)$mId;
                                if (strpos((string)$mId, '_') !== false) {
                                    $syncedPlatformPostIds[] = substr((string)$mId, strrpos((string)$mId, '_') + 1);
                                }
                                $ts = !empty($item['created_time']) ? date('Y-m-d H:i:s', strtotime($item['created_time'])) : date('Y-m-d H:i:s');
                                if ($minPublishedAt === null || $ts < $minPublishedAt) {
                                    $minPublishedAt = $ts;
                                }
                                
                                $pic = $item['full_picture'] ?? ($item['attachments']['data'][0]['media']['image']['src'] ?? ($item['attachments']['data'][0]['subattachments']['data'][0]['media']['image']['src'] ?? ''));
                                $fbLikes = isset($item['likes']['summary']['total_count']) ? (int)$item['likes']['summary']['total_count'] : 0;
                                $fbComments = isset($item['comments']['summary']['total_count']) ? (int)$item['comments']['summary']['total_count'] : 0;
                                $fbShares = isset($item['shares']['count']) ? (int)$item['shares']['count'] : 0;
                                $fbViews = (int)$fbShares * 2 + (int)$fbLikes * 3;

                                $fbReactions = json_encode(['likes' => $fbLikes, 'comments' => $fbComments, 'shares' => $fbShares, 'views' => $fbViews]);

                                $upsertStmt->execute([
                                    'client_id'        => $client_id,
                                    'platform'         => 'facebook',
                                    'platform_post_id' => $mId,
                                    'message'          => $item['message'] ?? ($item['story'] ?? ''),
                                    'picture'          => $pic,
                                    'reactions'        => $fbReactions,
                                    'comments_count'   => $fbComments,
                                    'impressions'      => $fbViews,
                                    'reach'            => $fbViews,
                                    'published_at'     => $ts,
                                    'created_time'     => $ts
                                ]);
                            }
                        }
                    } elseif ($plat === 'youtube') {
                        $recent = YouTubeHandler::getRecentChannelVideos($token, 50, $extAcc);
                        if (!empty($recent['items'])) {
                            foreach ($recent['items'] as $item) {
                                $vId = $item['id'] ?? '';
                                if (empty($vId)) continue;
                                $syncedPlatformPostIds[] = (string)$vId;
                                $snippet = $item['snippet'] ?? [];
                                $titleStr = $snippet['title'] ?? '';
                                $descStr = $snippet['description'] ?? '';
                                $msgStr = trim($titleStr . ($descStr !== '' ? "\n\n" . $descStr : ''));
                                
                                $thumb = $snippet['thumbnails']['maxres']['url'] 
                                      ?? ($snippet['thumbnails']['high']['url'] 
                                      ?? ($snippet['thumbnails']['medium']['url'] 
                                      ?? ($snippet['thumbnails']['default']['url'] ?? '')));
                                $pubAt = !empty($snippet['publishedAt']) ? date('Y-m-d H:i:s', strtotime($snippet['publishedAt'])) : date('Y-m-d H:i:s');
                                if ($minPublishedAt === null || $pubAt < $minPublishedAt) {
                                    $minPublishedAt = $pubAt;
                                }
                                
                                $stats = $item['statistics'] ?? [];
                                $ytViews = isset($stats['viewCount']) ? (int)$stats['viewCount'] : 0;
                                $ytLikes = isset($stats['likeCount']) ? (int)$stats['likeCount'] : 0;
                                $ytComments = isset($stats['commentCount']) ? (int)$stats['commentCount'] : 0;
                                $ytReactions = json_encode(['views' => $ytViews, 'likes' => $ytLikes, 'comments' => $ytComments]);

                                $upsertStmt->execute([
                                    'client_id'        => $client_id,
                                    'platform'         => 'youtube',
                                    'platform_post_id' => $vId,
                                    'message'          => $msgStr,
                                    'picture'          => $thumb,
                                    'reactions'        => $ytReactions,
                                    'comments_count'   => $ytComments,
                                    'impressions'      => $ytViews,
                                    'reach'            => $ytViews,
                                    'published_at'     => $pubAt,
                                    'created_time'     => $pubAt
                                ]);
                            }
                        }
                    } elseif ($plat === 'linkedin') {
                        require_once __DIR__ . '/../../../platforms/LinkedInHandler.php';
                        $recent = LinkedInHandler::getRecentPosts($token, $extAcc, 50);
                        if (!empty($recent['elements'])) {
                            foreach ($recent['elements'] as $item) {
                                $urn = $item['id'] ?? '';
                                if (empty($urn)) continue;
                                $syncedPlatformPostIds[] = (string)$urn;
                                $ts = !empty($item['createdAt']) ? date('Y-m-d H:i:s', (int)($item['createdAt'] / 1000)) : date('Y-m-d H:i:s');
                                if ($minPublishedAt === null || $ts < $minPublishedAt) {
                                    $minPublishedAt = $ts;
                                }
                                $msg = $item['commentary'] ?? '';
                                $reactions = json_encode(['likes' => 0, 'comments' => 0, 'views' => 0]);

                                $upsertStmt->execute([
                                    'client_id'        => $client_id,
                                    'platform'         => 'linkedin',
                                    'platform_post_id' => $urn,
                                    'message'          => $msg,
                                    'picture'          => '',
                                    'reactions'        => $reactions,
                                    'comments_count'   => 0,
                                    'impressions'      => 0,
                                    'reach'            => 0,
                                    'published_at'     => $ts,
                                    'created_time'     => $ts
                                ]);
                            }
                        }
                    } elseif ($plat === 'google_business') {
                        require_once __DIR__ . '/../../../platforms/GoogleBusinessHandler.php';
                        $recent = GoogleBusinessHandler::getRecentPosts($token, $extAcc, 50);
                        if (!empty($recent['localPosts'])) {
                            foreach ($recent['localPosts'] as $item) {
                                $pName = $item['name'] ?? '';
                                if (empty($pName)) continue;
                                $syncedPlatformPostIds[] = (string)$pName;
                                $ts = !empty($item['createTime']) ? date('Y-m-d H:i:s', strtotime($item['createTime'])) : date('Y-m-d H:i:s');
                                if ($minPublishedAt === null || $ts < $minPublishedAt) {
                                    $minPublishedAt = $ts;
                                }
                                $pic = $item['media'][0]['googleUrl'] ?? '';
                                $reactions = json_encode(['likes' => 0, 'comments' => 0, 'views' => 0]);

                                $upsertStmt->execute([
                                    'client_id'        => $client_id,
                                    'platform'         => 'google_business',
                                    'platform_post_id' => $pName,
                                    'message'          => $item['summary'] ?? '',
                                    'picture'          => $pic,
                                    'reactions'        => $reactions,
                                    'comments_count'   => 0,
                                    'impressions'      => 0,
                                    'reach'            => 0,
                                    'published_at'     => $ts,
                                    'created_time'     => $ts
                                ]);
                            }
                        }
                    }

                    // Prune only posts within the synced date window that are no longer present on the remote platform.
                    // Posts older than the oldest synced post were simply not returned due to pagination and MUST NOT be deleted.
                    if (!empty($syncedPlatformPostIds) && !empty($minPublishedAt)) {
                        $uniqueSynced = array_values(array_unique($syncedPlatformPostIds));
                        $inClause = implode(',', array_fill(0, count($uniqueSynced), '?'));
                        try {
                            $purgeStmt = $pdo->prepare("
                                DELETE FROM platform_posts 
                                WHERE client_id = ? 
                                  AND platform = ? 
                                  AND COALESCE(published_at, created_time, created_at) >= ?
                                  AND platform_post_id NOT IN ($inClause)
                                  AND SUBSTRING_INDEX(platform_post_id, '_', -1) NOT IN ($inClause)
                            ");
                            $purgeStmt->execute(array_merge([$client_id, $plat, $minPublishedAt], $uniqueSynced, $uniqueSynced));
                        } catch (Throwable $purgeEx) {
                            // Non-blocking
                        }
                    }

                    // Record sync timestamp for this connected platform
                    try {
                        $pdo->prepare("UPDATE platform_connections SET last_synced_at = NOW() WHERE client_id = :cid AND platform = :plat")
                            ->execute(['cid' => $client_id, 'plat' => $plat]);
                    } catch (Throwable $syncTimeEx) {
                        // Non-blocking
                    }
                } catch (Throwable $platEx) {
                    log_message('warning', "Live sync failed for platform {$plat}: " . $platEx->getMessage());
                }
            }
        } catch (Throwable $syncEx) {
            log_message('warning', 'Live platform sync warning on force_sync', ['error' => $syncEx->getMessage()]);
        }
    }

    if ($postId > 0) {
        // Fetch single post details with tenant validation
        $stmt = $pdo->prepare("
            SELECT p.id, p.client_id, p.content, p.title, p.media_temp_path as media_path, p.status, p.scheduled_at, p.published_at, p.created_at, COALESCE(pc.platform, 'facebook') as platform, p.external_post_id
            FROM posts p
            LEFT JOIN platform_connections pc ON p.platform_connection_id = pc.id
            WHERE p.id = :post_id LIMIT 1
        ");
        $stmt->execute(['post_id' => $postId]);
        $post = $stmt->fetch();
        
        if (!$post) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Post not found.']);
            exit();
        }
        
        // Tenant Isolation Check
        if ((int)$post['client_id'] !== $client_id) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access Denied: Tenant isolation violation. You cannot access resources of another client.']);
            exit();
        }

        $formatted = attachPostMetrics($pdo, [$post], $client_id);
        $post = $formatted[0];
        
        echo json_encode(['success' => true, 'post' => $post]);
        exit();
    } else {
        // Fetch all client posts (merge local composer posts and platform_posts cache, excluding duplicate platform posts)
        $params = [
            'client_id1' => $client_id,
            'client_id2' => $client_id,
            'client_id3' => $client_id,
            'client_id4' => $client_id,
        ];
        $postPlatCondition = "";
        $ppPlatCondition = "";

        if (!empty($platformFilter)) {
            $postPlatCondition = " AND COALESCE(pc.platform, 'facebook') = :plat1";
            $ppPlatCondition = " AND pp.platform = :plat2";
            $params['plat1'] = $platformFilter;
            $params['plat2'] = $platformFilter;
        }

        $posts = [];
        try {
            $stmt = $pdo->prepare("
                SELECT * FROM (
                    SELECT p.id, p.content, p.title, p.media_temp_path as media_path, p.status, p.scheduled_at, p.published_at, p.created_at, COALESCE(pc.platform, 'facebook') as platform, p.external_post_id
                    FROM posts p
                    LEFT JOIN platform_connections pc ON p.platform_connection_id = pc.id
                    WHERE p.client_id = :client_id1 AND p.status NOT IN ('deleted', 'pending_delete'){$postPlatCondition}
                    UNION ALL
                    SELECT 
                        CONCAT('pp_', pp.id) as id, 
                        pp.message as content, 
                        '' as title, 
                        pp.picture as media_path, 
                        'published' as status, 
                        NULL as scheduled_at, 
                        COALESCE(pp.published_at, pp.created_time, pp.created_at) as published_at, 
                        COALESCE(pp.created_at, pp.created_time, pp.published_at, NOW()) as created_at, 
                        pp.platform, 
                        pp.platform_post_id as external_post_id
                    FROM platform_posts pp
                    WHERE pp.client_id = :client_id2{$ppPlatCondition}
                      AND (
                          pp.platform_post_id IS NULL 
                          OR pp.platform_post_id = '' 
                          OR (
                              pp.platform_post_id NOT IN (SELECT external_post_id FROM posts WHERE client_id = :client_id3 AND external_post_id IS NOT NULL AND external_post_id != '' AND status NOT IN ('deleted', 'pending_delete'))
                              AND SUBSTRING_INDEX(pp.platform_post_id, '_', -1) NOT IN (SELECT SUBSTRING_INDEX(external_post_id, '_', -1) FROM posts WHERE client_id = :client_id4 AND external_post_id IS NOT NULL AND external_post_id != '' AND status NOT IN ('deleted', 'pending_delete'))
                          )
                      )
                ) combined_posts
                ORDER BY COALESCE(published_at, created_at) DESC, created_at DESC
                LIMIT :limit
            ");
            foreach ($params as $k => $v) {
                $stmt->bindValue(':' . $k, $v);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $posts = $stmt->fetchAll() ?: [];
            $posts = attachPostMetrics($pdo, $posts, $client_id);
        } catch (Throwable $queryEx) {
            log_message('error', 'Error fetching combined posts in posts.php: ' . $queryEx->getMessage());
            // Graceful fallback: query posts and platform_posts individually
            try {
                $pStmt = $pdo->prepare("SELECT id, content, title, media_temp_path as media_path, status, scheduled_at, published_at, created_at, platform, external_post_id FROM posts WHERE client_id = :cid AND status NOT IN ('deleted', 'pending_delete') ORDER BY id DESC LIMIT :limit");
                $pStmt->bindValue(':cid', $client_id, PDO::PARAM_INT);
                $pStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
                $pStmt->execute();
                $posts = $pStmt->fetchAll() ?: [];
            } catch (Throwable $fallbackEx1) {
                // Ignore
            }

            try {
                $ppStmt = $pdo->prepare("SELECT CONCAT('pp_', id) as id, message as content, '' as title, picture as media_path, 'published' as status, NULL as scheduled_at, published_at, created_at, platform, platform_post_id as external_post_id FROM platform_posts WHERE client_id = :cid ORDER BY id DESC LIMIT :limit");
                $ppStmt->bindValue(':cid', $client_id, PDO::PARAM_INT);
                $ppStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
                $ppStmt->execute();
                $ppRows = $ppStmt->fetchAll() ?: [];
                $posts = array_merge($posts, $ppRows);
            } catch (Throwable $fallbackEx2) {
                // Ignore
            }

            try {
                $posts = attachPostMetrics($pdo, $posts, $client_id);
            } catch (Throwable $attachEx) {
                // Non-blocking
            }
        }
        
        echo json_encode([
            'success' => true,
            'posts' => $posts
        ]);
        exit();
    }
} elseif ($method === 'POST') {
    // Create immediate post
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    
    $platform = strtolower(trim($input['platform'] ?? $input['platforms'] ?? ''));
    $content = $input['content'] ?? '';
    $mediaTempPath = $input['media_temp_path'] ?? null;
    $title = $input['title'] ?? null;
    
    $allowedPlatforms = ['facebook', 'instagram', 'youtube', 'google_business', 'search_console', 'linkedin'];
    if (empty($platform) || !in_array($platform, $allowedPlatforms, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid or missing platform.']);
        exit();
    }
    
    try {
        // Look up platform connection
        $stmtConn = $pdo->prepare("
            SELECT id FROM platform_connections 
            WHERE client_id = :client_id AND platform = :platform AND status = 'connected'
            LIMIT 1
        ");
        $stmtConn->execute([
            'client_id' => $client_id, // Derived from session token
            'platform'  => $platform
        ]);
        $connectionId = $stmtConn->fetchColumn();
        
        if (!$connectionId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => "No active connected integration found for {$platform}."]);
            exit();
        }
        
        // Validate platform-specific rules
        if ($platform === 'instagram' && empty($mediaTempPath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Instagram posts require an image or video attachment.']);
            exit();
        }
        if ($platform === 'youtube' && empty($mediaTempPath)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'YouTube uploads require a video attachment.']);
            exit();
        }
        
        $scheduledAt = $input['scheduled_at'] ?? null;
        $isScheduled = false;
        $sqlScheduledAt = null;
        if (!empty($scheduledAt)) {
            $schedTime = strtotime($scheduledAt);
            if ($schedTime > time()) {
                $isScheduled = true;
                $sqlScheduledAt = date('Y-m-d H:i:s', $schedTime);
            }
        }

        // Immediate posts are marked 'publishing' to prevent background queue_worker from duplicate publishing
        $initialStatus = $isScheduled ? 'scheduled' : 'publishing';

        $ytVisibility = $input['visibility'] ?? ($input['privacy_status'] ?? ($input['youtube_visibility'] ?? 'public'));
        if (!in_array(strtolower((string)$ytVisibility), ['public', 'private', 'unlisted'], true)) {
            $ytVisibility = 'public';
        }

        try {
            $pdo->exec("ALTER TABLE posts ADD COLUMN visibility VARCHAR(20) DEFAULT 'public'");
        } catch (Exception $e) {
            // Ignore if column exists
        }

        // Insert post row into posts table
        // last_attempt_at is set immediately so the scheduler's stuck-post recovery
        // window is counted from insert time (prevents false-positive recovery during slow API calls).
        $stmt = $pdo->prepare("
            INSERT INTO posts (client_id, platform_connection_id, content, title, media_temp_path, visibility, status, scheduled_at, last_attempt_at, created_at)
            VALUES (:client_id, :connection_id, :content, :title, :media_path, :visibility, :status, :scheduled_at, NOW(), NOW())
        ");
        $stmt->execute([
            'client_id'     => $client_id,
            'connection_id' => $connectionId,
            'content'       => $content,
            'title'         => $title,
            'media_path'    => $mediaTempPath,
            'visibility'    => strtolower((string)$ytVisibility),
            'status'        => $initialStatus,
            'scheduled_at'  => $sqlScheduledAt
        ]);
        $postId = (int)$pdo->lastInsertId();


        // Audit: record admin post creation during impersonation
        if ($access_mode === 'admin_impersonation') {
            logImpersonationAction($pdo, [
                'acting_admin_id'  => $acting_admin_id,
                'target_client_id' => $client_id,
                'action'           => 'ADMIN_CREATED_POST',
                'provider'         => $platform,
                'post_id'          => $postId,
                'result'           => 'success',
                'detail'           => 'Post created for client by admin',
            ]);
        }

        // If it's an immediate post, publish right now!
        if (!$isScheduled) {
            require_once __DIR__ . '/../../../platforms/FacebookHandler.php';
            require_once __DIR__ . '/../../../platforms/InstagramHandler.php';
            require_once __DIR__ . '/../../../platforms/YouTubeHandler.php';
            require_once __DIR__ . '/../../../platforms/LinkedInHandler.php';
            require_once __DIR__ . '/../../../platforms/GoogleBusinessHandler.php';

            $token = get_valid_platform_token($pdo, $client_id, $platform);
            if (empty($token)) {
                throw new Exception("Your {$platform} authentication token is expired or invalid. Please reconnect {$platform} in Connected Accounts.");
            }
            $mediaPublicUrl = $mediaTempPath ? StorageService::getPublicUrl($mediaTempPath) : null;
            $localPath = $mediaTempPath ? StorageService::resolveSafeLocalPath($mediaTempPath, $client_id) : null;

            $stmtExt = $pdo->prepare("SELECT external_account_id FROM platform_connections WHERE id = :id LIMIT 1");
            $stmtExt->execute(['id' => $connectionId]);
            $extAccId = $stmtExt->fetchColumn();

            try {
                $extPostId = null;
                if ($platform === 'facebook') {
                    $resFb = FacebookHandler::publishPost($token, $extAccId, $content, $mediaPublicUrl, $localPath);
                    $extPostId = $resFb['id'] ?? ($resFb['post_id'] ?? ($resFb['video_id'] ?? null));
                } elseif ($platform === 'instagram') {
                    if (empty($mediaPublicUrl)) {
                        throw new Exception("Instagram posts require an image or video URL.");
                    }
                    $resInsta = InstagramHandler::publishPost($token, $extAccId, $content, $mediaPublicUrl);
                    $extPostId = $resInsta['id'] ?? ($resInsta['post_id'] ?? null);
                } elseif ($platform === 'youtube') {
                    if (!$localPath || !file_exists($localPath)) {
                        throw new Exception("YouTube video file could not be resolved on the server.");
                    }
                    $ytTitle = !empty($title) ? $title : 'New Video Post';
                    $ytVisibility = $input['visibility'] ?? ($input['privacy_status'] ?? 'public');
                    require_once __DIR__ . '/../../../platforms/YouTubeHandler.php';
                    $resYt = YouTubeHandler::uploadVideo($token, $localPath, $ytTitle, $content, $ytVisibility);
                    $extPostId = $resYt['id'] ?? ($resYt['video_id'] ?? null);
                } elseif ($platform === 'linkedin') {
                    $resLinkedin = LinkedInHandler::publishPost($token, $extAccId, $content, $localPath);
                    $extPostId = $resLinkedin['id'] ?? null;
                } elseif ($platform === 'google_business') {
                    $resGb = GoogleBusinessHandler::createPost($token, $extAccId, $content, $mediaPublicUrl);
                    $extPostId = $resGb['name'] ?? null;
                }

                $pdo = ensureActivePdo($pdo);
                if ($extPostId) {
                    $stmtUp = $pdo->prepare("UPDATE posts SET status = 'published', external_post_id = :ext_id, published_at = NOW() WHERE id = :id");
                    $stmtUp->execute(['ext_id' => $extPostId, 'id' => $postId]);
                    
                    // Media file is preserved in uploads/ for multi-platform posting, post feed previews, and analytics history.

                    if (ob_get_length()) ob_clean();
                    echo json_encode([
                        'success'          => true,
                        'post_id'          => $postId,
                        'status'           => 'published',
                        'external_post_id' => $extPostId
                    ]);
                    exit();
                } else {
                    $stmtUp = $pdo->prepare("UPDATE posts SET status = 'failed' WHERE id = :id");
                    $stmtUp->execute(['id' => $postId]);
                    http_response_code(400);
                    if (ob_get_length()) ob_clean();
                    echo json_encode(['success' => false, 'error' => "Publishing failed on {$platform}."]);
                    exit();
                }
            } catch (Exception $pubEx) {
                $pdo = ensureActivePdo($pdo);
                $stmtUp = $pdo->prepare("UPDATE posts SET status = 'failed' WHERE id = :id");
                $stmtUp->execute(['id' => $postId]);
                log_message('error', "Immediate publish failed for post ID {$postId} on {$platform}", ['error' => $pubEx->getMessage()]);
                http_response_code(400);
                if (ob_get_length()) ob_clean();
                echo json_encode(['success' => false, 'error' => $pubEx->getMessage()]);
                exit();
            }
        } else {
            if (ob_get_length()) ob_clean();
            echo json_encode([
                'success' => true,
                'post_id' => $postId,
                'status'  => 'scheduled'
            ]);
            exit();
        }
    } catch (Exception $e) {
        log_message('error', 'Post creation failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        if (ob_get_length()) ob_clean();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
} elseif ($method === 'DELETE' || ($method === 'POST' && $action === 'delete')) {
    // Delete post by ID or external_post_id (tenant isolated)
    $rawPostId = $_GET['id'] ?? ($input['post_id'] ?? ($input['id'] ?? 0));
    $postId = (int)str_replace(['post_', 'blog_', 'pp_'], '', (string)$rawPostId);
    if ($postId <= 0 && !empty($_SERVER['REQUEST_URI'])) {
        $pathParts = explode('/', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
        $lastPart = end($pathParts);
        $lastClean = (int)str_replace(['post_', 'blog_', 'pp_'], '', (string)$lastPart);
        if ($lastClean > 0) {
            $postId = $lastClean;
        }
    }

    $externalPostId = $_GET['external_post_id'] ?? ($input['external_post_id'] ?? null);
    $platform = $_GET['platform'] ?? ($input['platform'] ?? null);

    if ($postId <= 0 && empty($externalPostId)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Post ID or external post ID is required for deletion.']);
        exit();
    }
    
    try {
        $post = null;
        if ($postId > 0) {
            $stmt = $pdo->prepare("
                SELECT p.id, p.client_id, p.external_post_id, pc.platform, pc.external_account_id, p.status 
                FROM posts p
                JOIN platform_connections pc ON p.platform_connection_id = pc.id
                WHERE p.id = :post_id LIMIT 1
            ");
            $stmt->execute(['post_id' => $postId]);
            $post = $stmt->fetch();
        }

        if (!$post && !empty($externalPostId)) {
            $shortExt = (strpos($externalPostId, '_') !== false) ? substr($externalPostId, strrpos($externalPostId, '_') + 1) : $externalPostId;
            $stmt = $pdo->prepare("
                SELECT p.id, p.client_id, p.external_post_id, pc.platform, pc.external_account_id, p.status 
                FROM posts p
                JOIN platform_connections pc ON p.platform_connection_id = pc.id
                WHERE (p.external_post_id = :ext_id OR p.external_post_id = :short_id) AND p.client_id = :client_id LIMIT 1
            ");
            $stmt->execute(['ext_id' => $externalPostId, 'short_id' => $shortExt, 'client_id' => $client_id]);
            $post = $stmt->fetch();
        }

        $targetExtId = $post['external_post_id'] ?? $externalPostId;
        $targetPlatform = strtolower($post['platform'] ?? $platform ?? '');

        // If not found in composer posts, check platform_posts table
        if (!$post && (!empty($targetExtId) || $postId > 0)) {
            $shortExt = !empty($targetExtId) ? ((strpos($targetExtId, '_') !== false) ? substr($targetExtId, strrpos($targetExtId, '_') + 1) : $targetExtId) : '';
            $ppStmt = $pdo->prepare("
                SELECT id, client_id, platform, platform_post_id as external_post_id 
                FROM platform_posts 
                WHERE client_id = :client_id 
                  AND (id = :post_id OR platform_post_id = :ext1 OR platform_post_id = :ext2)
                LIMIT 1
            ");
            $ppStmt->execute([
                'client_id' => $client_id,
                'post_id'   => $postId,
                'ext1'      => $targetExtId ?: '',
                'ext2'      => $shortExt ?: ''
            ]);
            $ppRow = $ppStmt->fetch();
            if ($ppRow) {
                if (empty($targetPlatform)) {
                    $targetPlatform = strtolower($ppRow['platform'] ?? '');
                }
                if (empty($targetExtId)) {
                    $targetExtId = $ppRow['external_post_id'];
                }
            }
        }

        if ($post && (int)$post['client_id'] !== $client_id) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access Denied: Tenant isolation violation.']);
            exit();
        }

        if (empty($targetPlatform)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Platform could not be determined for deletion.']);
            exit();
        }

        // 1. Live platform deletion via Graph API / Platform Handler
        $platformDeleted = false;
        $platformError = null;

        if (!empty($targetExtId)) {
            $token = get_valid_platform_token($pdo, $client_id, $targetPlatform);
            if (empty($token) && $targetPlatform === 'instagram') {
                // Fallback to facebook token which shares page access
                $token = get_valid_platform_token($pdo, $client_id, 'facebook');
            }

            if (!empty($token)) {
                try {
                    if ($targetPlatform === 'facebook') {
                        require_once __DIR__ . '/../../../platforms/FacebookHandler.php';
                        FacebookHandler::deletePost($token, $targetExtId);
                        $platformDeleted = true;
                    } elseif ($targetPlatform === 'instagram') {
                        require_once __DIR__ . '/../../../platforms/InstagramHandler.php';
                        InstagramHandler::deletePost($token, $targetExtId);
                        $platformDeleted = true;
                    } elseif ($targetPlatform === 'youtube') {
                        require_once __DIR__ . '/../../../platforms/YouTubeHandler.php';
                        YouTubeHandler::deletePost($token, $targetExtId);
                        $platformDeleted = true;
                    } elseif ($targetPlatform === 'linkedin') {
                        require_once __DIR__ . '/../../../platforms/LinkedInHandler.php';
                        LinkedInHandler::deletePost($token, $targetExtId);
                        $platformDeleted = true;
                    }
                    elseif ($targetPlatform === 'google_business') {

                        require_once __DIR__ . '/../../../platforms/GoogleBusinessHandler.php';
                    
                        GoogleBusinessHandler::deletePost(
                            $token,
                            $targetExtId
                        );
                    
                        $platformDeleted = true;
                    }
                } catch (Throwable $pEx) {

                    $rawError = $pEx->getMessage();
                
                    $redactedError = preg_replace(
                        '/access_token=[^&"\s]+/',
                        'access_token=REDACTED',
                        $rawError
                    );
                
                    /*
                     * GOOGLE BUSINESS
                     *
                     * Do NOT pretend deletion succeeded.
                     * If Google rejects the DELETE request,
                     * keep the post in our database/dashboard.
                     */
                    if ($targetPlatform === 'google_business') {
                
                        log_message(
                            'error',
                            "Google Business live deletion failed for post {$targetExtId}: {$redactedError}"
                        );
                
                        throw $pEx;
                    }
                
                    /*
                     * Keep existing behaviour for the other platforms.
                     */
                    log_message(
                        'warning',
                        "Live platform deletion note for {$targetPlatform} post {$targetExtId}: {$redactedError}. Proceeding with local removal."
                    );
                
                    $platformDeleted = true;
                }
            } else {

                /*
                 * For Google Business we MUST have a valid token
                 * before deleting the local record.
                 */
                if ($targetPlatform === 'google_business') {
            
                    throw new Exception(
                        'Google Business access token is not available. The post was not removed from Google.'
                    );
                }
            
                /*
                 * Existing behaviour for other platforms.
                 */
                log_message(
                    'info',
                    "Platform token not available for {$targetPlatform}; removing post {$targetExtId} from dashboard records."
                );
            
                $platformDeleted = true;
            }
        }

        // 2. Update local database posts table
        if ($post) {
            $upStmt = $pdo->prepare("UPDATE posts SET status = 'deleted' WHERE id = :post_id");
            $upStmt->execute(['post_id' => $post['id']]);
        } elseif ($postId > 0) {
            $upStmt = $pdo->prepare("UPDATE posts SET status = 'deleted' WHERE id = :post_id AND client_id = :client_id");
            $upStmt->execute(['post_id' => $postId, 'client_id' => $client_id]);
        }
        if (!empty($targetExtId)) {
            $shortTargetId = (strpos($targetExtId, '_') !== false) ? substr($targetExtId, strrpos($targetExtId, '_') + 1) : $targetExtId;
            $pdo->prepare("UPDATE posts SET status = 'deleted' WHERE client_id = :client_id AND (external_post_id = :ext_id OR external_post_id = :short_id)")
                ->execute([
                    'client_id' => $client_id,
                    'ext_id'    => $targetExtId,
                    'short_id'  => $shortTargetId
                ]);
        }

        // 3. Clear from platform_posts table
        if (!empty($targetExtId)) {
            $shortTargetId = (strpos($targetExtId, '_') !== false) ? substr($targetExtId, strrpos($targetExtId, '_') + 1) : $targetExtId;
            $pdo->prepare("
                DELETE FROM platform_posts 
                WHERE client_id = :client_id AND (platform_post_id = :ext_id OR platform_post_id = :short_id OR platform_post_id LIKE :like_id)
            ")->execute([
                'ext_id'    => $targetExtId,
                'short_id'  => $shortTargetId,
                'like_id'   => '%' . $shortTargetId,
                'client_id' => $client_id
            ]);
        }
        if ($postId > 0) {
            $pdo->prepare("DELETE FROM platform_posts WHERE client_id = :client_id AND id = :pid")
                ->execute(['client_id' => $client_id, 'pid' => $postId]);
        }

        // Audit log for admin impersonation deletion
        if ($access_mode === 'admin_impersonation') {
            logImpersonationAction($pdo, [
                'acting_admin_id'  => $acting_admin_id,
                'target_client_id' => $client_id,
                'action'           => 'ADMIN_DELETED_POST',
                'post_id'          => $post['id'] ?? null,
                'external_post_id' => $targetExtId,
                'result'           => 'success',
                'detail'           => 'Post deleted by admin during client impersonation',
            ]);
        }

        echo json_encode([
            'success' => true,
            'message' => ucfirst($targetPlatform) . ' post deleted successfully.'
        ]);
        exit();

    } catch (Exception $e) {
        log_message('error', 'Post deletion failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit();
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
}
