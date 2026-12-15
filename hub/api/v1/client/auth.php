<?php

/**
 * Hub API v1 Client Authentication Handler
 * Endpoint: POST /api/v1/client/auth/login
 * Endpoint: POST /api/v1/client/auth/reset-password
 *
 * SECURITY NOTE: HTTP_REFERER is user-controlled and is intentionally NOT used
 * for authorization decisions. Origin trust is determined by HTTP_HOST (set by
 * the web-server virtual-host config) and the Hub's own client registry.
 */
require_once __DIR__ . '/../../../config/config.php';
$pdo = require __DIR__ . '/../../../db/connection.php';
require_once __DIR__ . '/../../../utils/logger.php';
require_once __DIR__ . '/../../../utils/mailer.php';

header('Content-Type: application/json');

if (!function_exists('getCleanDomain')) {
    function getCleanDomain($url)
    {
        $url = trim($url);
        if (empty($url))
            return '';
        if (strpos($url, 'http://') !== 0 && strpos($url, 'https://') !== 0) {
            $url = 'https://' . $url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            $host = $url;
        }
        $host = strtolower(trim($host));
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }
        return $host;
    }
}

// HTTP_HOST is set by the web-server's virtual-host configuration, making it
// reliable. HTTP_REFERER is browser-supplied and NOT used for trust decisions.
$requestHost = getCleanDomain($_SERVER['HTTP_HOST'] ?? '');
$dashboardHost = getCleanDomain(defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : (getenv('AGENCY_DASHBOARD_DOMAIN') ?: ''));

// HTTP_REFERER is only captured for audit/logging — never used for authorization.
$refererForLog = isset($_SERVER['HTTP_REFERER']) ? ($_SERVER['HTTP_REFERER']) : '';

$isAuthorized = false;

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// Token-based, credentials-based, or email-bound authentication endpoints don't require origin domain validation,
// as authorization is determined by possession of valid email & password or cryptographically secure token.
$action = $_GET['action'] ?? $input['action'] ?? '';
if (empty($action) && isset($_SERVER['REQUEST_URI'])) {
    if (preg_match('#/(forgot-password|forgot_password)#i', $_SERVER['REQUEST_URI'])) {
        $action = 'forgot_password';
    } elseif (preg_match('#/(reset-password|reset_password)#i', $_SERVER['REQUEST_URI'])) {
        $action = 'reset_password';
    } elseif (preg_match('#/login#i', $_SERVER['REQUEST_URI'])) {
        $action = 'login';
    }
}

if ($action === 'login' || $action === 'forgot_password' || $action === 'forgot-password' || $action === 'reset_password' || $action === 'reset-password') {
    $isAuthorized = true;
}

// 1. Allow if X-Internal-Secret is present and valid (server-to-server admin calls)
$internalSecret = $_SERVER['HTTP_X_INTERNAL_SECRET'] ?? '';
if (!empty($internalSecret) && defined('INTERNAL_SHARED_SECRET') && hash_equals(INTERNAL_SHARED_SECRET, $internalSecret)) {
    $isAuthorized = true;
}

// 2. Allow if HTTP_HOST matches the agency dashboard domain
if (!$isAuthorized && $requestHost !== '' && $requestHost === $dashboardHost) {
    $isAuthorized = true;
}

// 3. Allow local developer environments (HTTP_HOST only)
if (!$isAuthorized && in_array($requestHost, ['localhost', '127.0.0.1', '::1'], true)) {
    $isAuthorized = true;
}

// 4. Allow if HTTP_HOST matches any active client website domain in the Hub registry
if (!$isAuthorized && !empty($requestHost)) {
    try {
        $stmt = $pdo->query("SELECT website_url, local_dev_url FROM clients WHERE status = 'active'");
        $clientRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($clientRows as $row) {
            if (getCleanDomain($row['website_url'] ?? '') === $requestHost ||
                    getCleanDomain($row['local_dev_url'] ?? '') === $requestHost) {
                $isAuthorized = true;
                break;
            }
        }
    } catch (Exception $e) {
        log_message('error', 'Auth endpoint origin check: DB query failed', ['error' => $e->getMessage()]);
    }
}

if (!$isAuthorized) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'Access Denied: Request origin domain is unauthorized'
    ]);
    log_message('warning', "Auth endpoint access rejected: host unauthorized. Host: {$requestHost}", ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown', 'referer_log_only' => $refererForLog]);
    exit();
}

if ($action === 'login') {
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    if (empty($email) || empty($password)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Email and password are required.']);
        exit();
    }

    try {
        // 1. Rate limiting: Max 5 failed attempts in the last 2 minutes
        try {
            $stmt = $pdo->prepare('
                SELECT COUNT(*) FROM login_attempts 
                WHERE email = :email AND ip_address = :ip AND attempted_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
            ');
            $stmt->execute(['email' => $email, 'ip' => $ipAddress]);
            $failedAttempts = $stmt->fetchColumn();

            if ($failedAttempts >= 5) {
                http_response_code(429);
                echo json_encode(['success' => false, 'error' => 'Too many failed login attempts. Locked for 2 minutes.']);
                exit();
            }
        } catch (Exception $limiterEx) {
            // Non-blocking rate limiter fallback
        }

        // 2. Fetch user from central database
        $stmt = $pdo->prepare('
            SELECT id, client_id, password, role FROM users 
            WHERE LOWER(email) = LOWER(:email) 
            LIMIT 1
        ');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // 3. Verify password
        $passwordValid = false;
        if ($user && !empty($user['password'])) {
            $dbPass = trim($user['password']);
            if (password_verify($password, $dbPass)) {
                $passwordValid = true;
            } elseif ($dbPass === $password) {
                $passwordValid = true;
                try {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$newHash, $user['id']]);
                } catch (Exception $e) {
                }
            } elseif (md5($password) === $dbPass) {
                $passwordValid = true;
                try {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$newHash, $user['id']]);
                } catch (Exception $e) {
                }
            }
        }

        if ($user && $passwordValid) {
            // Check client subscription status if role is client
            if ($user['role'] === 'client' && $user['client_id'] !== null) {
                $clientStmt = $pdo->prepare('SELECT status FROM clients WHERE id = :id LIMIT 1');
                $clientStmt->execute(['id' => $user['client_id']]);
                $clientStatus = $clientStmt->fetchColumn();

                if ($clientStatus === 'inactive') {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'error' => 'Your account subscription has expired or is inactive.']);
                    exit();
                }
            }

            // Clear login attempts
            try {
                $pdo
                    ->prepare('DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip')
                    ->execute(['email' => $email, 'ip' => $ipAddress]);
            } catch (Exception $clearEx) {
                // Non-blocking
            }

            // Update last login
            try {
                $pdo
                    ->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
                    ->execute(['id' => $user['id']]);
            } catch (Exception $upEx) {
                // Non-blocking
            }

            // 4. Generate Hub session key
            $sessionKey = bin2hex(random_bytes(32));
            $sessionKeyHash = hash('sha256', $sessionKey);
            $expiresAt = date('Y-m-d H:i:s', time() + 7200);  // 2 hours

            $sessionClientId = (!empty($user['client_id']) && (int) $user['client_id'] > 0) ? (int) $user['client_id'] : null;

            $stmtSession = $pdo->prepare('
                INSERT INTO hub_sso_sessions (session_key, client_id, user_id, expires_at)
                VALUES (:key, :client_id, :user_id, DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ');
            $stmtSession->bindValue(':key', $sessionKeyHash, PDO::PARAM_STR);  // Store SHA-256 hash in DB
            if ($sessionClientId === null) {
                $stmtSession->bindValue(':client_id', null, PDO::PARAM_NULL);
            } else {
                $stmtSession->bindValue(':client_id', $sessionClientId, PDO::PARAM_INT);
            }
            $stmtSession->bindValue(':user_id', (int) $user['id'], PDO::PARAM_INT);
            $stmtSession->execute();

            log_message('info', 'Login successful', ['email' => $email, 'user_id' => $user['id'], 'role' => $user['role']]);

            echo json_encode([
                'success' => true,
                'user_id' => (int) $user['id'],
                'client_id' => $sessionClientId,
                'role' => $user['role'],
                'hub_session_key' => $sessionKey  // Return raw key once to browser/client
            ]);
        } else {
            // Log failure attempt
            try {
                $pdo
                    ->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (:email, :ip)')
                    ->execute(['email' => $email, 'ip' => $ipAddress]);
            } catch (Exception $logEx) {
                // Non-blocking
            }

            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Incorrect email or password.']);
        }
    } catch (Exception $e) {
        log_message('error', 'Login endpoint failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'An internal server error occurred during login.']);
    }
} elseif ($action === 'forgot_password' || $action === 'forgot-password') {
    // Generate a password reset token for the given email
    $email = trim($input['email'] ?? '');

    if (empty($email)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Email address is required.']);
        exit();
    }

    try {
        $stmt = $pdo->prepare('SELECT id, client_id, email FROM users WHERE LOWER(TRIM(email)) = LOWER(TRIM(:email)) LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Delete any existing password reset tokens for this user first
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = :user_id')->execute(['user_id' => $user['id']]);

            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);  // Store only the hash, never the raw token

            $pdo->prepare('
                INSERT INTO password_resets (user_id, reset_token, expires_at)
                VALUES (:user_id, :token, DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ')->execute([
                'user_id' => $user['id'],
                'token' => $tokenHash,  // SHA-256 hash stored — raw token only in email link
            ]);

            // Construct password reset link using provided base URL or registered website URL from DB
            $resetBaseUrl = trim($input['reset_base_url'] ?? '');
            
            // If provided URL is empty or localhost while on production, construct from DB
            $isReqLocal = in_array(strtolower($_SERVER['HTTP_HOST'] ?? ''), ['localhost', '127.0.0.1'], true);
            if (empty($resetBaseUrl) || (!$isReqLocal && strpos($resetBaseUrl, 'localhost') !== false)) {
                $resetBaseUrl = '';
                if (!empty($user['client_id'])) {
                    $cStmt = $pdo->prepare('SELECT local_dev_url, website_url FROM clients WHERE id = :cid LIMIT 1');
                    $cStmt->execute(['cid' => $user['client_id']]);
                    $cRow = $cStmt->fetch();
                    $webUrl = trim($cRow['website_url'] ?? '');
                    $devUrl = trim($cRow['local_dev_url'] ?? '');
                    if (!empty($webUrl) && ($isReqLocal || strpos($webUrl, 'localhost') === false)) {
                        $resetBaseUrl = $webUrl;
                    } elseif (!empty($devUrl)) {
                        $resetBaseUrl = $devUrl;
                    }
                }
            }

            if (empty($resetBaseUrl)) {
                // Fallback: agency dashboard domain from configuration
                $agencyDomain = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : 'visioncodeb.com';
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $resetBaseUrl = $scheme . '://' . $agencyDomain;
            }
            $cleanBase = rtrim($resetBaseUrl, '/');
            if (!preg_match('#/(dashboard|social-dashboard|auth)$#i', $cleanBase) && !empty($cRow['website_url']) && preg_match('#/(dashboard|social-dashboard)#i', $cRow['website_url'])) {
                $cleanBase .= parse_url($cRow['website_url'], PHP_URL_PATH);
                $cleanBase = rtrim($cleanBase, '/');
            }
            if (!preg_match('#/auth$#i', $cleanBase)) {
                $cleanBase .= '/auth';
            }
            $resetLink = $cleanBase . '/reset_password.php?token=' . urlencode($token);

            // All sender details come from env — no hardcoded domain or brand name
            $agencyDomain  = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : (getenv('AGENCY_DASHBOARD_DOMAIN') ?: '');
            $agencyName    = getenv('AGENCY_NAME') ?: $agencyDomain;
            $mailFrom      = defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : (getenv('MAIL_FROM_ADDRESS') ?: ('noreply@' . $agencyDomain));
            $mailFromName  = defined('MAIL_FROM_NAME')    ? MAIL_FROM_NAME    : (getenv('MAIL_FROM_NAME')    ?: $agencyName);
            $subject       = 'Password Reset Request - ' . $agencyName;

            $resetMessage = '
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title>Password Reset Request</title>
            </head>
            <body style="font-family: Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 20px; color: #333333;">
                <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <tr style="background-color: #2b5aed; color: #ffffff;">
                        <td style="padding: 24px 30px; text-align: center;">
                            <h1 style="margin: 0; font-size: 24px; font-weight: bold;">' . htmlspecialchars($agencyName) . ' Workspace</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 30px;">
                            <h2 style="margin-top: 0; font-size: 20px; color: #1e293b;">Password Reset Request</h2>
                            <p style="font-size: 15px; line-height: 1.6; color: #475569;">
                                We received a request to reset the password for your account associated with <strong>' . htmlspecialchars($email) . '</strong>.
                            </p>
                            <p style="font-size: 15px; line-height: 1.6; color: #475569;">
                                Click the button below to reset your password:
                            </p>
                            <div style="text-align: center; margin: 30px 0;">
                                <a href="' . htmlspecialchars($resetLink) . '" style="display: inline-block; padding: 12px 28px; background-color: #2b5aed; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 15px;">Reset Password</a>
                            </div>
                            <p style="font-size: 13px; line-height: 1.5; color: #64748b;">
                                If the button above does not work, copy and paste this URL into your browser:<br>
                                <a href="' . htmlspecialchars($resetLink) . '" style="color: #2b5aed; word-break: break-all;">' . htmlspecialchars($resetLink) . '</a>
                            </p>
                            <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 25px 0;">
                            <p style="font-size: 12px; color: #94a3b8; margin-bottom: 0;">
                                If you did not request a password reset, you can safely ignore this email.
                            </p>
                        </td>
                    </tr>
                </table>
            </body>
            </html>
            ';

            require_once __DIR__ . '/../../utils/mailer.php';
            $sent = sendEmail($email, $subject, $resetMessage, $mailFrom, $mailFromName);

            if ($sent) {
                log_message('info', 'Password reset email sent to ' . $email);
            } else {
                log_message('error', 'Failed sending password reset email to ' . $email);
            }
        } else {
            log_message('info', 'Password reset requested for non-existent email: ' . $email);
        }

        echo json_encode([
            'success' => true,
            'message' => 'If an account with that email address exists, a password reset link has been sent.'
        ]);
    } catch (Exception $e) {
        log_message('error', 'forgot_password failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Internal server error.']);
    }
} elseif ($action === 'reset_password' || $action === 'reset-password') {
    // Client password update / setup
    $token = $input['token'] ?? '';
    $userId = isset($input['user_id']) ? (int) $input['user_id'] : 0;
    $password = $input['password'] ?? '';

    if (empty($password) || strlen($password) < 8) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Password must be at least 8 characters long.']);
        exit();
    }

    try {
        $validToken = false;

        if (!empty($token)) {
            // Reset token flow — use MySQL internal clock to evaluate expiration
            $stmt = $pdo->prepare('
                SELECT id, user_id, reset_token, expires_at, used,
                       IF(expires_at < NOW(), 1, 0) as is_expired
                FROM password_resets 
                WHERE reset_token = :token_hash OR reset_token = :plain_token
                ORDER BY id DESC
                LIMIT 1
            ');
            $stmt->execute([
                'token_hash' => hash('sha256', $token),
                'plain_token' => $token
            ]);
            $resetData = $stmt->fetch();

            if (!$resetData) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Invalid password reset token.']);
                exit();
            } elseif ($resetData['used'] == 1) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'This password reset token has already been used.']);
                exit();
            } elseif (!empty($resetData['is_expired'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'This password reset token has expired.']);
                exit();
            }

            $userId = (int) $resetData['user_id'];
            $validToken = true;
        } else {
            // Logged in user settings update (relies on auth middleware verification)
            // authenticate_request.php must be included before reset_password if token is empty
            // We verify the token check or direct session key authentication here
            $headers = getallheaders();
            $sessionKey = $_SERVER['HTTP_X_HUB_SESSION_KEY'] ?? $headers['X-Hub-Session-Key'] ?? $headers['x-hub-session-key'] ?? '';

            if (!empty($sessionKey)) {
                $stmt = $pdo->prepare('
                    SELECT user_id FROM hub_sso_sessions 
                    WHERE session_key = :key AND expires_at > NOW() 
                    LIMIT 1
                ');
                $stmt->execute(['key' => $sessionKey]);
                $authUserId = $stmt->fetchColumn();
                if ($authUserId && (int) $authUserId === $userId) {
                    $validToken = true;
                }
            }
        }

        if ($validToken && $userId > 0) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();

            // 1. Update user password
            $stmt = $pdo->prepare('UPDATE users SET password = :hash WHERE id = :id');
            $stmt->execute(['hash' => $hashed, 'id' => $userId]);

            // 2. Mark token as used if token flow (Atomic consumption guard)
            if (!empty($token) && !empty($resetData['id'])) {
                $stmtToken = $pdo->prepare('
                    UPDATE password_resets 
                    SET used = 1 
                    WHERE id = :reset_id AND used = 0
                ');
                $stmtToken->execute([
                    'reset_id' => $resetData['id']
                ]);
                if ($stmtToken->rowCount() !== 1) {
                    $pdo->rollBack();
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'This password reset token is invalid, expired, or has already been used.']);
                    exit();
                }
            }

            $pdo->commit();

            log_message('info', 'Password updated successfully for user ID ' . $userId);
            echo json_encode(['success' => true, 'message' => 'Password has been updated successfully.']);
        } else {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Unauthorized password reset request.']);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_message('error', 'Password reset failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'An internal server error occurred during password reset.']);
    }
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid action']);
}
