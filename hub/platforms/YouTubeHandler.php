<?php

/**
 * YouTube API Handler.
 * Interacts with YouTube Data API v3 and YouTube Analytics API.
 */
class YouTubeHandler
{
    private static $analyticsApiDisabled = false;
    /**
     * Upload a video using YouTube's Resumable Upload protocol.
     * Quota Cost: 1600 units (1600 units for insert).
     *
     * @param string $token     Google access token
     * @param string $mediaPath Local absolute path of the video file
     * @param string $title     Video title
     * @param string $desc      Video description
     * @return array            Contains video ID on success
     * @throws Exception
     */
    public static function uploadVideo($token, $mediaPath, $title, $desc, $privacyStatus = null)
    {
        if (!file_exists($mediaPath)) {
            throw new Exception("Local video file not found at: {$mediaPath}");
        }

        $validStatuses = ['public', 'private', 'unlisted'];
        if (empty($privacyStatus) || !in_array(strtolower((string)$privacyStatus), $validStatuses, true)) {
            $privacyStatus = 'public';
        }
        $privacyStatus = strtolower((string)$privacyStatus);

        $fileSize = filesize($mediaPath);

        // Step 1: Initiate resumable session
        $initUrl = 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status';

        $cleanTitle = !empty($title) ? trim($title) : trim(mb_strimwidth(strip_tags((string)$desc), 0, 95, '...'));
        if (empty($cleanTitle)) {
            $cleanTitle = 'Video Post ' . date('Y-m-d H:i');
        }

        $metadata = [
            'snippet' => [
                'title' => $cleanTitle,
                'description' => (string)$desc,
                'categoryId' => '22'  // People & Blogs default
            ],
            'status' => [
                'privacyStatus' => $privacyStatus
            ]
        ];

        $ch = curl_init($initUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($metadata));
        curl_setopt($ch, CURLOPT_HEADER, true);  // We need headers to extract the Location URI
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json; charset=UTF-8',
            'X-Upload-Content-Type: video/*',
            'X-Upload-Content-Length: ' . $fileSize
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200 || !empty($curlErr)) {
            // Retry with SSL verification fallback for local Windows environments
            $ch2 = curl_init($initUrl);
            curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch2, CURLOPT_POST, true);
            curl_setopt($ch2, CURLOPT_POSTFIELDS, json_encode($metadata));
            curl_setopt($ch2, CURLOPT_HEADER, true);
            curl_setopt($ch2, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch2, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch2, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json; charset=UTF-8',
                'X-Upload-Content-Type: video/*',
                'X-Upload-Content-Length: ' . $fileSize
            ]);

            $response = curl_exec($ch2);
            $httpCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
            $headerSize = curl_getinfo($ch2, CURLINFO_HEADER_SIZE);
            curl_close($ch2);
        }

        if ($httpCode !== 200) {
            throw new Exception("Failed to initiate YouTube resumable upload session. Code {$httpCode}: " . substr((string)$response, (int)$headerSize));
        }

        // Parse headers to find Location
        $headersStr = substr($response, 0, $headerSize);
        $uploadUrl = '';
        foreach (explode("\r\n", $headersStr) as $headerLine) {
            if (stripos($headerLine, 'Location:') === 0) {
                $uploadUrl = trim(substr($headerLine, 9));
                break;
            }
        }

        if (empty($uploadUrl)) {
            throw new Exception('Did not receive a resumable Location URL from YouTube.');
        }

        // Step 2: Stream file payload to the upload Location URL
        $fileHandle = fopen($mediaPath, 'rb');
        if (!$fileHandle) {
            throw new Exception('Could not open video file handle for streaming.');
        }

        $ch = curl_init($uploadUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_PUT, true);
        curl_setopt($ch, CURLOPT_INFILE, $fileHandle);
        curl_setopt($ch, CURLOPT_INFILESIZE, $fileSize);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: video/*'
        ]);

        $uploadResponse = curl_exec($ch);
        $uploadHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (($uploadHttpCode !== 200 && $uploadHttpCode !== 201) || !empty($curlErr)) {
            rewind($fileHandle);
            $ch2 = curl_init($uploadUrl);
            curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch2, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch2, CURLOPT_PUT, true);
            curl_setopt($ch2, CURLOPT_INFILE, $fileHandle);
            curl_setopt($ch2, CURLOPT_INFILESIZE, $fileSize);
            curl_setopt($ch2, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch2, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch2, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . $token,
                'Content-Type: video/*'
            ]);
            $uploadResponse = curl_exec($ch2);
            $uploadHttpCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
            curl_close($ch2);
        }
        fclose($fileHandle);

        $data = json_decode($uploadResponse, true);
        if ($uploadHttpCode !== 200 && $uploadHttpCode !== 201) {
            $msg = $data['error']['message'] ?? 'Resumable PUT stream failure';
            throw new Exception("YouTube video byte stream failed (Code {$uploadHttpCode}): {$msg}");
        }

        return $data;
    }


    /**
     * Deletes a video from YouTube.
     * Quota Cost: 50 units (50 units for delete).
     *
     * @param string $token   Google access token
     * @param string $videoId YouTube Video ID (external)
     * @return array
     * @throws Exception
     */
    public static function deleteVideo($token, $videoId)
    {
        $cleanId = self::extractVideoId($videoId);
        $url = 'https://www.googleapis.com/youtube/v3/videos?id=' . urlencode($cleanId);
        return self::executeRequest('DELETE', $token, $url);
    }

    /**
     * Helper to extract clean 11-character YouTube video ID from raw ID or full YouTube URL.
     */
    public static function extractVideoId($idOrUrl)
    {
        if (empty($idOrUrl)) return '';
        if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $idOrUrl, $matches)) {
            return $matches[1];
        }
        return trim($idOrUrl);
    }

    /**
     * Retrieves channel analytics statistics.
     * Quota Cost: 1 unit (1 unit for list).
     *
     * @param string $token     Google access token
     * @param string $channelId YouTube Channel ID
     * @return array
     * @throws Exception
     */
    public static function getChannelStats($token, $channelId = null)
    {
        if (empty($channelId) || $channelId === 'mine') {
            $url = 'https://www.googleapis.com/youtube/v3/channels?part=statistics,contentDetails&mine=true';
        } else {
            $url = 'https://www.googleapis.com/youtube/v3/channels?part=statistics,contentDetails&id=' . urlencode($channelId);
        }

        $res = self::executeRequest('GET', $token, $url);

        // Fallback: If querying by channel ID returned no items, try mine=true
        if (empty($res['items']) && !empty($channelId) && $channelId !== 'mine') {
            $urlFallback = 'https://www.googleapis.com/youtube/v3/channels?part=statistics,contentDetails&mine=true';
            try {
                $resFallback = self::executeRequest('GET', $token, $urlFallback);
                if (!empty($resFallback['items'])) {
                    return $resFallback;
                }
            } catch (Exception $e) {
                // Return original response if fallback fails
            }
        }

        return $res;
    }

    /**
     * Retrieves video statistics (views, likes, comments, duration) via YouTube Data API v3.
     * Quota Cost: 1 unit.
     *
     * @param string $token   Google access token
     * @param string $videoId YouTube Video ID (external)
     * @return array
     * @throws Exception
     */
    public static function getVideoStats($token, $videoId)
    {
        $cleanId = self::extractVideoId($videoId);
        $url = 'https://www.googleapis.com/youtube/v3/videos?part=statistics,snippet,contentDetails&id=' . urlencode($cleanId);
        return self::executeRequest('GET', $token, $url);
    }

    /**
     * Retrieves recent uploaded videos and their live statistics (views, likes, comments, duration).
     *
     * @param string $token
     * @param int    $maxResults
     * @return array
     */
    public static function getRecentChannelVideos($token, $maxResults = 25, $channelId = null)
    {
        $maxResults = max(1, min(50, (int)$maxResults));

        // 1. Get uploads playlist ID
        $chRes = self::getChannelStats($token, $channelId ?: 'mine');
        if (empty($chRes['items'][0]['contentDetails']['relatedPlaylists']['uploads']) && !empty($channelId) && $channelId !== 'mine') {
            $chRes = self::getChannelStats($token, 'mine');
        }
        if (empty($chRes['items'][0]['contentDetails']['relatedPlaylists']['uploads'])) {
            return [];
        }
        $uploadsPlaylistId = $chRes['items'][0]['contentDetails']['relatedPlaylists']['uploads'];

        // 2. Fetch recent playlist video IDs (single API request)
        $plUrl = 'https://www.googleapis.com/youtube/v3/playlistItems?part=contentDetails&maxResults=' . $maxResults . '&playlistId=' . urlencode($uploadsPlaylistId);
        try {
            $plRes = self::executeRequest('GET', $token, $plUrl);
        } catch (Exception $e) {
            return [];
        }

        if (empty($plRes['items']) || !is_array($plRes['items'])) {
            return [];
        }

        $videoIds = [];
        foreach ($plRes['items'] as $item) {
            if (!empty($item['contentDetails']['videoId'])) {
                $videoIds[] = $item['contentDetails']['videoId'];
            }
        }

        if (empty($videoIds)) {
            return [];
        }

        // 3. Batch fetch video snippet & statistics for all IDs (single API request)
        $vUrl = 'https://www.googleapis.com/youtube/v3/videos?part=statistics,snippet,contentDetails,status&id=' . implode(',', array_map('urlencode', $videoIds));
        try {
            return self::executeRequest('GET', $token, $vUrl);
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Retrieves performance analytics via the YouTube Analytics API.
     * Note: This operates on a separate API endpoint and does not count towards standard Data API quota.
     * Quota Cost: 0 units (under separate daily query limits).
     *
     * @param string $token     Google access token
     * @param string $videoId   YouTube Video ID (external)
     * @param string $startDate Start date YYYY-MM-DD
     * @param string $endDate   End date YYYY-MM-DD
     * @return array
     * @throws Exception
     */
    public static function getVideoAnalytics($token, $videoId, $startDate = null, $endDate = null)
    {
        if (self::$analyticsApiDisabled) {
            throw new Exception("YouTube Analytics API is disabled or not activated in GCP project.");
        }

        $startDate = $startDate ?: date('Y-m-d', strtotime('-30 days'));
        $endDate = $endDate ?: date('Y-m-d');

        $url = sprintf(
            'https://youtubeanalytics.googleapis.com/v2/reports?ids=channel==MINE&startDate=%s&endDate=%s&metrics=views,comments,likes,dislikes,estimatedMinutesWatched,averageViewDuration,subscribersGained&filters=video==%s',
            $startDate,
            $endDate,
            $videoId
        );

        try {
            return self::executeRequest('GET', $token, $url);
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'has not been used in project') !== false || strpos($e->getMessage(), 'disabled') !== false) {
                self::$analyticsApiDisabled = true;
            }
            throw $e;
        }
    }

    /**
     * Helper request executor.
     */
    private static function executeRequest($method, $token, $url, array $payload = [])
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $headers = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ];

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        } elseif (strtoupper($method) === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        } elseif (strtoupper($method) === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($response, true);
        if ($httpCode >= 400 || isset($data['error'])) {
            $msg = $data['error']['message'] ?? 'YouTube API Error';
            $code = $data['error']['code'] ?? $httpCode;
            throw new Exception("YouTube API Exception (Code {$code}): {$msg}", $httpCode);
        }

        return $data;
    }

    /**
     * Deletes a video from YouTube by video ID.
     *
     * @param string $token   Google OAuth Access Token
     * @param string $videoId YouTube Video ID
     * @return array
     * @throws Exception
     */
    public static function deletePost($token, $videoId)
    {
        $cleanId = trim((string)$videoId);
        if (empty($cleanId)) {
            return ['success' => true];
        }

        $endpoint = 'https://www.googleapis.com/youtube/v3/videos?id=' . urlencode($cleanId);
        try {
            self::executeRequest('DELETE', $endpoint, $token);
            return ['success' => true];
        } catch (Exception $e) {
            $msg = strtolower($e->getMessage());
            if (
                strpos($msg, '404') !== false ||
                strpos($msg, 'not found') !== false ||
                strpos($msg, 'cannot be found') !== false ||
                strpos($msg, 'does not exist') !== false
            ) {
                return ['success' => true, 'note' => 'Video was already deleted on YouTube.'];
            }
            throw $e;
        }
    }
}
