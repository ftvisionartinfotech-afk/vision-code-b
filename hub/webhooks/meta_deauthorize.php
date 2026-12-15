<?php
/**
 * Meta (Facebook/Instagram) Deauthorize Callback Endpoint.
 * Executed when a user removes the app from their Facebook App Settings.
 * Required for Meta App Review & Verification Compliance.
 * Endpoint: POST /hub/webhooks/meta_deauthorize.php
 */

require_once __DIR__ . '/../config/config.php';
$pdo = require __DIR__ . '/../db/connection.php';
$platforms = require __DIR__ . '/../config/platforms.php';

header('Content-Type: application/json');

$signedRequest = $_POST['signed_request'] ?? '';
$appSecret = $platforms['facebook']['app_secret'] ?? getenv('HUB_FACEBOOK_APP_SECRET') ?: '';

function parseDeauthSignedRequest($signedRequest, $secret) {
    if (empty($signedRequest) || strpos($signedRequest, '.') === false) {
        return null;
    }
    list($encodedSig, $payload) = explode('.', $signedRequest, 2);
    $sig = base64_decode(str_replace(['-', '_'], ['+', '/'], $encodedSig));
    $data = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $payload)), true);
    if (!empty($secret)) {
        $expectedSig = hash_hmac('sha256', $payload, $secret, true);
        if (!hash_equals($sig, $expectedSig)) {
            return null;
        }
    }
    return $data;
}

$data = parseDeauthSignedRequest($signedRequest, $appSecret);
$fbUserId = $data['user_id'] ?? null;

if ($fbUserId) {
    try {
        $stmt = $pdo->prepare("
            UPDATE platform_connections 
            SET status = 'disconnected', updated_at = NOW() 
            WHERE external_account_id = :ext_id AND platform IN ('facebook', 'instagram')
        ");
        $stmt->execute(['ext_id' => $fbUserId]);

        log_message('info', "Meta deauthorize callback processed for user_id {$fbUserId}");
    } catch (Exception $e) {
        log_message('error', "Meta deauthorize DB error for user_id {$fbUserId}: " . $e->getMessage());
    }
}

echo json_encode(['success' => true]);
exit();
