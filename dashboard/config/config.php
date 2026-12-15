<?php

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

/**
 * Dashboard Central Configuration.
 * Decoupled from the Hub's database but can fall back to its configuration.
 */
define('APP_MODE', 'super_admin');

// Centralized Client Plugin Configuration
$isLocalhost = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true) || (isset($_SERVER['SERVER_ADDR']) && $_SERVER['SERVER_ADDR'] === '127.0.0.1') || (strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false);

// Central Hub Database Credentials
$centralDbHost = getenv('DB_HOST') ?: 'localhost';
$centralDbPort = getenv('DB_PORT') ?: '3306';
$centralDbName = getenv('DB_NAME') ?: '';
$centralDbUser = getenv('DB_USER') ?: '';
$centralDbPass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

// Dashboard Database Credentials (falls back to Central Hub DB if dashboard-specific keys aren't set)
define('DASHBOARD_DB_HOST', getenv('DASHBOARD_DB_HOST') ?: $centralDbHost);
define('DASHBOARD_DB_PORT', getenv('DASHBOARD_DB_PORT') ?: $centralDbPort);
define('DASHBOARD_DB_NAME', getenv('DASHBOARD_DB_NAME') ?: $centralDbName);
define('DASHBOARD_DB_USER', getenv('DASHBOARD_DB_USER') ?: $centralDbUser);
define('DASHBOARD_DB_PASS', getenv('DASHBOARD_DB_PASS') !== false ? getenv('DASHBOARD_DB_PASS') : $centralDbPass);

// Blog Database Credentials (falls back to Dashboard DB if blog-specific keys aren't set)
define('BLOG_DB_HOST', getenv('BLOG_DB_HOST') ?: DASHBOARD_DB_HOST);
define('BLOG_DB_PORT', getenv('BLOG_DB_PORT') ?: DASHBOARD_DB_PORT);
define('BLOG_DB_NAME', getenv('BLOG_DB_NAME') ?: DASHBOARD_DB_NAME);
define('BLOG_DB_USER', getenv('BLOG_DB_USER') ?: DASHBOARD_DB_USER);
define('BLOG_DB_PASS', getenv('BLOG_DB_PASS') !== false ? getenv('BLOG_DB_PASS') : DASHBOARD_DB_PASS);


// Dynamically compute base URL path relative to the server document root.
// Robust against symlinked hosting paths by comparing script path to URL path.
$scriptFilename = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$dashRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

$dashboardBaseUrl = 'https://visioncodeb.com/dashboard';
if (!empty($scriptFilename) && !empty($scriptName)) {
    $pos = stripos($scriptFilename, $scriptName);
    if ($pos !== false) {
        $webRoot = substr($scriptFilename, 0, $pos);
        if (stripos($dashRoot, $webRoot) === 0) {
            $dashboardBaseUrl = substr($dashRoot, strlen($webRoot));
        }
    }
}

// Fallback method
if (empty($dashboardBaseUrl)) {
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    if (!empty($docRoot) && stripos($dashRoot, $docRoot) === 0) {
        $dashboardBaseUrl = substr($dashRoot, strlen($docRoot));
    }
}

// Define custom override for the dashboard base URL path if set in .env
if (!defined('CUSTOM_DASHBOARD_BASE_URL')) {
    $customEnvUrl = getenv('CUSTOM_DASHBOARD_BASE_URL');
    if ($customEnvUrl !== false && $customEnvUrl !== '') {
        define('CUSTOM_DASHBOARD_BASE_URL', $customEnvUrl);
    } elseif ($isLocalhost) {
        define('CUSTOM_DASHBOARD_BASE_URL', '/dashboard_cloud/dashboard');
    }
}

if (defined('CUSTOM_DASHBOARD_BASE_URL') && CUSTOM_DASHBOARD_BASE_URL !== '') {
    $dashboardBaseUrl = CUSTOM_DASHBOARD_BASE_URL;
} else {
    // Dynamic subfolder detection: derive base relative path from SCRIPT_NAME
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (!empty($scriptName)) {
        if (preg_match('#^(.*)/(admin|auth|pages|includes|api|db)#i', $scriptName, $m)) {
            $dashboardBaseUrl = $m[1];
        } else {
            $dashboardBaseUrl = rtrim(dirname($scriptName), '/');
        }
    }
}

if (empty($dashboardBaseUrl) || $dashboardBaseUrl === '.') {
    $dashboardBaseUrl = '';
}

define('DASHBOARD_BASE_URL', $dashboardBaseUrl);

// Agency main dashboard host domain — must be set in .env
define('AGENCY_DASHBOARD_DOMAIN', requireEnv('AGENCY_DASHBOARD_DOMAIN'));

// Hub API URL — must be set in .env as HUB_BASE_URL
define('HUB_BASE_URL', rtrim(requireEnv('HUB_BASE_URL'), '/'));
define('HUB_ADMIN_MASTER_KEY', requireEnv('HUB_ADMIN_MASTER_KEY'));

// Shared secret for server-to-server calls TO the hub's admin_session_bridge.php.
define('INTERNAL_SHARED_SECRET', requireEnv('HUB_INTERNAL_SHARED_SECRET'));
define('CRON_SECRET', requireEnv('HUB_CRON_SECRET'));
$cookiePath = '/';




// Session Settings
define('SESSION_LIFETIME', 1800);  // 30 minutes
$_isHttpsConn = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
define('SECURE_SESSION_COOKIES', $_isHttpsConn);
unset($_isHttpsConn);

// Set secure session parameters
if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_lifetime', 0);
    ini_set('session.gc_maxlifetime', SESSION_LIFETIME);

    session_set_cookie_params([
        'lifetime' => 0, // Expire when browser is closed
        'path' => $cookiePath,
        'domain' => '',
        'secure' => SECURE_SESSION_COOKIES,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}



/**
 * Returns the URL to custom client brand SVG icons stored in assets.
 */
function getBrandIconUrl($platform) {
    $baseUrl = DASHBOARD_BASE_URL . '/assets/icons/';
    if ($platform === 'facebook') {
        return $baseUrl . 'facebook.svg';
    } elseif ($platform === 'instagram') {
        return $baseUrl . 'instagram.svg';
    } elseif ($platform === 'youtube') {
        return $baseUrl . 'youtube.svg';
    } elseif ($platform === 'google_business') {
        return $baseUrl . 'google.svg';
    } elseif ($platform === 'search_console') {
        return $baseUrl . 'google_search.svg';
    } elseif ($platform === 'linkedin') {
        return $baseUrl . 'linkedin.svg';
    } elseif ($platform === 'blog' || $platform === 'website') {
        return $baseUrl . 'blog.svg';
    }
    return ''; // Returns empty string for custom fallback logic
}



/**
 * CSRF Protection Helpers
 */
if (session_status() !== PHP_SESSION_NONE) {
    if (empty($_SESSION['csrf_token'])) {
        try {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            $_SESSION['csrf_token'] = md5(uniqid(rand(), true));
        }
    }
}

function getCsrfToken() {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        try {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            $_SESSION['csrf_token'] = md5(uniqid(rand(), true));
        }
    }
    return $_SESSION['csrf_token'] ?? '';
}

function verifyCsrfToken($token) {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    $currentToken = getCsrfToken();
    if (empty($currentToken) || empty($token)) {
        return false;
    }
    return hash_equals($currentToken, $token);
}

/**
 * Write a message to the dashboard application log.
 *
 * @param string $level   e.g., INFO, ERROR, WARNING, DEBUG
 * @param string $message
 * @param array  $context Additional debug context variables
 */
if (!function_exists('log_message')) {
    function log_message($level, $message, array $context = []) {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $logFile = $logDir . '/app.log';
        $timestamp = date('Y-m-d H:i:s');
        $contextStr = !empty($context) ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) : '';
        $logLine = sprintf("[%s] [%s]: %s%s\n", $timestamp, strtoupper($level), $message, $contextStr);
        @error_log($logLine, 3, $logFile);
    }
}


