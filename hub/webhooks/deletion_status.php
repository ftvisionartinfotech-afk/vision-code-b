<?php
/**
 * User Data Deletion Status & Instructions Page.
 * Required for Meta App Review & Verification Compliance.
 * Endpoint: GET /hub/webhooks/deletion_status.php
 */

require_once __DIR__ . '/../config/config.php';

$code = $_GET['id'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Data Deletion Status</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background: #f8f9fc; color: #1e293b; padding: 40px 20px; line-height: 1.6; }
        .card { max-width: 600px; margin: 0 auto; background: #ffffff; padding: 32px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.06); border: 1px solid #e2e8f0; }
        h1 { font-size: 22px; color: #0f172a; margin-top: 0; }
        .code-box { background: #f1f5f9; padding: 12px 16px; border-radius: 6px; font-family: monospace; font-size: 14px; color: #2563eb; word-break: break-all; margin: 16px 0; border: 1px solid #cbd5e1; }
        .status-badge { display: inline-block; padding: 4px 12px; background: #e4f6ee; color: #1f9d6b; border-radius: 20px; font-weight: bold; font-size: 12px; margin-bottom: 16px; }
    </style>
</head>
<body>
    <div class="card">
        <span class="status-badge">✓ REQUEST PROCESSED</span>
        <h1>User Data Deletion Request</h1>
        <p>Your request to delete social media account data associated with this application has been completed.</p>
        
        <?php if (!empty($code)): ?>
            <p><strong>Confirmation Code:</strong></p>
            <div class="code-box"><?php echo htmlspecialchars($code); ?></div>
        <?php endif; ?>
        
        <p>All stored authentication tokens, cached posts, and platform interaction logs for your account have been permanently unlinked and deleted from our databases.</p>
        <p class="text-muted" style="color: #64748b; font-size: 13px; margin-bottom: 0;">If you have any further questions regarding data privacy, please contact workspace support.</p>
    </div>
</body>
</html>
