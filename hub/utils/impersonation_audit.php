<?php
/**
 * Impersonation Audit Logger.
 *
 * Writes a structured record to impersonation_audit_log for every significant
 * action taken by a Super Admin while operating inside a client's dashboard.
 *
 * NEVER pass secrets, tokens, or credentials in the $detail string.
 *
 * Usage:
 *   logImpersonationAction($pdo, [
 *       'acting_admin_id'  => $acting_admin_id,   // int — Super Admin user.id
 *       'target_client_id' => $client_id,          // int — target clients.id
 *       'action'           => 'ADMIN_CREATED_POST', // string — action constant
 *       'provider'         => 'facebook',           // optional
 *       'post_id'          => 42,                   // optional
 *       'external_post_id' => '12345678_90',        // optional
 *       'result'           => 'success',            // 'success'|'failure'|'blocked'
 *       'detail'           => 'Scheduled 1 post',   // optional, no secrets
 *   ]);
 */

if (!function_exists('logImpersonationAction')) {
    function logImpersonationAction(PDO $pdo, array $params): void
    {
        static $requestId = null;
        if ($requestId === null) {
            // Generate a cryptographically secure per-request correlation UUID v4.
            // mt_rand() is not cryptographically secure and must not be used for IDs.
            $b = random_bytes(16);
            $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); // version 4
            $b[8] = chr((ord($b[8]) & 0x3f) | 0x80); // variant RFC 4122
            $requestId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
        }

        $actingAdminId  = isset($params['acting_admin_id'])  ? (int)$params['acting_admin_id']  : null;
        $targetClientId = isset($params['target_client_id']) ? (int)$params['target_client_id'] : 0;
        $action         = $params['action']          ?? 'UNKNOWN_ACTION';
        $provider       = $params['provider']        ?? null;
        $postId         = isset($params['post_id'])  ? (int)$params['post_id'] : null;
        $extPostId      = $params['external_post_id'] ?? null;
        $result         = in_array($params['result'] ?? 'success', ['success', 'failure', 'blocked'], true)
                          ? ($params['result'] ?? 'success')
                          : 'success';
        $detail         = isset($params['detail']) ? mb_substr((string)$params['detail'], 0, 1000) : null;
        $ip             = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        try {
            $pdo->prepare("
                INSERT INTO impersonation_audit_log
                    (acting_admin_id, target_client_id, action, provider,
                     post_id, external_post_id, ip_address, request_id, result, detail, created_at)
                VALUES
                    (:admin_id, :client_id, :action, :provider,
                     :post_id, :ext_post_id, :ip, :req_id, :result, :detail, NOW())
            ")->execute([
                'admin_id'   => $actingAdminId,
                'client_id'  => $targetClientId,
                'action'     => $action,
                'provider'   => $provider,
                'post_id'    => $postId,
                'ext_post_id' => $extPostId,
                'ip'         => $ip,
                'req_id'     => $requestId,
                'result'     => $result,
                'detail'     => $detail,
            ]);
        } catch (Throwable $e) {
            // Non-blocking — log failure does not break the main operation
            error_log('[ImpersonationAudit] Failed to write audit record: ' . $e->getMessage());
        }
    }
}
