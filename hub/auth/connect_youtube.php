<?php
/**
 * Initiates the Google OAuth flow for YouTube.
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

$googleConfig = $platforms['google'];
$state = $stateToken;

$scopes = [
    'https://www.googleapis.com/auth/youtube.readonly',
    'https://www.googleapis.com/auth/youtube.upload',
    'https://www.googleapis.com/auth/youtube.force-ssl',
    'https://www.googleapis.com/auth/yt-analytics.readonly'
];

$authUrl = sprintf(
    "https://accounts.google.com/o/oauth2/v2/auth?client_id=%s&redirect_uri=%s&response_type=code&scope=%s&state=%s&access_type=offline&prompt=consent",
    $googleConfig['client_id'],
    urlencode($googleConfig['redirect_uri_youtube']),
    urlencode(implode(' ', $scopes)),
    $state
);

header("Location: " . $authUrl);
exit();
