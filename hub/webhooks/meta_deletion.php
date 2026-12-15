<?php
/**
 * Meta (Facebook/Instagram) User Data Deletion Callback Endpoint.
 * Required for Meta App Review & Verification Compliance.
 * Endpoint: POST /hub/webhooks/meta_deletion.php
 */

require_once __DIR__ . '/../config/config.php';
$pdo = require __DIR__ . '/../db/connection.php';
$platforms = require __DIR__ . '/../config/platforms.php';

header('Content-Type: application/json');

$signedRequest = $_POST['signed_request'] ?? '';
$appSecret = $platforms['facebook']['app_secret'] ?? getenv('HUB_FACEBOOK_APP_SECRET') ?: '';

function parseMetaSignedRequest($signedRequest, $secret) {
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

$data = parseMetaSignedRequest($signedRequest, $appSecret);
$fbUserId = $data['user_id'] ?? null;
$confirmationCode = bin2hex(random_bytes(16));

if ($fbUserId) {
    try {
        // Disconnect platform connection and purge cached posts for this external user account ID
        $stmt = $pdo->prepare("
            UPDATE platform_connections 
            SET status = 'disconnected', updated_at = NOW() 
            WHERE external_account_id = :ext_id AND platform IN ('facebook', 'instagram')
        ");
        $stmt->execute(['ext_id' => $fbUserId]);

        $stmtDel = $pdo->prepare("
            DELETE FROM platform_posts 
            WHERE platform_post_id IN (
                SELECT platform_post_id FROM platform_posts WHERE platform IN ('facebook', 'instagram') AND client_id IN (
                    SELECT client_id FROM platform_connections WHERE external_account_id = :ext_id
                )
            )
        ");
        $stmtDel->execute(['ext_id' => $fbUserId]);

        log_message('info', "Meta data deletion processed for user_id {$fbUserId}", ['confirmation_code' => $confirmationCode]);
    } catch (Exception $e) {
        log_message('error', "Meta data deletion DB error for user_id {$fbUserId}: " . $e->getMessage());
    }
}

$publicBase = rtrim(defined('HUB_BASE_URL') ? HUB_BASE_URL : 'https://visioncodeb.com', '/');
$statusUrl = $publicBase . '/webhooks/deletion_status.php?id=' . urlencode($confirmationCode);

echo json_encode([
    'url'               => $statusUrl,
    'confirmation_code' => $confirmationCode
]);
exit();
