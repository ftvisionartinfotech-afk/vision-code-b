<?php

/**
 * Facebook Graph API Handler.
 */
class FacebookHandler
{
    private static $version = null;

    private static function initVersion()
    {
        if (self::$version === null) {
            $platforms = require __DIR__ . '/../config/platforms.php';
            self::$version = $platforms['facebook']['graph_api_version'] ?? 'v22.0';
        }
    }

    /**
     * Publishes a post to a Facebook Page.
     * Can handle text-only, photo, or video posts.
     *
     * @param string $token     Page access token
     * @param string $pageId    Facebook Page ID
     * @param string $content   Text content / caption
     * @param string $mediaUrl  Cloudflare CDN url of the media file (optional)
     * @return array            Contains response array (including platform post 'id')
     * @throws Exception
     */
    private static function getMimeType($filePath)
    {
        $mime = function_exists('mime_content_type') ? @mime_content_type($filePath) : null;
        if ($mime && (strpos($mime, 'image/') === 0 || strpos($mime, 'video/') === 0)) {
            return $mime;
        }
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $map = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'avi' => 'video/x-msvideo',
        ];
        return $map[$ext] ?? 'image/jpeg';
    }

    /**
     * Publishes a post (text, image, or video) to a Facebook Page.
     *
     * @param string      $token         Page access token
     * @param string      $pageId        Facebook Page ID
     * @param string      $content       Post message/description text
     * @param string|null $mediaUrl      Public absolute HTTP/HTTPS URL of image/video
     * @param string|null $localFilePath Absolute path on local disk if available
     * @return array            Contains response array (including platform post 'id')
     * @throws Exception
     */
    public static function publishPost($token, $pageId, $content, $mediaUrl = null, $localFilePath = null)
    {
        self::initVersion();
        $targetPageId = (!empty($pageId) && $pageId !== 'me') ? $pageId : 'me';
        if (strpos($targetPageId, '_') !== false) {
            $parts = explode('_', $targetPageId);
            $targetPageId = end($parts);
        }
        $endpoint = 'https://graph.facebook.com/' . self::$version . "/{$targetPageId}/";
        $payload = ['access_token' => $token];

        if (!$localFilePath && $mediaUrl) {
            $localFilePath = StorageService::resolveSafeLocalPath($mediaUrl);
        }

        // If mediaUrl is a localhost/127.0.0.1 URL or local file, sync to live public storage for Facebook Graph API
        $isLocalUrl = (!empty($mediaUrl) && (strpos($mediaUrl, 'localhost') !== false || strpos($mediaUrl, '127.0.0.1') !== false));
        if (($isLocalUrl || empty($mediaUrl)) && $localFilePath && file_exists($localFilePath)) {
            $remotePublicUrl = self::syncLocalMediaToRemotePublic($localFilePath);
            if (!empty($remotePublicUrl)) {
                $mediaUrl = $remotePublicUrl;
            }
        }

        if ($mediaUrl || ($localFilePath && file_exists($localFilePath))) {
            $targetFile = $localFilePath ?: $mediaUrl;
            $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
            $isVid = in_array($ext, ['mp4', 'mov', 'avi', 'mpeg', 'mkv', 'webm', 'm4v']);

            if ($isVid) {
                if ($mediaUrl && strpos($mediaUrl, 'localhost') === false && strpos($mediaUrl, '127.0.0.1') === false) {
                    $endpoint .= 'videos';
                    $payload['file_url'] = $mediaUrl;
                } elseif ($localFilePath && file_exists($localFilePath)) {
                    $endpoint = 'https://graph-video.facebook.com/' . self::$version . "/{$targetPageId}/videos";
                    $mime = self::getMimeType($localFilePath);
                    $payload['source'] = new CURLFile($localFilePath, $mime, basename($localFilePath));
                } else {
                    $endpoint .= 'videos';
                    $payload['file_url'] = $mediaUrl;
                }
                $payload['description'] = $content;
            } else {
                if ($mediaUrl && strpos($mediaUrl, 'localhost') === false && strpos($mediaUrl, '127.0.0.1') === false) {
                    $endpoint .= 'photos';
                    $payload['url'] = $mediaUrl;
                } elseif ($localFilePath && file_exists($localFilePath)) {
                    $endpoint = 'https://graph.facebook.com/' . self::$version . "/{$targetPageId}/photos";
                    $mime = self::getMimeType($localFilePath);
                    $payload['source'] = new CURLFile($localFilePath, $mime, basename($localFilePath));
                } else {
                    $endpoint .= 'photos';
                    $payload['url'] = $mediaUrl;
                }
                $payload['message'] = $content;
            }
        } else {
            $endpoint .= 'feed';
            $payload['message'] = $content;
        }

        return self::executeRequest('POST', $endpoint, $payload);
    }

    /**
     * Automatically uploads a local image/video to the live public hub server (visioncodeb.com)
     * so that Facebook Graph API can download it over the public internet.
     */
    private static function syncLocalMediaToRemotePublic($localFilePath)
    {
        if (!file_exists($localFilePath))
            return null;

        // Detect if we are running in local environment (XAMPP on Windows, localhost)
        $isLocalEnv = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' || (isset($_SERVER['HTTP_HOST']) && in_array($_SERVER['HTTP_HOST'], ['localhost', '127.0.0.1'])));
        if (!$isLocalEnv) {
            return null;  // Already running on the production server, no remote sync needed.
        }

        $remoteHubUrl = rtrim(getenv('PRODUCTION_HUB_URL') ?: (defined('HUB_BASE_URL') ? HUB_BASE_URL : ''), '/');
        $internalSecret = defined('INTERNAL_SHARED_SECRET') ? INTERNAL_SHARED_SECRET : 'change_me_internal_shared_secret_dev_only';

        $mime = self::getMimeType($localFilePath);
        $cfile = new CURLFile($localFilePath, $mime, basename($localFilePath));

        $ch = curl_init($remoteHubUrl . '/api/v1/client/media');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['media' => $cfile]);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'X-Internal-Secret: ' . $internalSecret,
            'X-Client-Id: 5'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $upRes = curl_exec($ch);
        $upHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $upCurlError = curl_error($ch);
        curl_close($ch);

        log_message('debug', 'Facebook syncLocalMediaToRemotePublic upload details', [
            'http_code' => $upHttpCode,
            'curl_error' => $upCurlError,
            'response' => $upRes
        ]);

        $upJson = json_decode($upRes, true);
        return $upJson['public_url'] ?? null;
    }

    /**
     * /**
     * Deletes a Facebook Page post.
     *
     * @param string $token  Page access token
     * @param string $postId Facebook Post ID (external)
     * @return array
     * @throws Exception
     */
    public static function deletePost($token, $postId)
    {
        self::initVersion();
        $targetIds = [];
        // 1. Try full composite post ID first (standard for Page posts in v22.0)
        $targetIds[] = trim((string)$postId);
        if (strpos($postId, '_') !== false) {
            // 2. Fallback to short object ID if composite ID is not recognized
            $targetIds[] = substr($postId, strrpos($postId, '_') + 1);
        }

        $lastEx = null;
        $deleted = false;
        $uniqueIds = array_unique(array_filter($targetIds));

        foreach ($uniqueIds as $tgt) {
            try {
                $endpoint = 'https://graph.facebook.com/' . self::$version . "/{$tgt}?access_token=" . urlencode($token);
                $res = self::executeRequest('DELETE', $endpoint);
                if (!empty($res['success']) || $res === true || (is_array($res) && !isset($res['error']))) {
                    $deleted = true;
                    $lastEx = null;
                    break;
                }
            } catch (Exception $e) {
                $lastEx = $e;
                $msg = strtolower($e->getMessage());
                // If it indicates the post was already deleted or doesn't exist, continue trying or mark deleted
                if (
                    strpos($msg, 'does not exist') !== false ||
                    strpos($msg, 'not found') !== false ||
                    strpos($msg, 'cannot be found') !== false ||
                    strpos($msg, 'code: 404') !== false ||
                    strpos($msg, 'code 404') !== false
                ) {
                    $deleted = true;
                }
            }
        }
        if (!$deleted && $lastEx) {
            // If the error means it's already removed on Facebook, treat as success so dashboard can prune it
            $msg = strtolower($lastEx->getMessage());
            if (
                strpos($msg, 'does not exist') !== false ||
                strpos($msg, 'not found') !== false ||
                strpos($msg, 'cannot be found') !== false ||
                strpos($msg, 'code: 100') !== false ||
                strpos($msg, 'code 100') !== false ||
                strpos($msg, 'code: 404') !== false ||
                strpos($msg, 'code 404') !== false
            ) {
                return ['success' => true, 'note' => 'Post was already removed on Facebook.'];
            }
            throw $lastEx;
        }
        return ['success' => true];
    }

    /**
     * Retrieves engagement/performance insights for a Facebook Page or Post.
     *
     * @param string $token   Page access token
     * @param string $targetId Page ID or Post ID
     * @param array  $metrics Array of metric names
     * @return array
     * @throws Exception
     */
    public static function getInsights($token, $targetId, array $metrics, $period = null)
    {
        self::initVersion();
        $urlParams = [
            'metric' => implode(',', $metrics),
            'access_token' => $token
        ];
        if ($period) {
            $urlParams['period'] = $period;
        }
        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s/insights?%s',
            self::$version,
            $targetId,
            http_build_query($urlParams)
        );
        return self::executeRequest('GET', $endpoint);
    }

    /**
     * Retrieves Facebook Page profile info (followers count, fans count).
     * Uses /me endpoint with a Page access token — /me resolves to the Page,
     * matching the same pattern used by getRecentPosts().
     */
    /**
     * Retrieves Facebook Page profile info (followers count, fans count).
     * Attempts Page ID endpoint first, falling back to /me and simpler field sets.
     */
    public static function getAccountInfo($token, $pageId = null)
    {
        self::initVersion();
        $targetId = (!empty($pageId) && $pageId !== 'me') ? explode('_', (string)$pageId)[0] : 'me';
        $targets = array_unique([$targetId, 'me']);
        $fieldSets = [
            'followers_count,fan_count,name',
            'fan_count,name',
            'name'
        ];

        foreach ($targets as $tgt) {
            foreach ($fieldSets as $fields) {
                try {
                    $endpoint = sprintf(
                        'https://graph.facebook.com/%s/%s?fields=%s&access_token=%s',
                        self::$version,
                        $tgt,
                        $fields,
                        urlencode($token)
                    );
                    $res = self::executeRequest('GET', $endpoint);
                    if (!empty($res) && is_array($res) && (isset($res['name']) || isset($res['followers_count']) || isset($res['fan_count']))) {
                        return $res;
                    }
                } catch (Exception $e) {
                    // Try next fieldset / target
                }
            }
        }
        return [];
    }

    /**
     * Retrieves page-level insights via /{pageId}/insights and /me/insights.
     * Queries metrics with individual error isolation so a single unsupported
     * metric will not cause the entire insights request to fail.
     *
     * @param string      $token   Page access token
     * @param array       $metrics Array of metric names
     * @param string      $period  Period (e.g. 'day', 'week', 'month')
     * @param string|null $pageId  Facebook Page ID
     * @return array
     */
    public static function getPageInsights($token, array $metrics, $period = 'day', $pageId = null)
    {
        self::initVersion();
        $targetId = (!empty($pageId) && $pageId !== 'me') ? explode('_', (string)$pageId)[0] : 'me';
        $targets = array_unique([$targetId, 'me']);
        $combinedData = [];

        foreach ($metrics as $metric) {
            foreach ($targets as $tgt) {
                try {
                    $urlParams = [
                        'metric'       => $metric,
                        'period'       => $period,
                        'access_token' => $token
                    ];
                    $endpoint = sprintf(
                        'https://graph.facebook.com/%s/%s/insights?%s',
                        self::$version,
                        $tgt,
                        http_build_query($urlParams)
                    );
                    $res = self::executeRequest('GET', $endpoint);
                    if (!empty($res['data']) && is_array($res['data'])) {
                        foreach ($res['data'] as $item) {
                            $combinedData[] = $item;
                        }
                        break; // Successfully fetched this metric
                    }
                } catch (Exception $mEx) {
                    // Try fallback target
                }
            }
        }
        return ['data' => $combinedData];
    }

    /**
     * Retrieves basic post details including likes/comments/shares counts.
     *
     * @param string $token Page access token
     * @param string $postId Facebook Post ID
     * @param array  $fields Fields to request (comma separated will be joined)
     * @return array
     * @throws Exception
     */
    public static function getPostDetails($token, $postId, array $fields = [])
    {
        self::initVersion();
        $fieldsStr = !empty($fields) ? implode(',', $fields) : 'id,message,shares,attachments,full_picture,created_time,permalink_url,likes.summary(true).limit(0),comments.summary(true).limit(0)';
        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s?fields=%s&access_token=%s',
            self::$version,
            $postId,
            $fieldsStr,
            urlencode($token)
        );
        return self::executeRequest('GET', $endpoint);
    }

    /**
     * Fetch engagement counts (likes, comments, shares) for a post.
     *
     * @param string $token Page access token
     * @param string $postId Facebook Post ID
     * @return array
     * @throws Exception
     */
    public static function getEngagementCounts($token, $postId)
    {
        self::initVersion();
        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s?fields=likes.summary(true).limit(0),comments.summary(true).limit(0),shares&access_token=%s',
            self::$version,
            $postId,
            urlencode($token)
        );
        $response = self::executeRequest('GET', $endpoint);
        return [
            'likes' => $response['likes']['summary']['total_count'] ?? 0,
            'comments' => $response['comments']['summary']['total_count'] ?? 0,
            'shares' => $response['shares']['count'] ?? 0,
        ];
    }

    /**
     * Retrieves recent posts from Page feed with robust fallbacks across
     * target Page ID, /me endpoint, /posts, /feed, and fallback field sets.
     */
    public static function getRecentPosts($token, $pageId = null, $limit = 50)
    {
        self::initVersion();
        $unlimited = ($limit <= 0);
        if (!$unlimited) {
            $limit = min(500, max(1, $limit));
        }
        $pageSize = $unlimited ? 100 : min($limit, 100);
        $targetId = (!empty($pageId) && $pageId !== 'me') ? explode('_', (string)$pageId)[0] : 'me';
        $targets = array_unique([$targetId, 'me']);

        $fieldSets = [
            'id,message,created_time,attachments,full_picture,permalink_url,shares,likes.summary(true).limit(0),comments.summary(true).limit(0)',
            'id,message,created_time,attachments,full_picture,permalink_url,shares',
            'id,message,created_time,permalink_url'
        ];

        $subpaths = ['posts', 'feed'];
        $allData = [];

        foreach ($targets as $tgt) {
            foreach ($subpaths as $subpath) {
                foreach ($fieldSets as $fields) {
                    $pageUrl = 'https://graph.facebook.com/' . self::$version . "/{$tgt}/{$subpath}?fields={$fields}&limit={$pageSize}&access_token=" . urlencode($token);
                    $maxPages = 20;

                    while ($pageUrl && ($unlimited || count($allData) < $limit) && $maxPages-- > 0) {
                        try {
                            $raw = self::executeRequest('GET', $pageUrl);
                        } catch (Exception $e) {
                            break; // Try next fieldset or endpoint
                        }

                        if (!empty($raw['data']) && is_array($raw['data'])) {
                            $allData = array_merge($allData, $raw['data']);
                            $lastPost = end($raw['data']);
                            if ($lastPost && !empty($lastPost['created_time'])) {
                                if (strtotime($lastPost['created_time']) < strtotime('-12 months')) {
                                    break;
                                }
                            }
                        }

                        if (!$unlimited && count($allData) >= $limit) {
                            break 4;
                        }

                        $pageUrl = $raw['paging']['next'] ?? null;
                    }

                    if (!empty($allData)) {
                        break 3;
                    }
                }
            }
        }

        if (!$unlimited && count($allData) > $limit) {
            $allData = array_slice($allData, 0, $limit);
        }

        return ['data' => $allData];
    }

    /**
     * Shared helper to handle cURL requests.
     */
    public static function executeRequest($method, $url, array $payload = [])
    {
        $ch = curl_init();

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);

            $hasFile = false;
            foreach ($payload as $val) {
                if ($val instanceof CURLFile) {
                    $hasFile = true;
                    break;
                }
            }

            if ($hasFile) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
            }
        } else {
            // GET, DELETE
            curl_setopt($ch, CURLOPT_URL, $url);
            if (strtoupper($method) === 'DELETE') {
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
            }
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($response, true);

        if ($httpCode >= 400 || isset($data['error'])) {
            $msg = $data['error']['message'] ?? 'Unknown Graph API Error';
            $code = $data['error']['code'] ?? $httpCode;
            throw new Exception("Facebook Graph API Exception (Code: {$code}): {$msg}", $httpCode);
        }

        return $data;
    }
}
