<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Connection Successful</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f0f2f5; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .card { background: white; padding: 2.5rem; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; max-width: 400px; width: 100%; }
        h2 { color: #2e7d32; margin-bottom: 1rem; }
        p { color: #606770; font-size: 0.95rem; margin-bottom: 2rem; }
        .platform { font-weight: bold; text-transform: uppercase; color: #1565c0; }
        .spinner { width: 32px; height: 32px; border: 3px solid #e0e0e0; border-top-color: #2e7d32; border-radius: 50%; animation: spin 0.8s linear infinite; margin: 0 auto 1rem; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .countdown { font-size: 0.85rem; color: #888; }
    </style>
</head>
<body>
    <div class="card">
        <div class="spinner"></div>
        <h2>Connection Successful!</h2>
        <?php
        require_once __DIR__ . '/../config/config.php';
        require_once __DIR__ . '/../utils/logger.php';

        $state = trim($_GET['state'] ?? '');
        $platformParam = htmlspecialchars($_GET['platform'] ?? 'platform');
        $returnUrl = '';
        $agencyDomain = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : 'visioncodeb.com';

        if (!empty($state)) {
            try {
                $pdo = require __DIR__ . '/../db/connection.php';
                $stmt = $pdo->prepare("
                    SELECT ot.client_id, ot.provider, ot.dashboard_url, c.website_url, c.local_dev_url, c.status
                    FROM oauth_transactions ot
                    JOIN clients c ON ot.client_id = c.id
                    WHERE ot.state_token = :state AND c.status = 'active'
                    LIMIT 1
                ");
                $stmt->execute(['state' => $state]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($row) {
                    $platformParam = htmlspecialchars($row['provider'] ?: $platformParam);

                    // Use exact return URL provided during connection initiation
                    if (!empty($row['dashboard_url'])) {
                        $returnUrl = $row['dashboard_url'];
                    } else {
                        // Generic fallback to client's registered URL as stored
                        $returnUrl = $row['local_dev_url'] ?: ($row['website_url'] ?: '');
                    }
                }
            } catch (Exception $e) {
                log_message('error', 'OAuth Success: Database lookup failed for state', ['error' => $e->getMessage()]);
            }
        }

        // Append connection status query parameter if return URL exists
        if (!empty($returnUrl)) {
            $sep = (strpos($returnUrl, '?') !== false) ? '&' : '?';
            $returnUrl .= $sep . 'status=connected&platform=' . urlencode($platformParam);
        }
        ?>
        <p>Your <span class="platform"><?php echo $platformParam; ?></span> account has been successfully linked to the Hub.</p>
        <?php if (!empty($returnUrl)): ?>
        <p class="countdown">Redirecting you back to your dashboard...</p>
        <a href="<?php echo htmlspecialchars($returnUrl); ?>" style="display:inline-block; background:#2e7d32; color:white; border:none; padding:0.6rem 1.2rem; font-size:0.95rem; font-weight:bold; border-radius:6px; cursor:pointer; text-decoration:none; transition:background 0.2s; margin-bottom: 1rem;">Return to Dashboard</a>
        <script>
            // Auto-redirect after 1.5 seconds
            setTimeout(function() {
                window.location.href = <?php echo json_encode($returnUrl); ?>;
            }, 1500);
        </script>
        <?php else: ?>
        <p style="font-size:0.8rem; color:#888; margin-top: 0;">You can close this window now.</p>
        <?php endif; ?>
    </div>
</body>
</html>
