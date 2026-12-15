<?php

/**
 * Platform API credentials, secrets, and configurations.
 * Each entry points back to this Hub's own domain redirect URIs.
 */
require_once __DIR__ . '/config.php';

if (!defined('PAGESPEED_API_KEY')) {
    define('PAGESPEED_API_KEY', getenv('PAGESPEED_API_KEY') ?: '');
}

// Centralized Public OAuth Base URL — must be set in .env as HUB_PUBLIC_BASE_URL
$publicOAuthBase = rtrim(getenv('HUB_PUBLIC_BASE_URL') ?: requireEnv('HUB_BASE_URL'), '/');

return [
    'facebook' => [
        'app_id' => getenv('HUB_FACEBOOK_APP_ID') ?: '',
        'app_secret' => getenv('HUB_FACEBOOK_APP_SECRET') ?: '',
        'graph_api_version' => getenv('HUB_FACEBOOK_API_VERSION') ?: 'v22.0',
        'redirect_uri' => $publicOAuthBase . '/auth/callback_facebook.php',
    ],
    // Google OAuth is shared between YouTube, Google Business Profile, and Search Console APIs
    'google' => [
        'client_id' => getenv('HUB_GOOGLE_CLIENT_ID') ?: '',
        'client_secret' => getenv('HUB_GOOGLE_CLIENT_SECRET') ?: '',
        'redirect_uri_youtube' => $publicOAuthBase . '/auth/callback_youtube.php',
        'redirect_uri_business' => $publicOAuthBase . '/auth/callback_google_business.php',
        'redirect_uri_search_console' => $publicOAuthBase . '/auth/callback_search_console.php',
    ],
    'linkedin' => [
        'client_id' => getenv('HUB_LINKEDIN_CLIENT_ID') ?: '',
        'client_secret' => getenv('HUB_LINKEDIN_CLIENT_SECRET') ?: '',
        'redirect_uri' => $publicOAuthBase . '/auth/callback_linkedin.php',
    ],
];
