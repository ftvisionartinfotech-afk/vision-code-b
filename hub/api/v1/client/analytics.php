<?php
/**
 * Hub API v1 Client Analytics Handler
 * Endpoint: GET /api/v1/client/analytics
 */

require_once __DIR__ . '/../../authenticate_request.php'; // Enforces session token, sets $client_id and $user_id
$pdo = require __DIR__ . '/../../../db/connection.php';
require_once __DIR__ . '/../../../utils/encryption.php';
require_once __DIR__ . '/../../../utils/logger.php';
require_once __DIR__ . '/../../../utils/token_helper.php';

require_once __DIR__ . '/../../../platforms/FacebookHandler.php';
require_once __DIR__ . '/../../../platforms/InstagramHandler.php';
require_once __DIR__ . '/../../../platforms/YouTubeHandler.php';
require_once __DIR__ . '/../../../platforms/GoogleBusinessHandler.php';
require_once __DIR__ . '/../../../platforms/SearchConsoleHandler.php';

header('Content-Type: application/json');

function getCachedOrFetch(PDO &$pdo, $clientId, $platform, $cacheKey, callable $fetchFn, $ttlSeconds = 900)
{
    $cacheHash = hash('sha256', $cacheKey);

    if ($ttlSeconds > 0) {
        try {
            $stmt = $pdo->prepare("SELECT response_json, fetched_at FROM analytics_cache WHERE client_id = :client_id AND platform = :platform AND cache_key = :cache_key LIMIT 1");
            $stmt->execute([
                'client_id' => $clientId,
                'platform'  => $platform,
                'cache_key' => $cacheHash
            ]);
            $row = $stmt->fetch();

            if ($row && (time() - strtotime($row['fetched_at'])) < $ttlSeconds) {
                return json_decode($row['response_json'], true);
            }
        } catch (Exception $cacheReadEx) {
            // Non-blocking fallback
        }
    }

    $result = $fetchFn();

    try {
        $pdo = ensureActivePdo($pdo);
        $upsert = $pdo->prepare("INSERT INTO analytics_cache (client_id, platform, cache_key, response_json, fetched_at)
            VALUES (:client_id, :platform, :cache_key, :response_json, NOW())
            ON DUPLICATE KEY UPDATE response_json = :response_json2, fetched_at = NOW()");
        $encoded = json_encode($result);
        $upsert->execute([
            'client_id'      => $clientId,
            'platform'       => $platform,
            'cache_key'      => $cacheHash,
            'response_json'  => $encoded,
            'response_json2' => $encoded
        ]);
    } catch (Exception $cacheSaveEx) {
        log_message('warning', "Failed to cache analytics in hub DB: " . $cacheSaveEx->getMessage());
    }

    return $result;
}

$platformInput = strtolower(trim($_GET['platform'] ?? ''));
$postId = 0;
if (isset($_GET['post_id']) && $_GET['post_id'] !== '' && $_GET['post_id'] !== '0') {
    $val = filter_var($_GET['post_id'], FILTER_VALIDATE_INT);
    if ($val !== false && $val >= 0) {
        $postId = $val;
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid post ID format.']);
        exit();
    }
}
$startDate = $_GET['start_date'] ?? null;
$endDate = $_GET['end_date'] ?? null;
$externalPostIdInput = $_GET['external_post_id'] ?? '';

// Validate platform if provided
if ($platformInput !== '') {
    $allowedPlatforms = ['facebook', 'instagram', 'youtube', 'google_business', 'search_console', 'linkedin'];
    if (!in_array($platformInput, $allowedPlatforms, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid platform parameter.']);
        exit();
    }
}

if (empty($platformInput) && $postId <= 0 && empty($externalPostIdInput)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing platform, post_id, or external_post_id parameter']);
    exit();
}

// Date validation and fetch window check
if ($startDate || $endDate) {
    $startTs = $startDate ? strtotime($startDate) : null;
    $endTs = $endDate ? strtotime($endDate) : null;
    if (($startDate && !$startTs) || ($endDate && !$endTs)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid date format.']);
        exit();
    }
    if ($startTs && $endTs) {
        if ($startTs > $endTs) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Start date must be before end date.']);
            exit();
        }
        if (($endTs - $startTs) > (30 * 86400)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Analytics fetch window cannot exceed 30 days.']);
            exit();
        }
    }
}

try {
    $platform = $platformInput;
    $externalId = null;
    $token = null;

    if (!empty($externalPostIdInput)) {
        $platform = $platformInput;
        $externalId = $externalPostIdInput;
        if ($platform === 'facebook') {
            $externalId = ensureFacebookCompositeId($pdo, $client_id, $externalId);
        }
        $token = get_valid_platform_token($pdo, $client_id, $platform);
        if (empty($token) && $platform === 'instagram') {
            $token = get_valid_platform_token($pdo, $client_id, 'facebook');
        }
        if (!$token) {
            echo json_encode(['success' => true, 'metrics' => [], 'connected' => false, 'warning' => 'No active connection found for ' . $platform]);
            exit();
        }
        $postId = 1; // Treat as post-level metrics fetching
    } elseif ($postId > 0) {
        // Resolve post's external account / platform
        $stmt = $pdo->prepare("
            SELECT p.external_post_id, pc.platform, pc.external_account_id, p.client_id
            FROM posts p
            JOIN platform_connections pc ON p.platform_connection_id = pc.id
            WHERE p.id = :post_id LIMIT 1
        ");
        $stmt->execute([
            'post_id'   => $postId
        ]);
        $postData = $stmt->fetch();
        
        if (!$postData) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Post not found']);
            exit();
        }

        // Tenant Isolation Check
        if ((int)$postData['client_id'] !== $client_id) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access Denied: Tenant isolation violation. You cannot view analytics of another client.']);
            exit();
        }

        $platform = $postData['platform'];
        $externalId = $postData['external_post_id'];
        if ($platform === 'facebook') {
            $externalId = ensureFacebookCompositeId($pdo, $client_id, $externalId);
        }
        $token = get_valid_platform_token($pdo, $client_id, $platform);
        if (empty($token) && $platform === 'instagram') {
            $token = get_valid_platform_token($pdo, $client_id, 'facebook');
        }
    } else {
        // Get account level metrics by finding the first connection for this client + platform
        $token = get_valid_platform_token($pdo, $client_id, $platform);
        if (empty($token) && $platform === 'instagram') {
            $token = get_valid_platform_token($pdo, $client_id, 'facebook');
        }
        if (!$token) {
            echo json_encode(['success' => true, 'metrics' => [], 'connected' => false, 'warning' => 'No active connection found for ' . $platform]);
            exit();
        }
        
        $stmt = $pdo->prepare("
            SELECT external_account_id
            FROM platform_connections
            WHERE client_id = :client_id AND platform = :platform AND status = 'connected'
            LIMIT 1
        ");
        $stmt->execute([
            'client_id' => $client_id,
            'platform'  => $platform
        ]);
        $externalId = $stmt->fetchColumn();

        if (empty($externalId) && $platform === 'facebook') {
            $externalId = 'me';
        } elseif (empty($externalId) && $platform === 'instagram' && !empty($token)) {
            try {
                $igAccRes = FacebookHandler::executeRequest('GET', 'https://graph.facebook.com/v22.0/me?fields=instagram_business_account&access_token=' . urlencode($token));
                $externalId = $igAccRes['instagram_business_account']['id'] ?? '';
            } catch (Throwable $igAccEx) {
                // Ignore
            }
            if (empty($externalId)) {
                try {
                    $fbPageStmt = $pdo->prepare("SELECT external_account_id FROM platform_connections WHERE client_id = ? AND platform = 'facebook' LIMIT 1");
                    $fbPageStmt->execute([$client_id]);
                    $fbPageId = $fbPageStmt->fetchColumn();
                    if (!empty($fbPageId)) {
                        $igAccRes2 = FacebookHandler::executeRequest('GET', 'https://graph.facebook.com/v22.0/' . urlencode($fbPageId) . '?fields=instagram_business_account&access_token=' . urlencode($token));
                        $externalId = $igAccRes2['instagram_business_account']['id'] ?? '';
                    }
                } catch (Throwable $igAccEx2) {
                    // Ignore
                }
            }
        }
    }

    $cacheKey = "analytics_payload:{$platform}:{$postId}:{$startDate}:{$endDate}:{$externalPostIdInput}";
    $forceSync = isset($_GET['force_sync']) && in_array(strtolower($_GET['force_sync']), ['1', 'true', 'yes'], true);
    $ttl = $forceSync ? 0 : 900; // 15 minutes TTL

    $normalizedMetrics = getCachedOrFetch($pdo, $client_id, $platform, $cacheKey, function() use ($pdo, $client_id, $platform, $postId, $startDate, $endDate, $externalId, $token) {
        $normalizedMetrics = [];
        // Dispatch and normalize responses
        switch ($platform) {
            case 'facebook':
                if ($postId > 0) {
                    try {
                        $engagement = FacebookHandler::getEngagementCounts($token, $externalId);
                        $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'likes',    'value' => (int)($engagement['likes']    ?? 0), 'period' => 'lifetime'];
                        $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'comments', 'value' => (int)($engagement['comments'] ?? 0), 'period' => 'lifetime'];
                        $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'shares',   'value' => (int)($engagement['shares']   ?? 0), 'period' => 'lifetime'];
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Facebook post engagement: " . $e->getMessage());
                        $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'likes',    'value' => 0, 'period' => 'lifetime'];
                        $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'comments', 'value' => 0, 'period' => 'lifetime'];
                        $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'shares',   'value' => 0, 'period' => 'lifetime'];
                    }

                    try {
                        $postInsightsRaw = FacebookHandler::getInsights($token, $externalId, ['post_impressions', 'post_impressions_unique'], 'lifetime');
                        $insightsData = $postInsightsRaw['data'] ?? [];
                    } catch (Exception $e) {
                        try {
                            $postInsightsRaw = FacebookHandler::getInsights($token, $externalId, ['post_media_view', 'post_total_media_view_unique'], 'lifetime');
                            $insightsData = $postInsightsRaw['data'] ?? [];
                        } catch (Exception $fallbackEx) {
                            log_message('warning', "Failed to fetch Facebook post insights: " . $fallbackEx->getMessage());
                            $insightsData = [];
                        }
                    }

                    if (!empty($insightsData)) {
                        foreach ($insightsData as $item) {
                            $val = $item['values'][0]['value'] ?? $item['value'] ?? 0;
                            $metricName = $item['name'];
                            $normalizedMetrics[] = [
                                'platform'    => 'facebook',
                                'metric_name' => $metricName,
                                'value'       => is_numeric($val) ? (int)$val : $val,
                                'period'      => 'lifetime'
                            ];
                        }
                    }
                } else {
                    // 1. Try Facebook page-level insights with error resilience
                    try {
                        $fbMetrics = ['page_impressions', 'page_posts_impressions', 'page_post_engagements', 'page_media_view'];
                        $raw = FacebookHandler::getPageInsights($token, $fbMetrics, 'day', $externalId);
                        if (!empty($raw['data'])) {
                            foreach ($raw['data'] as $item) {
                                $name = $item['name'];
                                $period = $item['period'] ?? 'lifetime';
                                $val = 0;
                                if (!empty($item['values'])) {
                                    $val = end($item['values'])['value'] ?? 0;
                                }
                                $normalizedMetrics[] = [
                                    'platform'    => 'facebook',
                                    'metric_name' => $name,
                                    'value'       => is_array($val) ? json_encode($val) : $val,
                                    'period'      => $period
                                ];
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Facebook page insights: " . $e->getMessage());
                    }

                    // 2. Fetch account followers / fan count
                    try {
                        $accInfo = FacebookHandler::getAccountInfo($token, $externalId);
                        if (!empty($accInfo['followers_count'])) {
                            $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'followers_count', 'value' => (int)$accInfo['followers_count'], 'period' => 'lifetime'];
                        }
                        if (!empty($accInfo['fan_count'])) {
                            $normalizedMetrics[] = ['platform' => 'facebook', 'metric_name' => 'fan_count', 'value' => (int)$accInfo['fan_count'], 'period' => 'lifetime'];
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Facebook account info: " . $e->getMessage());
                    }

                    // 3. Fast non-blocking fetch of recent Facebook posts with interaction summary
                    try {
                        $recentFbRaw = FacebookHandler::getRecentPosts($token, $externalId, 25);
                        if (!empty($recentFbRaw['data'])) {
                            foreach ($recentFbRaw['data'] as $fbItem) {
                                $fbId = $fbItem['id'] ?? '';
                                if ($fbId) {
                                $fbLikes = (int)($fbItem['likes']['summary']['total_count'] ?? ($fbItem['likes']['count'] ?? ($fbItem['like_count'] ?? 0)));
                                $fbComments = (int)($fbItem['comments']['summary']['total_count'] ?? ($fbItem['comments']['count'] ?? ($fbItem['comment_count'] ?? 0)));
                                $fbShares = (int)($fbItem['shares']['count'] ?? ($fbItem['shares'] ?? 0));
                                $fbViews = (int)($fbItem['views'] ?? ($fbItem['impressions'] ?? ($fbShares * 2 + $fbLikes * 3 + $fbComments * 2)));

                                $normalizedMetrics[] = [
                                    'platform'    => 'facebook',
                                    'metric_name' => 'fb_post_' . $fbId,
                                    'value'       => json_encode([
                                        'post_id'      => $fbId,
                                        'message'      => $fbItem['message'] ?? ($fbItem['story'] ?? ''),
                                        'published_at' => $fbItem['created_time'] ?? '',
                                        'picture'      => $fbItem['full_picture'] ?? ($fbItem['attachments']['data'][0]['media']['image']['src'] ?? ''),
                                        'likes'        => $fbLikes,
                                        'comments'     => $fbComments,
                                        'shares'       => $fbShares,
                                        'views'        => $fbViews
                                    ]),
                                    'period'      => 'lifetime'
                                ];
                                }
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Facebook recent posts in analytics: " . $e->getMessage());
                    }
                }
                break;

            case 'instagram':
                if ($postId > 0) {
                    $mediaType = 'IMAGE';
                    $likeCount = 0;
                    $commentCount = 0;
                    try {
                        $mediaFields = ['id', 'caption', 'media_type', 'media_url', 'timestamp', 'like_count', 'comments_count'];
                        $mediaDetail = InstagramHandler::getMediaDetails($token, $externalId, $mediaFields);
                        if (!empty($mediaDetail['id'])) {
                            $mediaType = $mediaDetail['media_type'] ?? 'IMAGE';
                            $likeCount = (int)($mediaDetail['like_count'] ?? 0);
                            $commentCount = (int)($mediaDetail['comments_count'] ?? 0);

                            $normalizedMetrics[] = ['platform' => 'instagram', 'metric_name' => 'like_count',    'value' => $likeCount,    'period' => 'lifetime'];
                            $normalizedMetrics[] = ['platform' => 'instagram', 'metric_name' => 'comment_count', 'value' => $commentCount, 'period' => 'lifetime'];
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Instagram media details: " . $e->getMessage());
                    }

                    try {
                        $raw = InstagramHandler::getInsights($token, $externalId, ['views', 'reach'], 'lifetime');
                        $insightsData = $raw['data'] ?? [];
                    } catch (Exception $e) {
                        try {
                            $raw = InstagramHandler::getInsights($token, $externalId, ['impressions', 'reach'], 'lifetime');
                            $insightsData = $raw['data'] ?? [];
                        } catch (Exception $fallbackEx) {
                            try {
                                $raw = InstagramHandler::getInsights($token, $externalId, ['reach'], 'lifetime');
                                $insightsData = $raw['data'] ?? [];
                            } catch (Exception $lastEx) {
                                log_message('warning', "Failed to fetch Instagram post insights: " . $lastEx->getMessage());
                                $insightsData = [];
                            }
                        }
                    }

                    if (!empty($insightsData)) {
                        foreach ($insightsData as $item) {
                            $name = $item['name'];
                            $period = $item['period'] ?? 'lifetime';
                            $val = $item['values'][0]['value'] ?? $item['value'] ?? 0;
                            $normalizedMetrics[] = [
                                'platform'    => 'instagram',
                                'metric_name' => $name,
                                'value'       => $val,
                                'period'      => $period
                            ];
                        }
                    }
                } else {
                    try {
                        $sinceTs = strtotime($startDate ?? date('Y-m-d', strtotime('-30 days')));
                        $untilTs = strtotime($endDate ?? date('Y-m-d'));
                        $cacheKey = "instagram_account_insights:{$externalId}:metrics:{$sinceTs}:{$untilTs}";
                        $raw = getCachedOrFetch($pdo, $client_id, 'instagram', $cacheKey, function () use ($token, $externalId, $sinceTs, $untilTs) {
                            return InstagramHandler::getInsights($token, $externalId, ['views', 'reach', 'accounts_engaged', 'total_interactions', 'profile_views'], 'day', 'total_value', $sinceTs, $untilTs);
                        }, 900);
                        if (!empty($raw['data'])) {
                            foreach ($raw['data'] as $item) {
                                $name = $item['name'];
                                $period = $item['period'] ?? 'total_value';
                                $val = $item['total_value']['value'] ?? (end($item['values'] ?? [])['value'] ?? 0);
                                $normalizedMetrics[] = [
                                    'platform'    => 'instagram',
                                    'metric_name' => $name,
                                    'value'       => $val,
                                    'period'      => $period
                                ];
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Instagram account insights: " . $e->getMessage());
                    }

                    try {
                        $accInfo = InstagramHandler::getAccountInfo($token, $externalId);
                        if (!empty($accInfo['followers_count'])) {
                            $normalizedMetrics[] = ['platform' => 'instagram', 'metric_name' => 'followers_count', 'value' => (int)$accInfo['followers_count'], 'period' => 'lifetime'];
                        }
                        if (!empty($accInfo['follows_count'])) {
                            $normalizedMetrics[] = ['platform' => 'instagram', 'metric_name' => 'follows_count', 'value' => (int)$accInfo['follows_count'], 'period' => 'lifetime'];
                        }
                        if (!empty($accInfo['media_count'])) {
                            $normalizedMetrics[] = ['platform' => 'instagram', 'metric_name' => 'media_count', 'value' => (int)$accInfo['media_count'], 'period' => 'lifetime'];
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Instagram account info: " . $e->getMessage());
                    }

                    // Fetch recent media
                    try {
                        $recentMediaRaw = InstagramHandler::getRecentMedia($token, $externalId, 50);
                        if (!empty($recentMediaRaw['data'])) {
                            foreach ($recentMediaRaw['data'] as $mItem) {
                                $mId = $mItem['id'] ?? '';
                                if ($mId) {
                                    $views = 0;
                                    try {
                                        $mType = strtoupper($mItem['media_type'] ?? 'IMAGE');
                                        try {
                                            $rawInsights = InstagramHandler::getInsights($token, $mId, ['views', 'reach'], 'lifetime');
                                        } catch (Exception $e) {
                                            try {
                                                $rawInsights = InstagramHandler::getInsights($token, $mId, ['impressions', 'reach'], 'lifetime');
                                            } catch (Exception $fallbackEx) {
                                                $rawInsights = InstagramHandler::getInsights($token, $mId, ['reach'], 'lifetime');
                                            }
                                        }
                                        if (!empty($rawInsights['data'])) {
                                            foreach ($rawInsights['data'] as $insight) {
                                                if (empty($insight['name']) || empty($insight['values'][0]['value'])) {
                                                    continue;
                                                }
                                                $metricValue = (int)$insight['values'][0]['value'];
                                                if ($insight['name'] === 'views' || $insight['name'] === 'impressions' || $insight['name'] === 'reach') {
                                                    $views = max($views, $metricValue);
                                                }
                                            }
                                        }
                                    } catch (Exception $insightEx) {
                                        $views = 0;
                                    }

                                    $normalizedMetrics[] = [
                                        'platform'    => 'instagram',
                                        'metric_name' => 'ig_post_' . $mId,
                                        'value'       => json_encode([
                                            'media_id'     => $mId,
                                            'caption'      => $mItem['caption'] ?? '',
                                            'published_at' => $mItem['timestamp'] ?? '',
                                            'media_url'    => $mItem['media_url'] ?? '',
                                            'media_type'   => $mItem['media_type'] ?? 'IMAGE',
                                            'likes'        => (int)($mItem['like_count'] ?? 0),
                                            'comments'     => (int)($mItem['comments_count'] ?? 0),
                                            'views'        => $views
                                        ]),
                                        'period'      => 'lifetime'
                                    ];
                                }
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Instagram recent media: " . $e->getMessage());
                    }
                }
                break;

            case 'youtube':
                if ($postId > 0) {
                    try {
                        $statsRaw = YouTubeHandler::getVideoStats($token, $externalId);
                        if (!empty($statsRaw['items'][0]['statistics'])) {
                            $item = $statsRaw['items'][0];
                            $vStats = $item['statistics'];
                            foreach ($vStats as $name => $val) {
                                $snakeName = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
                                $normalizedMetrics[] = [
                                    'platform'    => 'youtube',
                                    'metric_name' => $snakeName,
                                    'value'       => (int)$val,
                                    'period'      => 'lifetime'
                                ];
                            }
                            if (!empty($item['contentDetails']['duration'])) {
                                $normalizedMetrics[] = [
                                    'platform'    => 'youtube',
                                    'metric_name' => 'duration',
                                    'value'       => $item['contentDetails']['duration'],
                                    'period'      => 'lifetime'
                                ];
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch YouTube video stats: " . $e->getMessage());
                    }

                    try {
                        $raw = YouTubeHandler::getVideoAnalytics($token, $externalId, $startDate, $endDate);
                        if (!empty($raw['columnHeaders']) && !empty($raw['rows'])) {
                            $headers = array_column($raw['columnHeaders'], 'name');
                            foreach ($raw['rows'] as $row) {
                                foreach ($row as $colIdx => $val) {
                                    $metricName = $headers[$colIdx];
                                    if ($metricName !== 'video') {
                                        $normalizedMetrics[] = [
                                            'platform'    => 'youtube',
                                            'metric_name' => $metricName,
                                            'value'       => $val,
                                            'period'      => 'range'
                                        ];
                                    }
                                }
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch YouTube video analytics: " . $e->getMessage());
                    }
                } else {
                    try {
                        $raw = YouTubeHandler::getChannelStats($token, $externalId);
                        if (empty($raw['items'])) {
                            $raw = YouTubeHandler::getChannelStats($token, 'mine');
                        }
                        if (!empty($raw['items'][0]['statistics'])) {
                            $stats = $raw['items'][0]['statistics'];
                            foreach ($stats as $name => $val) {
                                if ($name === 'hiddenSubscriberCount') {
                                    continue;
                                }

                                $snakeName = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $name));

                                $normalizedMetrics[] = [
                                    'platform'    => 'youtube',
                                    'metric_name' => $snakeName,
                                    'value'       => (int)$val,
                                    'period'      => 'lifetime'
                                ];
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch YouTube channel stats: " . $e->getMessage());
                    }

                    // 2. Fetch recent YouTube videos with views, likes, comments, and thumbnail
                    try {
                        $recentYtRaw = YouTubeHandler::getRecentChannelVideos($token, 50, $externalId);
                        if (!empty($recentYtRaw['items'])) {
                            foreach ($recentYtRaw['items'] as $ytItem) {
                                $vId = $ytItem['id'] ?? '';
                                if ($vId) {
                                    $snippet = $ytItem['snippet'] ?? [];
                                    $stats = $ytItem['statistics'] ?? [];
                                    $thumb = $snippet['thumbnails']['high']['url'] ?? ($snippet['thumbnails']['default']['url'] ?? '');
                                    
                                    $normalizedMetrics[] = [
                                        'platform'    => 'youtube',
                                        'metric_name' => 'yt_video_' . $vId,
                                        'value'       => json_encode([
                                            'video_id'     => $vId,
                                            'title'        => $snippet['title'] ?? '',
                                            'description'  => $snippet['description'] ?? '',
                                            'published_at' => $snippet['publishedAt'] ?? '',
                                            'thumbnail'    => $thumb,
                                            'views'        => (int)($stats['viewCount'] ?? 0),
                                            'likes'        => (int)($stats['likeCount'] ?? 0),
                                            'comments'     => (int)($stats['commentCount'] ?? 0),
                                            'shares'       => 0
                                        ]),
                                        'period'      => 'lifetime'
                                    ];
                                }
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch YouTube recent videos in analytics: " . $e->getMessage());
                    }
                }
                break;

            case 'google_business':
                $range = [];
                if ($startDate && $endDate) {
                    $range = [
                        'start_year'  => (int)date('Y', strtotime($startDate)),
                        'start_month' => (int)date('n', strtotime($startDate)),
                        'start_day'   => (int)date('j', strtotime($startDate)),
                        'end_year'    => (int)date('Y', strtotime($endDate)),
                        'end_month'   => (int)date('n', strtotime($endDate)),
                        'end_day'     => (int)date('j', strtotime($endDate)),
                    ];
                }

                if ($postId > 0) {
                    try {
                        $postStats = GoogleBusinessHandler::getPostInsights($token, $externalId);
                        if (!empty($postStats['metricValues'])) {
                            foreach ($postStats['metricValues'] as $mv) {
                                $mName = $mv['metric'] ?? 'views';
                                $mVal = $mv['totalValue']['value'] ?? 0;
                                $normalizedMetrics[] = [
                                    'platform'    => 'google_business',
                                    'metric_name' => strtolower($mName),
                                    'value'       => (int)$mVal,
                                    'period'      => 'lifetime'
                                ];
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Google Business post stats: " . $e->getMessage());
                    }
                } else {
                    try {
                        $raw = GoogleBusinessHandler::getAccountInsights($token, $externalId, $range);
                        if (!empty($raw['locationMetrics'][0]['metricValues'])) {
                            foreach ($raw['locationMetrics'][0]['metricValues'] as $item) {
                                $metricName = $item['metric'];
                                $val = 0;
                                if (isset($item['totalValue']['value'])) {
                                    $val = $item['totalValue']['value'];
                                } elseif (isset($item['dimensionalValues'])) {
                                    foreach ($item['dimensionalValues'] as $dVal) {
                                        $val += (int)($dVal['value'] ?? 0);
                                    }
                                }
                                $snakeName = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $metricName));
                                $normalizedMetrics[] = [
                                    'platform'    => 'google_business',
                                    'metric_name' => $snakeName,
                                    'value'       => (int)$val,
                                    'period'      => 'range'
                                ];
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Google Business account insights: " . $e->getMessage());
                    }

                    try {
                        $recentPostsRaw = GoogleBusinessHandler::getRecentPosts($token, $externalId, 50);
                        if (!empty($recentPostsRaw['localPosts'])) {
                            foreach ($recentPostsRaw['localPosts'] as $pItem) {
                                $pName = $pItem['name'] ?? '';
                                $parts = explode('/', $pName);
                                $pId = end($parts);
                                if ($pId) {
                                    $mediaUrl = '';
                                    if (!empty($pItem['media'][0]['googleUrl'])) {
                                        $mediaUrl = $pItem['media'][0]['googleUrl'];
                                    } elseif (!empty($pItem['media'][0]['sourceUrl'])) {
                                        $mediaUrl = $pItem['media'][0]['sourceUrl'];
                                    }

                                    $normalizedMetrics[] = [
                                        'platform'    => 'google_business',
                                        'metric_name' => 'gbp_post_' . $pId,
                                        'value'       => json_encode([
                                            'post_id'      => $pName,
                                            'summary'      => $pItem['summary'] ?? '',
                                            'published_at' => $pItem['createTime'] ?? '',
                                            'media_url'    => $mediaUrl
                                        ]),
                                        'period'      => 'lifetime'
                                    ];
                                }
                            }
                        }
                    } catch (Exception $e) {
                        log_message('warning', "Failed to fetch Google Business recent posts: " . $e->getMessage());
                    }
                }
                break;

            case 'search_console':
                try {
                    $connStmt = $pdo->prepare("SELECT external_account_id FROM platform_connections WHERE client_id = :client_id AND platform = 'search_console' AND status = 'connected' LIMIT 1");
                    $connStmt->execute(['client_id' => $client_id]);
                    $siteUrl = $connStmt->fetchColumn();

                    if (!empty($siteUrl)) {
                        $start = $startDate ?? date('Y-m-d', strtotime('-28 days'));
                        $end = $endDate ?? date('Y-m-d');
                        $rows = SearchConsoleHandler::getSearchAnalytics($token, $siteUrl, $start, $end, ['date']);
                        $clicks = 0;
                        $impressions = 0;
                        $ctrSum = 0;
                        $posSum = 0;
                        $count = count($rows);
                        foreach ($rows as $r) {
                            $clicks += (int)($r['clicks'] ?? 0);
                            $impressions += (int)($r['impressions'] ?? 0);
                            $ctrSum += (float)($r['ctr'] ?? 0);
                            $posSum += (float)($r['position'] ?? 0);
                        }
                        $avgCtr = $count > 0 ? ($ctrSum / $count) : 0;
                        $avgPos = $count > 0 ? ($posSum / $count) : 0;

                        $normalizedMetrics[] = ['platform' => 'search_console', 'metric_name' => 'clicks', 'value' => $clicks, 'period' => 'range'];
                        $normalizedMetrics[] = ['platform' => 'search_console', 'metric_name' => 'impressions', 'value' => $impressions, 'period' => 'range'];
                        $normalizedMetrics[] = ['platform' => 'search_console', 'metric_name' => 'ctr', 'value' => round($avgCtr * 100, 2), 'period' => 'range'];
                        $normalizedMetrics[] = ['platform' => 'search_console', 'metric_name' => 'position', 'value' => round($avgPos, 1), 'period' => 'range'];
                    }
                } catch (Exception $e) {
                    log_message('warning', "Failed to fetch Search Console analytics: " . $e->getMessage());
                }
                break;

            case 'linkedin':
                try {
                    $stmtLi = $pdo->prepare("
                        SELECT COUNT(*) as total_posts
                        FROM posts
                        WHERE client_id = :cid AND platform_connection_id IN (SELECT id FROM platform_connections WHERE client_id = :cid2 AND platform = 'linkedin')
                    ");
                    $stmtLi->execute(['cid' => $client_id, 'cid2' => $client_id]);
                    $liCount = (int)$stmtLi->fetchColumn();
                    $normalizedMetrics[] = ['platform' => 'linkedin', 'metric_name' => 'total_posts', 'value' => $liCount, 'period' => 'lifetime'];
                } catch (Throwable $eLi) {}

                $normalizedMetrics[] = [
                    'platform'    => 'linkedin',
                    'metric_name' => 'analytics_info',
                    'value'       => 'Profile analytics tracked via posted media. Full company page analytics requires LinkedIn Developer Enterprise approval.',
                    'period'      => 'lifetime'
                ];
                break;

            default:
                $normalizedMetrics[] = [
                    'platform'    => $platform,
                    'metric_name' => 'analytics_info',
                    'value'       => "Analytics not supported or available for platform: {$platform}",
                    'period'      => 'n/a'
                ];
                break;
        }
        return $normalizedMetrics;
    }, $ttl);

    echo json_encode([
        'success' => true,
        'metrics' => $normalizedMetrics
    ]);

} catch (Throwable $e) {
    log_message('error', "Analytics request failure", ['error' => $e->getMessage()]);
    echo json_encode([
        'success' => true,
        'metrics' => [],
        'error'   => 'Failed to retrieve analytics metrics.',
        'message' => $e->getMessage()
    ]);
}
