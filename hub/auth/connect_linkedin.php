<?php
/**
 * Initiates the LinkedIn OAuth flow.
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

$liConfig = $platforms['linkedin'];
$state = $stateToken;

// Scopes required for OpenID Connect + Posting
$scopes = [
    'openid',
    'profile',
    'w_member_social'
];

$authUrl = sprintf(
    "https://www.linkedin.com/oauth/v2/authorization?response_type=code&client_id=%s&redirect_uri=%s&state=%s&scope=%s",
    $liConfig['client_id'],
    urlencode($liConfig['redirect_uri']),
    $state,
    urlencode(implode(' ', $scopes))
);

header("Location: " . $authUrl);
exit();
