<?php
/**
 * Initiates the Facebook OAuth flow.
 * Expects client_id as a query parameter.
 */

session_start();
$platforms = require_once __DIR__ . '/../config/platforms.php';

$stateToken = $_GET['state_token'] ?? '';
if (empty($stateToken)) {
    http_response_code(400);
    echo "Error: Missing state_token parameter.";
    exit();
}

$pdo = require_once __DIR__ . '/../db/connection.php';
$stmt = $pdo->prepare("
    SELECT client_id, provider FROM oauth_transactions 
    WHERE state_token = :token AND used_at IS NULL AND expires_at > NOW()
    LIMIT 1
");
$stmt->execute(['token' => $stateToken]);
$transaction = $stmt->fetch();

if (!$transaction) {
    http_response_code(400);
    echo "Error: Invalid, used, or expired oauth transaction token.";
    exit();
}

$fbConfig = $platforms['facebook'];
$platform = $_GET['platform'] ?? $transaction['provider'];
$state = $stateToken;

// Scopes strictly required for Facebook Pages and Instagram Business posting, metrics, and insights
$scopes = [
    'pages_show_list',
    'pages_read_engagement',
    'pages_read_user_content',
    'pages_manage_posts',
    'read_insights',
    'business_management',
    'instagram_basic',
    'instagram_manage_contents',
    'instagram_content_publish',
    'instagram_manage_insights',
    // 'instagram_manage_comments',
];

$authUrl = sprintf(
    "https://www.facebook.com/%s/dialog/oauth?client_id=%s&redirect_uri=%s&state=%s&scope=%s&response_type=code&auth_type=rerequest",
    $fbConfig['graph_api_version'],
    $fbConfig['app_id'],
    urlencode($fbConfig['redirect_uri']),
    $state,
    urlencode(implode(',', $scopes))
);

header("Location: " . $authUrl);
exit();
