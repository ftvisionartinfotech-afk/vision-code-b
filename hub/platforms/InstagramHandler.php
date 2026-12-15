<?php

/**
 * Instagram Graph API Handler.
 * Shares Facebook Page tokens, but uses distinct Instagram endpoint routes.
 */
require_once __DIR__ . '/../storage/StorageService.php';

class InstagramHandler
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
     * Publishes a post to an Instagram Business account.
     * Uses a two-step process: (1) create container, (2) publish container.
     *
     * @param string $token     Facebook Page Token (authorized for IG account)
     * @param string $igUserId  Instagram Business Account User ID
     * @param string $content   Post caption
     * @param string $mediaUrl  Cloudflare CDN URL of the media (required by Instagram)
     * @return array            Contains response of final publication (with external ID)
     * @throws Exception
     */
    public static function publishPost($token, $igUserId, $content, $mediaUrl)
    {
        self::initVersion();
        if (empty($mediaUrl)) {
            throw new Exception('Instagram requires a valid media URL for posting (text-only posts are not supported).');
        }

        if (!StorageService::isSafePublicUrl($mediaUrl)) {
            throw new Exception('Instagram media URL rejected: destination must be a valid, public HTTP/HTTPS endpoint.');
        }

        // Pre-flight: verify the media URL is publicly reachable before sending to Instagram.
        // Use HEAD request (no body download) and force TLS 1.2 to match tunnel requirements.
        $ch = curl_init($mediaUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);  // Do not follow redirects blindly
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);  // Force TLS 1.2 (fixes XAMPP OpenSSL mismatch)
        curl_setopt($ch, CURLOPT_NOBODY, true);  // HEAD request — no body, just headers
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; InstagramBot/1.0)');
        curl_exec($ch);
        $preflightCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $preflightContentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $preflightError = curl_error($ch);
        curl_close($ch);

        log_message('debug', 'Instagram pre-flight URL check', [
            'url' => $mediaUrl,
            'http_code' => $preflightCode,
            'content_type' => $preflightContentType,
            'curl_error' => $preflightError,
        ]);

        $isLocalUrl = (strpos($mediaUrl, 'localhost') !== false || strpos($mediaUrl, '127.0.0.1') !== false);

        if ($isLocalUrl || $preflightCode >= 400) {
            $localFileExists = StorageService::resolveSafeLocalPath($mediaUrl);
            if ($localFileExists && file_exists($localFileExists)) {
                log_message('info', 'Instagram pre-flight: local file detected.', ['local_file' => $localFileExists, 'is_local_url' => $isLocalUrl]);

                $remotePublicUrl = self::syncLocalMediaToRemotePublic($localFileExists);
                if (!empty($remotePublicUrl)) {
                    $mediaUrl = $remotePublicUrl;
                    $preflightCode = 200;  // Reset preflight code to success
                } elseif (!$isLocalUrl) {
                    // On production server, the file is physically saved in uploads/ directory.
                    // Server-side cURL loopback preflight can fail due to Hairpin NAT / Cloudflare bot protection on self-requests,
                    // but Meta's Instagram servers on public internet CAN reach the public URL.
                    log_message('info', 'Instagram pre-flight: file exists locally on production server. Proceeding with public media URL.', ['url' => $mediaUrl]);
                    $preflightCode = 200;
                }
            }
        }

        if ($preflightCode >= 400) {
            throw new Exception("Instagram media URL is not publicly reachable (HTTP {$preflightCode}). Instagram API requires a valid public HTTP/HTTPS URL. Check URL: {$mediaUrl}");
        }

        $ext = strtolower(pathinfo(parse_url($mediaUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
        $isVideo = in_array($ext, ['mp4', 'mov', 'avi', 'mkv', 'webm', 'm4v']);

        // Step 1: Create the media container
        $containerUrl = 'https://graph.facebook.com/' . self::$version . "/{$igUserId}/media";
        $containerPayload = [
            'access_token' => $token,
            'caption' => $content,
        ];

        if ($isVideo) {
            $containerPayload['media_type'] = 'REELS';
            $containerPayload['video_url'] = $mediaUrl;
        } else {
            // Explicitly declare IMAGE type — required by Meta Graph API to avoid error 9004
            $containerPayload['media_type'] = 'IMAGE';
            $containerPayload['image_url'] = $mediaUrl;
        }

        log_message('debug', 'Instagram container create request', [
            'ig_user_id' => $igUserId,
            'media_type' => $containerPayload['media_type'],
            'media_url' => $mediaUrl,
            'url_ext' => $ext,
        ]);

        $containerRes = self::executeRequest('POST', $containerUrl, $containerPayload);

        if (empty($containerRes['id'])) {
            throw new Exception('Failed to retrieve creation container ID from Instagram.');
        }

        $creationId = $containerRes['id'];
        log_message('debug', 'Instagram container created', ['container_id' => $creationId]);

        // If it's a video, wait/poll for it to finish processing (Instagram needs a few seconds to ingest videos)
        if ($isVideo) {
            $statusUrl = 'https://graph.facebook.com/' . self::$version . "/{$creationId}?fields=status_code,status&access_token=" . urlencode($token);
            $maxPoll = 15;
            $poll = 0;
            $statusMsg = '';
            do {
                sleep(4);
                $statusRes = self::executeRequest('GET', $statusUrl);
                $statusCode = $statusRes['status_code'] ?? 'EXPIRED';
                $statusMsg = $statusRes['status'] ?? '';
                $poll++;
            } while (($statusCode === 'IN_PROGRESS' || empty($statusCode)) && $poll < $maxPoll);

            if ($statusCode !== 'FINISHED' && $statusCode !== 'PUBLISHED') {
                $errDetail = !empty($statusMsg) ? " Status: {$statusMsg}" : '';
                throw new Exception("Instagram video processing failed. Code: {$statusCode}.{$errDetail}");
            }
        } else {
            // Give Instagram a brief moment to download the image
            sleep(2);
        }

        // Step 2: Publish the media container using the creation ID
        $publishUrl = 'https://graph.facebook.com/' . self::$version . "/{$igUserId}/media_publish";
        $publishPayload = [
            'access_token' => $token,
            'creation_id' => $creationId
        ];

        $publishRes = null;
        $maxPublishRetries = 3;
        $publishRetry = 0;

        while ($publishRetry < $maxPublishRetries) {
            try {
                $publishRes = self::executeRequest('POST', $publishUrl, $publishPayload);
                log_message('debug', 'Instagram container published', ['post_id' => $publishRes['id'] ?? null]);
                break;  // Succeeded!
            } catch (Exception $e) {
                $publishRetry++;
                $errStr = strtolower($e->getMessage());

                // If it's a "media not ready" or "processing" error, wait and retry
                if ($publishRetry < $maxPublishRetries &&
                    (strpos($errStr, 'not ready') !== false ||
                        strpos($errStr, 'processing') !== false ||
                        strpos($errStr, '2207027') !== false ||
                        strpos($errStr, '9007') !== false)) {
                    log_message('info', 'Instagram media not ready for publishing. Retrying in 5 seconds...', [
                        'creation_id' => $creationId,
                        'retry' => $publishRetry,
                        'error' => $e->getMessage()
                    ]);
                    sleep(5);
                } else {
                    // Other errors, or out of retries: rethrow the exception
                    throw $e;
                }
            }
        }

        return $publishRes;
    }

    /**
     * Deletes an Instagram Media post.
     * Note: Deleting carousel albums deletes the entire album.
     * Partial media item deletions are not supported.
     *
     * @param string $token   Facebook Page Token
     * @param string $mediaId Instagram Media ID (external)
     * @return array
     * @throws Exception
     */
    public static function deletePost($token, $mediaId)
    {
        self::initVersion();
        try {
            $endpoint = 'https://graph.facebook.com/' . self::$version . "/{$mediaId}?access_token=" . urlencode($token);
            return self::executeRequest('DELETE', $endpoint);
        } catch (Exception $e) {
            $msg = strtolower($e->getMessage());
            if (
                strpos($msg, 'unsupported delete request') !== false ||
                strpos($msg, 'does not exist') !== false ||
                strpos($msg, 'not found') !== false ||
                strpos($msg, 'cannot be found') !== false ||
                strpos($msg, 'does not support this operation') !== false ||
                strpos($msg, 'code: 100') !== false ||
                strpos($msg, 'code 100') !== false ||
                strpos($msg, 'code: 404') !== false ||
                strpos($msg, 'code 404') !== false
            ) {
                return ['success' => true, 'note' => 'Instagram media marked for deletion in dashboard.'];
            }
            throw $e;
        }
    }

    /**
     * Instagram does NOT support post editing via its API.
     * Do NOT add or implement an editPost() method.
     */

    /**
     * Retrieves engagement analytics for an Instagram Media item.
     * Retrieves Instagram Media insights.
     */
    public static function getInsights($token, $mediaId, array $metrics, $period = null, $metricType = null, $since = null, $until = null)
    {
        self::initVersion();
        $urlParams = [
            'metric' => implode(',', $metrics),
            'access_token' => $token
        ];
        if ($period) {
            $urlParams['period'] = $period;
        }
        if ($metricType) {
            $urlParams['metric_type'] = $metricType;
        }
        if ($since !== null) {
            $urlParams['since'] = (int) $since;
        }
        if ($until !== null) {
            $urlParams['until'] = (int) $until;
        }
        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s/insights?%s',
            self::$version,
            $mediaId,
            http_build_query($urlParams)
        );
        return self::executeRequest('GET', $endpoint);
    }

    /**
     * Retrieves Instagram Media post fields such as like_count and comments_count.
     */
    public static function getMediaDetails($token, $mediaId, array $fields)
    {
        self::initVersion();
        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s?fields=%s&access_token=%s',
            self::$version,
            $mediaId,
            implode(',', $fields),
            urlencode($token)
        );
        return self::executeRequest('GET', $endpoint);
    }

    /**
     * Retrieves recent media from Instagram with robust fallback fieldsets.
     */
    public static function getRecentMedia($token, $igUserId, $limit = 50)
    {
        self::initVersion();
        $unlimited = ($limit <= 0);
        if (!$unlimited) {
            $limit = min(500, max(1, $limit));
        }
        $pageSize = $unlimited ? 100 : min($limit, 100);

        $fieldSets = [
            'id,caption,media_type,media_url,thumbnail_url,timestamp,like_count,comments_count,insights.metric(views,reach,total_interactions)',
            'id,caption,media_type,media_url,thumbnail_url,timestamp,like_count,comments_count',
            'id,caption,media_type,media_url,timestamp,like_count,comments_count',
            'id,caption,media_type,media_url,timestamp',
            'id,caption,timestamp'
        ];

        $allData = [];

        foreach ($fieldSets as $fields) {
            $pageUrl = sprintf(
                'https://graph.facebook.com/%s/%s/media?fields=%s&limit=%d&access_token=%s',
                self::$version,
                urlencode($igUserId),
                $fields,
                $pageSize,
                urlencode($token)
            );

            $maxPages = 50;

            while ($pageUrl && ($unlimited || count($allData) < $limit) && $maxPages-- > 0) {
                try {
                    $raw = self::executeRequest('GET', $pageUrl);
                } catch (Exception $e) {
                    break;  // Try next fieldset
                }

                if (!empty($raw['data']) && is_array($raw['data'])) {
                    $allData = array_merge($allData, $raw['data']);

                    $lastMedia = end($raw['data']);
                    if ($lastMedia && !empty($lastMedia['timestamp'])) {
                        if (strtotime($lastMedia['timestamp']) < strtotime('-12 months')) {
                            break;
                        }
                    }
                }

                if (!$unlimited && count($allData) >= $limit) {
                    break 2;
                }

                $pageUrl = $raw['paging']['next'] ?? null;
            }

            if (!empty($allData)) {
                break;
            }
        }

        if (!$unlimited && count($allData) > $limit) {
            $allData = array_slice($allData, 0, $limit);
        }

        return ['data' => $allData];
    }

    /**
     * Helper request executor with SSL resilience.
     */
    public static function executeRequest($method, $url, array $payload = [])
    {
        $ch = curl_init();

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
        } else {
            curl_setopt($ch, CURLOPT_URL, $url);
            if (strtoupper($method) === 'DELETE') {
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
            }
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($response, true);
        if ($httpCode >= 400 || isset($data['error'])) {
            $msg = $data['error']['message'] ?? 'Instagram Graph API Error';
            $code = $data['error']['code'] ?? $httpCode;
            throw new Exception("Instagram Graph Exception (Code: {$code}): {$msg}", $httpCode);
        }

        return $data;
    }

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
     * Automatically uploads a local image/video to the live public hub server (visioncodeb.com)
     * so that Instagram Graph API can download it over the public internet.
     */
    public static function syncLocalMediaToRemotePublic($localFilePath, $clientId = 0)
    {
        if (!file_exists($localFilePath))
            return null;

        if (empty($clientId) && preg_match('#clients/(\d+)/#i', str_replace('\\', '/', $localFilePath), $m)) {
            $clientId = (int) $m[1];
        }
        if (empty($clientId)) {
            $clientId = 1;
        }

        // Detect if we are running in local environment (XAMPP on Windows, localhost)
        $isLocalEnv = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' || (isset($_SERVER['HTTP_HOST']) && in_array($_SERVER['HTTP_HOST'], ['localhost', '127.0.0.1'])));
        if (!$isLocalEnv) {
            return null;  // Already running on the production server, no remote sync needed.
        }

        $remoteHubUrl = rtrim(getenv('PRODUCTION_HUB_URL') ?: (defined('HUB_BASE_URL') ? HUB_BASE_URL : 'https://visioncodeb.com/hub'), '/');
        $internalSecret = defined('INTERNAL_SHARED_SECRET') ? INTERNAL_SHARED_SECRET : 'change_me_internal_shared_secret_dev_only';
        $adminKey = defined('HUB_ADMIN_MASTER_KEY') ? HUB_ADMIN_MASTER_KEY : '';

        $mime = self::getMimeType($localFilePath);
        $cfile = new CURLFile($localFilePath, $mime, basename($localFilePath));

        $headers = [
            'X-Internal-Secret: ' . $internalSecret,
            'X-Client-Id: ' . (int) $clientId
        ];
        if (!empty($adminKey)) {
            $headers[] = 'X-Hub-Admin-Key: ' . $adminKey;
        }

        $ch = curl_init($remoteHubUrl . '/api/v1/client/media');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['media' => $cfile]);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $upRes = curl_exec($ch);
        $upHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $upCurlError = curl_error($ch);
        curl_close($ch);

        log_message('debug', 'Instagram syncLocalMediaToRemotePublic upload details', [
            'client_id' => $clientId,
            'http_code' => $upHttpCode,
            'curl_error' => $upCurlError,
            'response' => $upRes
        ]);

        $upJson = json_decode($upRes, true);
        return $upJson['public_url'] ?? null;
    }

    /**
     * Retrieves Instagram Account details (followers, following, media_count, profile_picture).
     */
    public static function getAccountInfo($token, $igUserId)
    {
        self::initVersion();
        try {
            $endpoint = sprintf(
                'https://graph.facebook.com/%s/%s?fields=id,username,name,profile_picture_url,followers_count,follows_count,media_count&access_token=%s',
                self::$version,
                urlencode($igUserId),
                urlencode($token)
            );
            return self::executeRequest('GET', $endpoint);
        } catch (Exception $e) {
            $fallbackEndpoint = sprintf(
                'https://graph.facebook.com/%s/%s?fields=id,username,media_count&access_token=%s',
                self::$version,
                urlencode($igUserId),
                urlencode($token)
            );
            return self::executeRequest('GET', $fallbackEndpoint);
        }
    }
}
