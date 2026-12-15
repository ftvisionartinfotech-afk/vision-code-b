<?php

/**
 * StorageService.
 * Handles local file uploads and deletions in the local uploads folder.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../utils/logger.php';

class StorageService
{
    /**
     * Resolve and validate a local file path securely, preventing path traversal and SSRF.
     *
     * @param string $path The relative path or filename
     * @param int|null $clientId Optional client ID for tenant scoping
     * @return string|false Absolute real path if valid and within allowed storage/upload dirs, false otherwise
     */
    public static function resolveSafeLocalPath($path, $clientId = null)
    {
        if (empty($path) || !is_string($path)) {
            return false;
        }

        // If an absolute HTTP/HTTPS URL was passed, extract the relative upload path
        if (preg_match('/^https?:\/\//i', $path)) {
            if (strpos($path, '/uploads/') !== false) {
                $path = substr($path, strpos($path, '/uploads/') + strlen('/uploads/'));
            } elseif (strpos($path, '/upload/blog/') !== false) {
                $path = substr($path, strpos($path, '/upload/blog/') + strlen('/upload/blog/'));
            } elseif (strpos($path, '/storage/temp/') !== false) {
                $path = substr($path, strpos($path, '/storage/temp/') + strlen('/storage/temp/'));
            } elseif (strpos($path, '/storage/uploads/') !== false) {
                $path = substr($path, strpos($path, '/storage/uploads/') + strlen('/storage/uploads/'));
            } elseif (strpos($path, '/storage/') !== false) {
                $path = substr($path, strpos($path, '/storage/') + strlen('/storage/'));
            } else {
                log_message('warning', "resolveSafeLocalPath blocked non-local scheme attempt: {$path}");
                return false;
            }
        }

        // Reject dangerous schemes / protocols / stream wrappers
        if (preg_match('/^(ftp|php|phar|data|file|expect|zip|glob):/i', $path)) {
            log_message('warning', "resolveSafeLocalPath blocked scheme attempt: {$path}");
            return false;
        }

        // Clean path separators and reject null bytes
        if (strpos($path, "\0") !== false) {
            log_message('warning', 'resolveSafeLocalPath blocked null byte in path');
            return false;
        }

        $cleanPath = ltrim(str_replace('\\', '/', $path), '/');
        if (strpos($cleanPath, 'uploads/') === 0) {
            $cleanPath = substr($cleanPath, strlen('uploads/'));
        }
        $cleanPath = ltrim($cleanPath, '/');

        // Disallow path traversal sequences
        if (preg_match('/\.\.(?:\/|$)/', $cleanPath)) {
            log_message('warning', "resolveSafeLocalPath blocked traversal attempt: {$path}");
            return false;
        }

        $uploadsDir = realpath(__DIR__ . '/../uploads');
        $storageTempDir = realpath(__DIR__ . '/../storage/temp');
        $tempDir = realpath(__DIR__ . '/../temp');
        $sysTempDir = realpath(sys_get_temp_dir());
        $htdocsDir = realpath(__DIR__ . '/../../..');

        $allowedBases = array_filter([$uploadsDir, $storageTempDir, $tempDir, $sysTempDir, $htdocsDir]);

        // Try candidate locations
        $candidates = [
            __DIR__ . '/../uploads/' . $cleanPath,
            __DIR__ . '/../uploads/clients/' . $clientId . '/' . basename($cleanPath),
            __DIR__ . '/../storage/temp/' . basename($cleanPath),
            __DIR__ . '/../temp/' . basename($cleanPath),
            $path
        ];

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real && is_file($real)) {
                $normalizedReal = strtolower(str_replace('\\', '/', $real));
                // Verify real path falls inside one of the allowed directories
                foreach ($allowedBases as $allowedBase) {
                    $normalizedBase = strtolower(str_replace('\\', '/', $allowedBase));
                    if (strpos($normalizedReal, $normalizedBase) === 0) {
                        return $real;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Helper to validate that a URL is a safe public HTTP/HTTPS endpoint (SSRF defense).
     *
     * @param string $url
     * @return bool
     */
    public static function isSafePublicUrl($url)
    {
        if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $urlParts = parse_url($url);
        if (empty($urlParts['scheme']) || !in_array(strtolower($urlParts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        $host = $urlParts['host'] ?? '';
        if (empty($host)) {
            return false;
        }

        // Allow localhost strictly in local development environment
        $isLocalEnv = (isset($_SERVER['HTTP_HOST']) && in_array($_SERVER['HTTP_HOST'], ['localhost', '127.0.0.1'], true));
        if (in_array(strtolower($host), ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return $isLocalEnv;
        }

        $cleanHost = trim($host, '[]');
        $ip = gethostbyname($cleanHost);
        if (empty($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        // Reject private IPv4/IPv6 ranges, loopback, link-local, and reserved CIDRs
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        // Reject cloud metadata service (169.254.169.254)
        if (strpos($ip, '169.254.') === 0) {
            return false;
        }

        return true;
    }

    /**
     * Upload a local file to the local uploads directory.
     * Content-based MIME inspection, SVG exclusion, and random UUID storage namespace.
     *
     * @param string $localPath Path to local file on disk
     * @param int    $clientId  Client identifier to structure folder paths
     * @return string|false     The storage path (relative path) or false on failure
     */
    public static function uploadTempFile($localPath, $clientId)
    {
        if (!file_exists($localPath)) {
            log_message('error', "Upload failed: file not found at {$localPath}");
            return false;
        }

        $fileSize = filesize($localPath);

        // Content-based MIME detection — do not trust client headers or extensions alone
        $mimeType = null;
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mimeType = @finfo_file($finfo, $localPath);
                @finfo_close($finfo);
            }
        }

        // Strict allowed MIME whitelist. SVG (image/svg+xml) is excluded for security.
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/x-png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            'video/mov' => 'mov',
            'video/webm' => 'webm',
            'video/x-msvideo' => 'avi',
            'video/avi' => 'avi',
            'video/msvideo' => 'avi',
            'video/x-matroska' => 'mkv',
            'video/mkv' => 'mkv',
            'video/3gpp' => '3gp',
            'video/3gp' => '3gp',
        ];

        // Extension fallback if finfo returns application/octet-stream or empty/unmapped MIME
        if (empty($mimeType) || $mimeType === 'application/octet-stream' || !isset($allowedMimes[$mimeType])) {
            $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
            $extMap = [
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'mp4' => 'video/mp4',
                'mov' => 'video/quicktime',
                'webm' => 'video/webm',
                'avi' => 'video/x-msvideo',
                'mkv' => 'video/x-matroska',
                '3gp' => 'video/3gpp',
            ];
            if (isset($extMap[$ext])) {
                $mimeType = $extMap[$ext];
            }
        }

        if (!isset($allowedMimes[$mimeType])) {
            log_message('error', "Upload validation failed: unsupported or disallowed MIME type: {$mimeType}", ['client_id' => $clientId]);
            return false;
        }

        $isImage = strpos($mimeType, 'image/') === 0;
        $isVideo = strpos($mimeType, 'video/') === 0;

        // Size validations: 50MB for images, 1000MB (1GB) for videos
        if ($isImage && $fileSize > (50 * 1024 * 1024)) {
            log_message('error', "Upload validation failed: image size {$fileSize} exceeds 50MB limit", ['client_id' => $clientId]);
            return false;
        }

        if ($isVideo && $fileSize > (1000 * 1024 * 1024)) {
            log_message('error', "Upload validation failed: video size {$fileSize} exceeds 1000MB limit", ['client_id' => $clientId]);
            return false;
        }

        $originalTempPath = $localPath;
        $convertedTempPath = null;
        $targetExt = $allowedMimes[$mimeType];

        // Auto-convert non-JPEG images to JPEG for Instagram & social API compatibility
        if ($isImage && $mimeType !== 'image/jpeg') {
            try {
                $srcImg = null;
                if ($mimeType === 'image/png' && function_exists('imagecreatefrompng')) {
                    $srcImg = imagecreatefrompng($localPath);
                } elseif ($mimeType === 'image/webp' && function_exists('imagecreatefromwebp')) {
                    $srcImg = imagecreatefromwebp($localPath);
                } elseif ($mimeType === 'image/gif' && function_exists('imagecreatefromgif')) {
                    $srcImg = imagecreatefromgif($localPath);
                }

                if ($srcImg) {
                    $jpgPath = tempnam(sys_get_temp_dir(), 'conv_jpg_') . '.jpg';
                    $bg = imagecreatetruecolor(imagesx($srcImg), imagesy($srcImg));
                    $white = imagecolorallocate($bg, 255, 255, 255);
                    imagefill($bg, 0, 0, $white);
                    imagecopy($bg, $srcImg, 0, 0, 0, 0, imagesx($srcImg), imagesy($srcImg));

                    if (imagejpeg($bg, $jpgPath, 90)) {
                        imagedestroy($srcImg);
                        imagedestroy($bg);
                        $localPath = $jpgPath;
                        $convertedTempPath = $jpgPath;
                        $targetExt = 'jpg';
                        $fileSize = filesize($localPath);
                    } else {
                        imagedestroy($srcImg);
                        imagedestroy($bg);
                    }
                }
            } catch (Exception $e) {
                log_message('warning', 'Image conversion to JPEG failed: ' . $e->getMessage());
            }
        }

        // Generate a random, collision-free server filename
        $randomName = bin2hex(random_bytes(16)) . '.' . $targetExt;
        $cleanClientId = (int) $clientId;
        $fileName = 'clients/' . $cleanClientId . '/' . $randomName;

        $destDir = __DIR__ . '/../uploads/clients/' . $cleanClientId;
        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $destPath = __DIR__ . '/../uploads/' . $fileName;
        $copied = copy($localPath, $destPath);

        // Clean up temp files
        if ($convertedTempPath && file_exists($convertedTempPath)) {
            @unlink($convertedTempPath);
        }
        if ($originalTempPath !== $convertedTempPath && file_exists($originalTempPath)) {
            @unlink($originalTempPath);
        }

        if (!$copied) {
            log_message('error', "Upload failed: unable to copy file to local destination: {$destPath}", ['client_id' => $clientId]);
            return false;
        }

        log_message('info', "Local file uploaded successfully: {$fileName}", ['client_id' => $clientId, 'size' => $fileSize]);
        return $fileName;
    }

    /**
     * Get local public URL for a given storage path.
     *
     * @param string $storagePath
     * @return string Local URL
     */
    public static function getPublicUrl($storagePath)
    {
        if (empty($storagePath)) {
            return '';
        }
        if (preg_match('/^(https?:)?\/\//i', $storagePath)) {
            return $storagePath;
        }
        $cleanPath = ltrim(str_replace('\\', '/', $storagePath), '/');
        if (strpos($cleanPath, 'uploads/') === 0) {
            $cleanPath = substr($cleanPath, strlen('uploads/'));
        }
        $segments = explode('/', $cleanPath);
        $encodedSegments = array_map('rawurlencode', $segments);
        $encodedPath = implode('/', $encodedSegments);

        $baseUrl = getenv('HUB_PUBLIC_BASE_URL') ?: HUB_BASE_URL;
        return rtrim(trim($baseUrl), '/') . '/uploads/' . $encodedPath;
    }

    /**
     * Download a remote media URL with manual redirect re-validation to prevent SSRF.
     *
     * @param string $mediaUrl
     * @param int $clientId
     * @return string|false Relative storage path or false on failure
     */
    public static function uploadFromUrl($mediaUrl, $clientId)
    {
        if (!self::isSafePublicUrl($mediaUrl)) {
            log_message('warning', 'StorageService::uploadFromUrl blocked invalid/unsafe URL', ['url' => $mediaUrl, 'client_id' => $clientId]);
            return false;
        }

        $currentUrl = $mediaUrl;
        $maxRedirects = 3;
        $redirectCount = 0;
        $tempDir = sys_get_temp_dir();
        $isLikelyVideo = (bool) preg_match('/\.(mp4|mov|avi|mkv|webm)$/i', parse_url($mediaUrl, PHP_URL_PATH) ?? '');
        $curlTimeout = $isLikelyVideo ? 90 : 30;

        while ($redirectCount <= $maxRedirects) {
            if (!self::isSafePublicUrl($currentUrl)) {
                log_message('warning', "StorageService::uploadFromUrl blocked SSRF redirect target: {$currentUrl}", ['client_id' => $clientId]);
                return false;
            }

            $ch = curl_init($currentUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);  // Manually handle redirects with security checks
            curl_setopt($ch, CURLOPT_HEADER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, $curlTimeout);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($response === false || empty($response)) {
                log_message('warning', "StorageService::uploadFromUrl fetch failed: {$curlError}", ['url' => $currentUrl, 'http_code' => $httpCode]);
                return false;
            }

            // Handle HTTP redirect codes (301, 302, 303, 307, 308)
            if (in_array($httpCode, [301, 302, 303, 307, 308], true)) {
                $headersStr = substr($response, 0, $headerSize);
                $newLocation = '';
                foreach (explode("\r\n", $headersStr) as $hLine) {
                    if (stripos($hLine, 'Location:') === 0) {
                        $newLocation = trim(substr($hLine, 9));
                        break;
                    }
                }

                if (empty($newLocation)) {
                    log_message('warning', 'StorageService::uploadFromUrl received redirect without Location header');
                    return false;
                }

                // If relative redirect, build absolute URL
                if (!preg_match('#^https?://#i', $newLocation)) {
                    $parts = parse_url($currentUrl);
                    $newLocation = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . '/' . ltrim($newLocation, '/');
                }

                $currentUrl = $newLocation;
                $redirectCount++;
                continue;
            }

            if ($httpCode !== 200) {
                log_message('warning', "StorageService::uploadFromUrl non-200 response: HTTP {$httpCode}", ['url' => $currentUrl]);
                return false;
            }

            // Successfully fetched final response body
            $fileData = substr($response, $headerSize);
            if (empty($fileData)) {
                return false;
            }

            $tempFile = tempnam($tempDir, 'remote_media_');
            if (!$tempFile) {
                return false;
            }

            file_put_contents($tempFile, $fileData);
            $stored = self::uploadTempFile($tempFile, $clientId);
            if (file_exists($tempFile)) {
                @unlink($tempFile);
            }

            return $stored;
        }

        log_message('error', 'StorageService::uploadFromUrl exceeded maximum redirect limit', ['client_id' => $clientId]);
        return false;
    }

    /**
     * Delete a file from the local uploads directory.
     *
     * @param string $storagePath
     * @return bool True on success, false on failure
     */
    public static function deleteFile($storagePath)
    {
        $fullPath = __DIR__ . '/../uploads/' . ltrim($storagePath, '/');
        if (file_exists($fullPath)) {
            if (unlink($fullPath)) {
                log_message('info', "Local file deleted: {$storagePath}");
                return true;
            }
            log_message('error', "Failed to delete local file: {$storagePath}");
            return false;
        }
        log_message('error', "Local delete failed: file not found at {$storagePath}");
        return false;
    }

    /**
     * Generate local URL.
     *
     * @param string $storagePath
     * @param int    $expiresInSeconds
     * @return string Local URL
     */
    public static function generateSignedUrl($storagePath, $expiresInSeconds = 3600)
    {
        return self::getPublicUrl($storagePath);
    }

    /**
     * Delete all physical instances of a media file across Hub and Dashboard upload directories.
     *
     * @param string $mediaPath File path, relative path, or filename
     * @param int|null $clientId
     * @return int Count of files physically deleted
     */
    public static function deletePostMedia($mediaPath, $clientId = null)
    {
        if (empty($mediaPath))
            return 0;

        // Skip local file deletion ONLY if it is an external remote CDN URL (e.g. scontent.cdninstagram.com, fbcdn.net, img.youtube.com)
        if (preg_match('/^https?:\/\//i', $mediaPath) && strpos($mediaPath, '/uploads/') === false) {
            return 0;
        }

        $baseName = basename($mediaPath);
        if (empty($baseName) || $baseName === '.' || $baseName === '..')
            return 0;

        $parsedPath = parse_url($mediaPath, PHP_URL_PATH) ?: $mediaPath;
        $cleanPath = ltrim(str_replace(['\\', 'uploads/'], ['/', ''], $parsedPath), '/');

        $hubDir = realpath(__DIR__ . '/..') ?: '';
        $dashboardDir = realpath(__DIR__ . '/../../dashboard') ?: '';

        $candidatePaths = [
            $mediaPath,
            $hubDir . '/uploads/' . $cleanPath,
            $hubDir . '/uploads/' . $baseName,
            $dashboardDir . '/uploads/' . $cleanPath,
            $dashboardDir . '/uploads/' . $baseName,
        ];

        if ($clientId) {
            $candidatePaths[] = $hubDir . '/uploads/clients/' . $clientId . '/' . $baseName;
            $candidatePaths[] = $dashboardDir . '/uploads/clients/' . $clientId . '/' . $baseName;
        }

        $deletedCount = 0;
        foreach (array_unique($candidatePaths) as $p) {
            if (!empty($p) && file_exists($p) && is_file($p)) {
                if (@unlink($p)) {
                    $deletedCount++;
                    log_message('info', "Unlinked physical post media: {$p}");
                }
            }
        }
        return $deletedCount;
    }

    /**
     * Scans Hub and Dashboard uploads folders and removes any orphan media files
     * not associated with active database post records.
     *
     * @param PDO|null $pdo PDO database connection instance
     * @return array Summary of deleted files count and total bytes freed
     */
    public static function cleanOrphanUploads($pdo = null, $forcePurge = false)
    {
        if (!$pdo) {
            try {
                $pdo = require __DIR__ . '/../db/connection.php';
            } catch (Exception $e) {
                return ['success' => false, 'error' => 'DB connection failed for storage cleanup: ' . $e->getMessage()];
            }
        }

        // 1. Gather active media filenames in database (only protect files for posts currently scheduled, queued, publishing, or pending)
        $activeFiles = [];

        try {
            $hubPdo = require __DIR__ . '/../db/connection.php';
            if ($hubPdo instanceof PDO) {
                // Protect files for posts that are STILL in pending/scheduled/queued/publishing state
                $stmtPosts = $hubPdo->query("SELECT media_temp_path FROM posts WHERE media_temp_path IS NOT NULL AND media_temp_path != '' AND status IN ('scheduled', 'queued', 'publishing', 'processing', 'pending')");
                while ($row = $stmtPosts->fetch(PDO::FETCH_ASSOC)) {
                    $bn = basename($row['media_temp_path']);
                    if ($bn)
                        $activeFiles[strtolower($bn)] = true;
                }
            }
        } catch (Exception $e) {
            log_message('warning', 'Hub DB query warning during storage cleanup: ' . $e->getMessage());
        }

        // 2. Scan uploads directories and purge files older than 5 minutes (300 seconds) after upload/posting (or instantly if forcePurge is true)
        $hubUploads = __DIR__ . '/../uploads';
        $dashUploads = __DIR__ . '/../../dashboard/uploads';
        $dirsToScan = array_filter([$hubUploads, $dashUploads], 'is_dir');

        $deletedCount = 0;
        $bytesFreed = 0;
        $now = time();

        foreach ($dirsToScan as $dir) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $fileName = strtolower($file->getFilename());
                    // Skip index.html / .gitignore / system files
                    if (in_array($fileName, ['index.html', 'index.php', '.gitignore', '.ds_store']))
                        continue;

                    $mTime = $file->getMTime();
                    $cTime = $file->getCTime();
                    $fileAge = $now - min($mTime, $cTime);

                    // Purge file if older than 5 minutes (300 seconds) OR forcePurge is set AND not active in pending/scheduled queue
                    if (($forcePurge || $fileAge >= 300) && !isset($activeFiles[$fileName])) {
                        $fSize = $file->getSize();
                        $fPath = $file->getPathname();
                        if (@unlink($fPath)) {
                            $deletedCount++;
                            $bytesFreed += $fSize;
                            log_message('info', "Storage cleanup: purged media file {$fPath} ({$fSize} bytes)");
                        }
                    }
                } elseif ($file->isDir()) {
                    // Remove empty subdirectories if all files inside were deleted
                    $dirPath = $file->getPathname();
                    if (count(scandir($dirPath)) <= 2) {
                        @rmdir($dirPath);
                    }
                }
            }
        }

        // 3. Scan and purge files in temporary directories older than 5 minutes (300 seconds)
        $tempDirs = [__DIR__ . '/../storage/temp', __DIR__ . '/../temp'];
        $expiryTime = $now - 300;  // 5 minutes ago
        foreach ($tempDirs as $tempDir) {
            if (is_dir($tempDir)) {
                $files = scandir($tempDir);
                foreach ($files as $file) {
                    if ($file === '.' || $file === '..')
                        continue;
                    $filePath = $tempDir . '/' . $file;
                    if (is_file($filePath) && filemtime($filePath) < $expiryTime) {
                        $fSize = filesize($filePath);
                        if (@unlink($filePath)) {
                            $deletedCount++;
                            $bytesFreed += $fSize;
                            log_message('info', "Storage cleanup: purged 5-minute temporary file {$filePath} ({$fSize} bytes)");
                        }
                    }
                }
            }
        }

        return [
            'success' => true,
            'files_deleted' => $deletedCount,
            'bytes_freed' => $bytesFreed,
            'formatted_size' => round($bytesFreed / (1024 * 1024), 2) . ' MB'
        ];
    }
}
