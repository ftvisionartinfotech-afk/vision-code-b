<?php
/** Central place for environment-level settings — DB credentials, base URLs, encryption key. */
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/env.php';

// Attempt to load .env from current directory up to 8 levels (e.g. outside public_html)
$dir = __DIR__;
for ($i = 0; $i < 8; $i++) {
    if (loadEnv($dir . '/.env')) {
        break;
    }
    $parent = dirname($dir);
    if ($parent === $dir) {
        break;
    }
    $dir = $parent;
}

// Application Settings
$httpScheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$httpHost = $_SERVER['HTTP_HOST'] ?? '';
if (empty($httpHost)) {
    $envHubUrl = getenv('HUB_PUBLIC_BASE_URL') ?: getenv('HUB_BASE_URL');
    if ($envHubUrl) {
        $parsedHost = parse_url($envHubUrl, PHP_URL_HOST);
        if ($parsedHost) {
            $httpHost = $parsedHost;
            $parsedScheme = parse_url($envHubUrl, PHP_URL_SCHEME);
            if ($parsedScheme) {
                $httpScheme = $parsedScheme;
            }
        }
    }
    if (empty($httpHost)) {
        $httpHost = 'localhost';
    }
}

$isLocal = in_array(strtolower(explode(':', $httpHost)[0]), ['localhost', '127.0.0.1', '::1']);

// Hub Database Credentials (strictly loaded from environment)
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: '');
define('DB_USER', getenv('DB_USER') ?: '');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// Dashboard Database Credentials (falls back to Central Hub DB if dashboard-specific keys aren't set)
define('DASHBOARD_DB_HOST', getenv('DASHBOARD_DB_HOST') ?: DB_HOST);
define('DASHBOARD_DB_PORT', getenv('DASHBOARD_DB_PORT') ?: DB_PORT);
define('DASHBOARD_DB_NAME', getenv('DASHBOARD_DB_NAME') ?: DB_NAME);
define('DASHBOARD_DB_USER', getenv('DASHBOARD_DB_USER') ?: DB_USER);
define('DASHBOARD_DB_PASS', getenv('DASHBOARD_DB_PASS') !== false ? getenv('DASHBOARD_DB_PASS') : DB_PASS);


if (!$isLocal) {
    $httpScheme = 'https';
}

$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
$hubRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

$hubSubpath = '';
$publicHtmlPos = strpos($hubRoot, '/public_html');
if ($publicHtmlPos !== false) {
    $hubSubpath = substr($hubRoot, $publicHtmlPos + strlen('/public_html'));
} elseif (!empty($docRoot) && !empty($hubRoot) && strpos(strtolower($hubRoot), strtolower($docRoot)) === 0) {
    $hubSubpath = substr($hubRoot, strlen($docRoot));
}
$hubSubpath = str_replace('\\', '/', $hubSubpath);
$hubSubpath = '/' . ltrim($hubSubpath, '/');

$defaultBaseUrl = "{$httpScheme}://{$httpHost}{$hubSubpath}";
define('HUB_BASE_URL', rtrim(getenv('HUB_BASE_URL') ?: $defaultBaseUrl, '/'));

// 256-bit key for AES-256-CBC encryption (32 raw bytes or 64 hex characters)
define('ENCRYPTION_KEY', requireEnv('HUB_ENCRYPTION_KEY'));

// Storage Bucket Settings (Backblaze B2 + Cloudflare CDN)
define('B2_KEY_ID', getenv('HUB_B2_KEY_ID') ?: '');
define('B2_APPLICATION_KEY', getenv('HUB_B2_APPLICATION_KEY') ?: '');
define('B2_BUCKET_NAME', getenv('HUB_B2_BUCKET_NAME') ?: '');
define('CF_MEDIA_DOMAIN', rtrim(getenv('HUB_CF_MEDIA_DOMAIN') ?: 'https://media.ourcompany.com', '/'));

// Queue and Worker Settings
define('QUEUE_BATCH_SIZE', (int) (getenv('HUB_QUEUE_BATCH_SIZE') ?: 10));

// Scheduler & Cron Settings
define('CRON_SECRET', requireEnv('HUB_CRON_SECRET'));
define('MAX_RETRIES', (int) (getenv('HUB_MAX_RETRIES') ?: 3));  // Retry temporary errors up to 3 times
define('RETRY_BACKOFF_FACTOR', (int) (getenv('HUB_RETRY_BACKOFF_FACTOR') ?: 1));  // in minutes
define('HTTP_TIMEOUT', (int) (getenv('HUB_HTTP_TIMEOUT') ?: 30));  // in seconds

// Shared Admin Master Key for Dashboard Client-Management Integration
define('HUB_ADMIN_MASTER_KEY', requireEnv('HUB_ADMIN_MASTER_KEY'));
define('INTERNAL_SHARED_SECRET', requireEnv('HUB_INTERNAL_SHARED_SECRET'));

// Agency main dashboard host domain — must be set in .env (e.g. AGENCY_DASHBOARD_DOMAIN=yourdomain.com)
define('AGENCY_DASHBOARD_DOMAIN', requireEnv('AGENCY_DASHBOARD_DOMAIN'));
