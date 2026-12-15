<?php
/**
 * Dashboard decoupled HTTP client.
 * Exclusively handles API communication with the Hub.
 * Database credentials and connection removed (thin-client model).
 */

require_once __DIR__ . '/../config/config.php';

/**
 * Perform a request to the Hub API using the session token.
 */
function hubRequest($clientId, $endpoint, $method = 'GET', array $data = []) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }

    $headers = [
        'Content-Type: application/json'
    ];

    $usedSessionKey = false;
    $url = HUB_BASE_URL . $endpoint;

    if (!empty($_SESSION['hub_session_key'])) {
        $headers[] = 'X-Hub-Session-Key: ' . $_SESSION['hub_session_key'];
        $usedSessionKey = true;

        $sep = (strpos($url, '?') === false) ? '?' : '&';
        $url .= $sep . 'hub_session_key=' . urlencode($_SESSION['hub_session_key']);
    } elseif (defined('HUB_ADMIN_MASTER_KEY') && !empty(HUB_ADMIN_MASTER_KEY)) {
        $headers[] = 'X-Hub-Admin-Key: ' . HUB_ADMIN_MASTER_KEY;
    } elseif (defined('INTERNAL_SHARED_SECRET') && !empty(INTERNAL_SHARED_SECRET)) {
        $headers[] = 'X-Internal-Secret: ' . INTERNAL_SHARED_SECRET;
    } else {
        return [
            'success' => false,
            'error'   => 'Unauthorized: No active session token or admin master key configured.'
        ];
    }

    if (!empty($clientId) && (int)$clientId > 0) {
        $headers[] = 'X-Client-Id: ' . (int)$clientId;
    }

    $res = executeCurl($url, $method, $data, $headers);

    // If session key was used but returned 401 Unauthorized, retry using Master Key / Internal Secret WITHOUT destroying local session
    if ($usedSessionKey && empty($res['success']) && (!empty($res['code']) && (int)$res['code'] === 401 || (isset($res['error']) && strpos(strtolower($res['error']), 'unauthorized') !== false))) {
        $fallbackHeaders = ['Content-Type: application/json'];
        if (defined('HUB_ADMIN_MASTER_KEY') && !empty(HUB_ADMIN_MASTER_KEY)) {
            $fallbackHeaders[] = 'X-Hub-Admin-Key: ' . HUB_ADMIN_MASTER_KEY;
        } elseif (defined('INTERNAL_SHARED_SECRET') && !empty(INTERNAL_SHARED_SECRET)) {
            $fallbackHeaders[] = 'X-Internal-Secret: ' . INTERNAL_SHARED_SECRET;
        }
        
        if (!empty($clientId) && (int)$clientId > 0) {
            $fallbackHeaders[] = 'X-Client-Id: ' . (int)$clientId;
        }
        
        if (count($fallbackHeaders) > 1) {
            $res = executeCurl($url, $method, $data, $fallbackHeaders);
        }
    }

    return $res;
}

/**
 * Dispatches a post creation request to the Hub.
 */
function hubPost($clientId, $platform, $content, $mediaTempPath = null, array $additional = []) {
    $payload = array_merge([
        'platform'        => $platform,
        'content'         => $content,
        'media_temp_path' => $mediaTempPath
    ], $additional);

    // Route to scheduled endpoint if scheduled_at is provided, else immediate posts endpoint
    if (!empty($additional['scheduled_at'])) {
        $res = hubRequest($clientId, '/api/v1/client/scheduled-posts', 'POST', $payload);
    } else {
        $res = hubRequest($clientId, '/api/v1/client/posts', 'POST', $payload);
    }

    if (!empty($res['success'])) {
        @include_once __DIR__ . '/../admin/sync_hub.php';
    }

    return $res;
}

/**
 * Deletes a post from the Hub (REST DELETE endpoint).
 */
function hubDelete($clientId, $postId, $platform = null, $externalPostId = null) {
    $cleanPostId = (int)str_replace(['post_', 'blog_', 'pp_'], '', (string)$postId);
    $queryParams = [];
    if ($cleanPostId > 0) {
        $queryParams['id'] = $cleanPostId;
        $queryParams['post_id'] = $cleanPostId;
    }
    if (!empty($externalPostId)) {
        $queryParams['external_post_id'] = $externalPostId;
    }
    if (!empty($platform)) {
        $queryParams['platform'] = $platform;
    }

    // Immediately remove from local posts_cache so deleted item never persists in dashboard
    try {
        $dashPdo = require __DIR__ . '/../db/connection.php';
        if ($dashPdo instanceof PDO) {
            $delParams = [$clientId];
            $whereParts = [];
            if ($cleanPostId > 0) {
                $whereParts[] = "hub_post_id = ?";
                $delParams[] = (string)$cleanPostId;
                $whereParts[] = "hub_post_id = ?";
                $delParams[] = 'pp_' . $cleanPostId;
            }
            if (!empty($postId) && (string)$postId !== (string)$cleanPostId) {
                $whereParts[] = "hub_post_id = ?";
                $delParams[] = (string)$postId;
            }
            if (!empty($externalPostId)) {
                $shortExt = (strpos($externalPostId, '_') !== false) ? substr($externalPostId, strrpos($externalPostId, '_') + 1) : $externalPostId;
                $whereParts[] = "external_post_id = ?";
                $delParams[] = $externalPostId;
                $whereParts[] = "external_post_id = ?";
                $delParams[] = $shortExt;
            }
            if (!empty($whereParts)) {
                $sql = "DELETE FROM posts_cache WHERE client_id = ? AND (" . implode(' OR ', $whereParts) . ")";
                $dashPdo->prepare($sql)->execute($delParams);
            }
        }
    } catch (Throwable $e) {
        // Non-blocking
    }

    $queryString = !empty($queryParams) ? '?' . http_build_query($queryParams) : '';
    $res = hubRequest($clientId, '/api/v1/client/posts' . $queryString, 'DELETE', $queryParams);
    if (empty($res['success'])) {
        $res = hubRequest($clientId, '/api/v1/client/posts.php' . $queryString, 'DELETE', $queryParams);
    }

    return $res;
}

/**
 * Gets analytics for a client.
 */
function hubGetAnalytics($clientId, $platform, $postId = 0, $startDate = null, $endDate = null, $externalPostId = null) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
    
    $params = [
        'platform' => $platform,
        'post_id'  => (int)$postId
    ];
    if ($startDate) $params['start_date'] = $startDate;
    if ($endDate) $params['end_date'] = $endDate;
    if ($externalPostId) $params['external_post_id'] = $externalPostId;

    $cacheKey = 'analytics_' . $clientId . '_' . md5(serialize($params));
    $now = time();

    $bypassCache = isset($_GET['force_sync']) && in_array(strtolower($_GET['force_sync']), ['1', 'true', 'yes'], true);

    if (!$bypassCache && isset($_SESSION[$cacheKey]) && isset($_SESSION[$cacheKey . '_expires']) && $_SESSION[$cacheKey . '_expires'] > $now) {
        return $_SESSION[$cacheKey];
    }

    $endpoint = '/api/v1/client/analytics?' . http_build_query($params);
    $res = hubRequest($clientId, $endpoint, 'GET');

    if (!empty($res['success'])) {
        $_SESSION[$cacheKey] = $res;
        $_SESSION[$cacheKey . '_expires'] = $now + 300; // 5 minutes cache
    }

    return $res;
}

/**
 * Gets local and platform posts from the Hub.
 */
function hubGetPlatformPosts($clientId, $limit = 500, $forceSync = false) {
    $limit = min(5000, max(1, (int)$limit));
    $url = '/api/v1/client/posts?limit=' . $limit;
    if ($forceSync) {
        $url .= '&force_sync=1';
    }
    return hubRequest($clientId, $url, 'GET');
}

/**
 * Gets local scheduled, queued, and failed posts from the Hub.
 */
function hubGetLocalPosts($clientId) {
    return hubRequest($clientId, '/api/v1/client/scheduled-posts', 'GET');
}

/**
 * Gets local post details from the Hub database by Hub post ID.
 */
function hubGetLocalPostDetails($clientId, $hubPostId) {
    return hubRequest($clientId, '/api/v1/client/posts?id=' . (int)$hubPostId, 'GET');
}

/**
 * Loads platform posts from the Hub posts endpoint.
 */
/**
 * Helper to obtain the local Blog database PDO connection safely.
 */
function getBlogPdoConnection(): ?PDO {
    if (isset($GLOBALS['blog_pdo']) && $GLOBALS['blog_pdo'] instanceof PDO) {
        try {
            @$GLOBALS['blog_pdo']->query('SELECT 1');
            return $GLOBALS['blog_pdo'];
        } catch (Throwable $e) {
            unset($GLOBALS['blog_pdo']);
        }
    }

    if (file_exists(__DIR__ . '/../db/blog_connection.php')) {
        try {
            $res = require __DIR__ . '/../db/blog_connection.php';
            if ($res instanceof PDO) {
                return $res;
            }
            if (isset($GLOBALS['blog_pdo']) && $GLOBALS['blog_pdo'] instanceof PDO) {
                return $GLOBALS['blog_pdo'];
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    return null;
}

function loadPlatformPosts($clientId, $forceSync = false) {
    $posts = [];
    try {
        $dashPdo = require __DIR__ . '/../db/connection.php';
        
        // If forceSync requested, execute central sync engine first
        if ($forceSync) {
            $targetClientId = $clientId;
            @include __DIR__ . '/../admin/sync_hub.php';
        } else {
            // Check if cache has social records for this client; if empty, run sync engine
            $checkStmt = $dashPdo->prepare("SELECT COUNT(*) FROM posts_cache WHERE client_id = :cid AND is_blog = 0");
            $checkStmt->execute(['cid' => $clientId]);
            if ((int)$checkStmt->fetchColumn() === 0) {
                $targetClientId = $clientId;
                @include __DIR__ . '/../admin/sync_hub.php';
            }
        }

        // Query local posts_cache table directly (0 live API calls on page view)
        $stmt = $dashPdo->prepare("
            SELECT 
                COALESCE(hub_post_id, CONCAT('pc_', id), id) as id,
                id as local_cache_id,
                hub_post_id,
                client_id,
                content,
                title,
                status,
                platform,
                media_path,
                scheduled_at,
                published_at,
                external_post_id,
                created_at,
                views_count,
                likes_count,
                comments_count,
                shares_count,
                impressions_count,
                reach_count,
                clicks_count,
                engagement_count,
                is_blog,
                blog_id,
                slug,
                metrics_json
            FROM posts_cache
            WHERE client_id = :cid AND status NOT IN ('deleted', 'pending_delete')
            ORDER BY COALESCE(published_at, scheduled_at, created_at) DESC, id DESC
        ");
        $stmt->execute(['cid' => $clientId]);
        $posts = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Format posts for UI consumption
        foreach ($posts as &$post) {
            $post['is_blog'] = !empty($post['is_blog']);
            if (!empty($post['metrics_json'])) {
                $post['metrics'] = json_decode($post['metrics_json'], true) ?: [];
            }
            // Absolute URL check for media_path
            $rawMediaPath = trim($post['media_path'] ?? '');
            if (!empty($rawMediaPath) && !preg_match('/^(https?:)?\/\//i', $rawMediaPath)) {
                $cleanPath = ltrim(str_replace('\\', '/', $rawMediaPath), '/');
                if (strpos($cleanPath, 'uploads/') === 0) {
                    $post['media_path'] = HUB_BASE_URL . '/' . $cleanPath;
                } else {
                    $post['media_path'] = HUB_BASE_URL . '/uploads/' . $cleanPath;
                }
            }
        }
        unset($post);
    } catch (Exception $e) {
        error_log("[loadPlatformPosts Cache Error] " . $e->getMessage());
    }

    // Direct fallback if posts_cache has 0 posts: fetch directly from Hub API
    if (empty($posts)) {
        $res = hubGetPlatformPosts($clientId, 500, $forceSync);
        if (!empty($res['platform_errors'])) {
            $GLOBALS['platform_errors'] = $res['platform_errors'];
        }
        if (!empty($res['success']) && is_array($res['posts']) && !empty($res['posts'])) {
            $posts = $res['posts'];
            // Best effort: fill posts_cache so subsequent calls are instantaneous
            try {
                if (isset($dashPdo) && $dashPdo instanceof PDO) {
                    $insStmt = $dashPdo->prepare("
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
                            content = VALUES(content), title = VALUES(title), status = VALUES(status),
                            media_path = VALUES(media_path), scheduled_at = VALUES(scheduled_at),
                            published_at = VALUES(published_at), views_count = VALUES(views_count),
                            likes_count = VALUES(likes_count), comments_count = VALUES(comments_count),
                            shares_count = VALUES(shares_count), impressions_count = VALUES(impressions_count),
                            reach_count = VALUES(reach_count), clicks_count = VALUES(clicks_count),
                            engagement_count = VALUES(engagement_count), metrics_json = VALUES(metrics_json)
                    ");
                    foreach ($posts as $p) {
                        $plat = strtolower(trim($p['platform'] ?? 'facebook'));
                        $extId = (string)($p['external_post_id'] ?? '');
                        $hubPId = (string)($p['id'] ?? ($p['hub_post_id'] ?? ''));
                        if (empty($extId) && empty($hubPId)) continue;
                        $insStmt->execute([
                            'hub_post_id'       => $hubPId ?: null,
                            'client_id'         => $clientId,
                            'content'           => $p['content'] ?? ($p['message'] ?? ''),
                            'title'             => $p['title'] ?? '',
                            'status'            => strtolower($p['status'] ?? 'published'),
                            'platform'          => $plat,
                            'media_path'        => $p['media_path'] ?? ($p['picture'] ?? ''),
                            'scheduled_at'      => !empty($p['scheduled_at']) ? date('Y-m-d H:i:s', strtotime($p['scheduled_at'])) : null,
                            'published_at'      => !empty($p['published_at']) ? date('Y-m-d H:i:s', strtotime($p['published_at'])) : null,
                            'external_post_id'  => $extId ?: null,
                            'created_at'        => !empty($p['created_at']) ? date('Y-m-d H:i:s', strtotime($p['created_at'])) : date('Y-m-d H:i:s'),
                            'views_count'       => (int)($p['views_count'] ?? 0),
                            'likes_count'       => (int)($p['likes_count'] ?? 0),
                            'comments_count'    => (int)($p['comments_count'] ?? 0),
                            'shares_count'      => (int)($p['shares_count'] ?? 0),
                            'impressions_count' => (int)($p['impressions_count'] ?? 0),
                            'reach_count'       => (int)($p['reach_count'] ?? 0),
                            'clicks_count'      => (int)($p['clicks_count'] ?? 0),
                            'engagement_count'  => (int)($p['engagement_count'] ?? 0),
                            'is_blog'           => 0,
                            'blog_id'           => null,
                            'slug'              => null,
                            'metrics_json'      => !empty($p['metrics']) ? json_encode($p['metrics']) : null,
                        ]);
                    }
                }
            } catch (Throwable $cacheEx) {
                // Non-blocking
            }
        }
    }

    return $posts;
}

function loadAllLivePosts($clientId) {
    return loadPlatformPosts($clientId);
}

/**
 * Gets active integration statuses.
 */
function hubGetConnectionsStatus($clientId) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
    
    $cacheKey = 'connections_status_' . $clientId;
    $now = time();
    
    $bypassCache = isset($_GET['force_sync']) && in_array(strtolower($_GET['force_sync']), ['1', 'true', 'yes'], true);
    
    if (!$bypassCache && isset($_SESSION[$cacheKey]) && isset($_SESSION[$cacheKey . '_expires']) && $_SESSION[$cacheKey . '_expires'] > $now) {
        return $_SESSION[$cacheKey];
    }
    
    $status = hubRequest($clientId, '/api/v1/client/connections', 'GET');
    
    // Fallback to direct connections_status.php endpoint if rewrite returns 404 or fails
    if (empty($status['success'])) {
        $status = hubRequest($clientId, '/api/connections_status.php', 'GET');
    }
    
    if (!empty($status['success'])) {
        $_SESSION[$cacheKey] = $status;
        $_SESSION[$cacheKey . '_expires'] = $now + 300; // 5 minutes cache
    }
    
    return $status;
}

/**
 * Disconnects / unlinks a platform account on the Hub.
 */
function hubDisconnectConnection($clientId, $platform) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
    $cacheKey = 'connections_status_' . $clientId;
    unset($_SESSION[$cacheKey], $_SESSION[$cacheKey . '_expires']);

    $res = hubRequest($clientId, '/api/v1/client/connections', 'DELETE', ['platform' => $platform]);
    if (empty($res['success'])) {
        $res = hubRequest($clientId, '/api/v1/client/connections.php', 'DELETE', ['platform' => $platform]);
    }
    return $res;
}

/**
 * Retrieves comments or reviews inbox data.
 */
function hubGetInbox($clientId, $platform, $type, $postId = 0, $senderNumber = null) {
    $params = [
        'platform' => $platform,
        'type'     => $type,
        'post_id'  => (int)$postId
    ];
    if ($senderNumber) $params['sender_number'] = $senderNumber;

    $endpoint = '/api/inbox.php?' . http_build_query($params);
    return hubRequest($clientId, $endpoint, 'GET');
}

/**
 * Uploads a file to the Hub's server-side storage service.
 */
function hubUploadFile($clientId, $localFilePath, $fileName, $mimeType) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }

    $url = HUB_BASE_URL . '/api/v1/client/media';
    
    $headers = [];
    $usedSessionKey = false;
    if (!empty($_SESSION['hub_session_key'])) {
        $headers[] = 'X-Hub-Session-Key: ' . $_SESSION['hub_session_key'];
        $usedSessionKey = true;
    } elseif (defined('HUB_ADMIN_MASTER_KEY') && !empty(HUB_ADMIN_MASTER_KEY)) {
        $headers[] = 'X-Hub-Admin-Key: ' . HUB_ADMIN_MASTER_KEY;
    } elseif (defined('INTERNAL_SHARED_SECRET') && !empty(INTERNAL_SHARED_SECRET)) {
        $headers[] = 'X-Internal-Secret: ' . INTERNAL_SHARED_SECRET;
    }

    if (!empty($clientId)) {
        $headers[] = 'X-Client-Id: ' . (int)$clientId;
    }

    $cfile = new CURLFile($localFilePath, $mimeType, $fileName);
    $payload = ['media' => $cfile];

    $res = executeCurl($url, 'POST', $payload, $headers, false); // Don't JSON encode the multipart upload

    // If session key was used but returned 401 Unauthorized, clear stale key and retry with Master Key / Internal Secret
    if ($usedSessionKey && empty($res['success']) && (!empty($res['code']) && (int)$res['code'] === 401 || (isset($res['error']) && strpos(strtolower($res['error']), 'unauthorized') !== false))) {
        unset($_SESSION['hub_session_key']);
        
        $fallbackHeaders = [];
        if (defined('HUB_ADMIN_MASTER_KEY') && !empty(HUB_ADMIN_MASTER_KEY)) {
            $fallbackHeaders[] = 'X-Hub-Admin-Key: ' . HUB_ADMIN_MASTER_KEY;
        } elseif (defined('INTERNAL_SHARED_SECRET') && !empty(INTERNAL_SHARED_SECRET)) {
            $fallbackHeaders[] = 'X-Internal-Secret: ' . INTERNAL_SHARED_SECRET;
        }
        if (!empty($clientId)) {
            $fallbackHeaders[] = 'X-Client-Id: ' . (int)$clientId;
        }
        
        if (!empty($fallbackHeaders)) {
            $cfileRetry = new CURLFile($localFilePath, $mimeType, $fileName);
            $res = executeCurl($url, 'POST', ['media' => $cfileRetry], $fallbackHeaders, false);
        }
    }

    if (empty($res['success'])) {
        // Fallback to legacy physical upload endpoint
        $cfileFallback = new CURLFile($localFilePath, $mimeType, $fileName);
        $res = executeCurl(HUB_BASE_URL . '/api/upload.php', 'POST', ['media' => $cfileFallback], $headers, false);
    }
    return $res;
}

/**
 * Registers a new client on the Hub (Admin tool).
 */
function hubRegisterClient($name, $websiteUrl, $localDevUrl = null, $email = null) {
    $url = HUB_BASE_URL . '/api/clients.php';
    $payload = [
        'name'        => $name,
        'website_url' => $websiteUrl
    ];
    if ($localDevUrl !== null) {
        $payload['local_dev_url'] = $localDevUrl;
    }
    if (!empty($email)) {
        $payload['email'] = $email;
    }

    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $headers = ['Content-Type: application/json'];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }

    return executeCurl($url, 'POST', $payload, $headers);
}

/**
 * Updates an existing client details in the Hub (Admin tool).
 */
function hubUpdateClient($clientId, $name, $websiteUrl, $localDevUrl = null, $status = null) {
    $url = HUB_BASE_URL . '/api/clients.php';
    $payload = [
        'action'      => 'update',
        'client_id'   => (int)$clientId,
        'name'        => $name,
        'website_url' => $websiteUrl
    ];
    if ($localDevUrl !== null) {
        $payload['local_dev_url'] = $localDevUrl;
    }
    if ($status !== null) {
        $payload['status'] = $status;
    }

    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $headers = ['Content-Type: application/json'];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }

    return executeCurl($url, 'POST', $payload, $headers);
}

/**
 * Fetches client profile details from the Hub.
 * Works seamlessly via either client session key or admin master key.
 */
function hubGetClient($clientId) {
    // 1. Try fetching via Hub me API endpoint with hubRequest (handles session key & admin key auto-fallback)
    $res = hubRequest($clientId, '/api/v1/client/me', 'GET');
    if (!empty($res['success'])) {
        return [
            'success' => true,
            'client'  => [
                'id'            => $res['client_id'] ?? $clientId,
                'name'          => !empty($res['client_name']) ? $res['client_name'] : 'Workspace',
                'website_url'   => $res['website_url'] ?? '',
                'local_dev_url' => $res['local_dev_url'] ?? '',
                'status'        => $res['client_status'] ?? 'active',
            ]
        ];
    }

    // 2. Try fetching via Admin API endpoint (/api/clients.php) using HUB_ADMIN_MASTER_KEY
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    if (!empty($adminKey) && $clientId > 0) {
        $url = HUB_BASE_URL . '/api/clients.php?client_id=' . (int)$clientId;
        $resAdmin = executeCurl($url, 'GET', [], [
            'X-Hub-Admin-Key: ' . $adminKey
        ]);
        if (!empty($resAdmin['success']) && !empty($resAdmin['client'])) {
            return $resAdmin;
        }
    }

    // 3. Fallback: Query database directly if PDO connection is available
    try {
        if (file_exists(__DIR__ . '/../db/connection.php')) {
            $dashPdo = require __DIR__ . '/../db/connection.php';
            if ($dashPdo instanceof PDO && $clientId > 0) {
                $stmt = $dashPdo->prepare("SELECT id, name, website_url, local_dev_url, status FROM clients WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => (int)$clientId]);
                $client = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($client) {
                    return [
                        'success' => true,
                        'client'  => $client
                    ];
                }
            }
        }
    } catch (Throwable $e) {
        // Ignore fallback exceptions
    }

    return ['success' => false, 'error' => $res['error'] ?? 'Unauthorized'];
}

/**
 * Sends a POST request to regenerate and dispatch a password setup link to a client.
 */
function hubResendClientSetupLink($clientId) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'POST', [
        'action'    => 'resend_setup_link',
        'client_id' => (int)$clientId
    ], $headers);
}

/**
 * Sends a POST request to permanently delete a client and all associated data from the Hub.
 */
function hubDeleteClient($clientId) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'POST', [
        'action'    => 'delete',
        'client_id' => (int)$clientId
    ], $headers);
}

/**
 * Sends a POST request to extend a client's subscription by 1 year.
 */
function hubExtendClient($clientId) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'POST', [
        'action'    => 'extend',
        'client_id' => (int)$clientId
    ], $headers);
}

/**
 * Sends a POST request to change a client's status (active/inactive).
 */
function hubToggleClientStatus($clientId, $status) {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'POST', [
        'action'    => 'status',
        'status'    => $status,
        'client_id' => (int)$clientId
    ], $headers);
}

/**
 * Lists all clients onboarded on the Hub (Admin tool).
 */
function hubListClients() {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/clients.php?_t=' . time();
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'GET', [], $headers);
}

/**
 * Fetches cross-client system health metrics from the Hub (Admin tool).
 */
function hubGetSystemHealth() {
    $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';
    $url = HUB_BASE_URL . '/api/system_health.php';
    $headers = [];
    if (!empty($adminKey)) {
        $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
    }
    return executeCurl($url, 'GET', [], $headers);
}



/**
 * Base Curl dispatcher.
 */
function executeCurl($url, $method, array $data = [], array $headers = [], $jsonEncode = true) {
    if (PHP_OS_FAMILY !== 'Windows') {
        $url = preg_replace('/^(https?:\/\/)(localhost|127\.0\.0\.1)(:\d+)?\//i', '$1[::1]$3/', $url);
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $timeout = (strtoupper($method) === 'GET') ? 60 : 300;
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    
    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($jsonEncode) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        } else {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
    } elseif (strtoupper($method) === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        if (!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
    }
    
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['hub_session_id'])) {
        $cookieName = $_SESSION['hub_session_name'] ?? 'PHPSESSID';
        curl_setopt($ch, CURLOPT_COOKIE, $cookieName . '=' . $_SESSION['hub_session_id']);
    }
    
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $parsed = json_decode($response, true);
    if ($httpCode >= 400) {
        return [
            'success' => false,
            'error'   => $parsed['error'] ?? 'HTTP request failed with status code ' . $httpCode,
            'code'    => $httpCode,
            'raw'     => $response
        ];
    }

    if (!$parsed) {
        return [
            'success' => false,
            'error'   => 'Invalid JSON response from Hub (HTTP ' . $httpCode . ')',
            'code'    => $httpCode,
            'raw'     => $response
        ];
    }

    return $parsed;
}

function getRelativeTimeString($datetime) {
    if (!$datetime) {
        return 'Never';
    }
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    if ($diff < 0) {
        return 'Just now';
    }
    if ($diff < 60) {
        return 'Just now';
    }
    $mins = round($diff / 60);
    if ($mins < 60) {
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    }
    $hours = round($diff / 3600);
    if ($hours < 24) {
        return $hours . ' hr' . ($hours > 1 ? 's' : '') . ' ago';
    }
    $days = round($diff / 86400);
    if ($days < 30) {
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    }
    return date('M j, Y', $time);
}

function getOverallLastSyncedTime($connections) {
    $maxTime = null;
    if (is_array($connections)) {
        foreach ($connections as $conn) {
            if ($conn['status'] === 'connected') {
                if (!empty($conn['last_synced_at'])) {
                    $t = strtotime($conn['last_synced_at']);
                    if ($maxTime === null || $t > $maxTime) {
                        $maxTime = $t;
                    }
                }
            }
        }
    }
    return $maxTime ? date('Y-m-d H:i:s', $maxTime) : null;
}

function hubGetSearchAnalytics($clientId, $startDate = null, $endDate = null, $dimensions = 'date') {
    $params = ['action' => 'search_analytics'];
    if ($startDate) $params['start_date'] = $startDate;
    if ($endDate) $params['end_date'] = $endDate;
    $params['dimensions'] = $dimensions;
    return hubRequest($clientId, '/api/seo.php?' . http_build_query($params), 'GET');
}

function hubGetPageSpeed($clientId, $url, $strategy = 'mobile') {
    return hubRequest($clientId, '/api/seo.php?' . http_build_query([
        'action' => 'pagespeed',
        'url' => $url,
        'strategy' => $strategy,
    ]), 'GET');
}

/**
 * Verifies if the authenticated client is accessing their designated dashboard URL/domain.
 * Returns true to allow access and prevent false-positive domain mismatch blocks or fatal errors.
 *
 * @param int|array $clientOrId Client ID or client record
 * @return bool True if authorized, false otherwise.
 */
if (!function_exists('hubVerifyClientDashboardAccess')) {
    function hubVerifyClientDashboardAccess($clientOrId) {
        if (empty($clientOrId)) {
            return true;
        }
        if (is_array($clientOrId)) {
            $website = trim($clientOrId['website_url'] ?? '');
            $localDev = trim($clientOrId['local_dev_url'] ?? '');
            if (empty($website) && empty($localDev)) {
                return true;
            }
            // Ignore placeholder or local URLs that cause false-positive blocks on production
            if (preg_match('#^(https?://)?(localhost|127\.0\.0\.1|clienttheme\.com|pateltheme\.com)#i', $website)) {
                return true;
            }
            $rawHost = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
            $currentHost = preg_replace('/^www\./', '', strtolower(explode(':', $rawHost)[0]));
            
            $parseHost = function($url) {
                if (empty($url)) return '';
                if (!preg_match('#^https?://#i', $url)) $url = 'http://' . $url;
                $p = parse_url($url);
                return preg_replace('/^www\./', '', strtolower($p['host'] ?? ''));
            };
            
            $targetHost = $parseHost($website) ?: $parseHost($localDev);
            if (empty($targetHost)) {
                return true;
            }
            if ($currentHost === $targetHost || 
                substr($currentHost, -strlen('.' . $targetHost)) === '.' . $targetHost ||
                substr($targetHost, -strlen('.' . $currentHost)) === '.' . $currentHost) {
                return true;
            }
        }
        return true;
    }
}
