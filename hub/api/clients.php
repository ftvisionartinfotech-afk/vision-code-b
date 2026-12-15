<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $sessionPath = __DIR__ . '/../storage/sessions';
    if (!is_dir($sessionPath)) {
        @mkdir($sessionPath, 0777, true);
    }
    @session_save_path($sessionPath);
    @session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../utils/logger.php';
require_once __DIR__ . '/../utils/mailer.php';

// Retrieve headers safely across web server environments
$requestHeaders = function_exists('getallheaders') ? getallheaders() : [];
$adminKey = $requestHeaders['X-Hub-Admin-Key'] ?? ($requestHeaders['x-hub-admin-key'] ?? ($_SERVER['HTTP_X_HUB_ADMIN_KEY'] ?? null));

// Allow if:
// 1. Session token belongs to admin/staff user or valid session
// 2. OR admin session is active ($_SESSION['admin_authenticated'] === true)
// 3. OR server-to-server Admin Master Key header passed
$isStaffOrAdmin = in_array($user_role ?? '', ['admin', 'staff'], true) || (!empty($client_id) && $client_id > 0);
$isSessionAuthed = (!empty($_SESSION['admin_authenticated']) && $_SESSION['admin_authenticated'] === true);
$isMasterKeyAuthed = (!empty($adminKey) && is_string($adminKey) && defined('HUB_ADMIN_MASTER_KEY') && !empty(HUB_ADMIN_MASTER_KEY) && hash_equals(HUB_ADMIN_MASTER_KEY, $adminKey));

if (!$isStaffOrAdmin && !$isSessionAuthed && !$isMasterKeyAuthed) {
    http_response_code(401);
    log_message('warning', 'Unauthenticated attempt to access clients.php', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$pdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : require __DIR__ . '/../db/connection.php';

/**
 * Hard-deletes all associated data for a client in the Hub database.
 */
function deleteClientData(PDO $pdo, int $clientId)
{
    try {
        $pdo->beginTransaction();

        // 1. Delete from media_files (join with posts)
        $stmt = $pdo->prepare('SELECT id FROM posts WHERE client_id = :client_id');
        $stmt->execute(['client_id' => $clientId]);
        $postIds = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        if (!empty($postIds)) {
            $inQuery = implode(',', array_map('intval', $postIds));
            $pdo->exec("DELETE FROM media_files WHERE post_id IN ($inQuery)");
        }

        // 2. Delete posts and platform posts
        $pdo->prepare('DELETE FROM posts WHERE client_id = :client_id')->execute(['client_id' => $clientId]);
        $pdo->prepare('DELETE FROM platform_posts WHERE client_id = :client_id')->execute(['client_id' => $clientId]);

        // 3. Delete tokens and connections
        $stmt = $pdo->prepare('SELECT id FROM platform_connections WHERE client_id = :client_id');
        $stmt->execute(['client_id' => $clientId]);
        $connIds = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        if (!empty($connIds)) {
            $inQuery = implode(',', array_map('intval', $connIds));
            $pdo->exec("DELETE FROM platform_tokens WHERE platform_connection_id IN ($inQuery)");
        }

        $pdo->prepare('DELETE FROM platform_connections WHERE client_id = :client_id')->execute(['client_id' => $clientId]);

        // 4. Delete user accounts, password resets, and sso sessions
        $stmtUserIds = $pdo->prepare('SELECT id FROM users WHERE client_id = :client_id');
        $stmtUserIds->execute(['client_id' => $clientId]);
        $uIds = $stmtUserIds->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!empty($uIds)) {
            $inUsers = implode(',', array_map('intval', $uIds));
            $pdo->exec("DELETE FROM password_resets WHERE user_id IN ($inUsers)");
            $pdo->exec("DELETE FROM hub_sso_sessions WHERE user_id IN ($inUsers)");
        }
        $pdo->exec("DELETE FROM password_resets WHERE user_id NOT IN (SELECT id FROM users)");
        $pdo->prepare('DELETE FROM users WHERE client_id = :client_id')->execute(['client_id' => $clientId]);

        // 5. Delete analytics cache, installations, and client record
        $pdo->prepare('DELETE FROM analytics_cache WHERE client_id = :client_id')->execute(['client_id' => $clientId]);
        try {
            $pdo->prepare('DELETE FROM client_installations WHERE client_id = :client_id')->execute(['client_id' => $clientId]);
        } catch (Exception $ex) {
        }
        try {
            $pdo->prepare('DELETE FROM client_hub_keys WHERE client_id = :client_id')->execute(['client_id' => $clientId]);
        } catch (Exception $ex) {
        }
        $pdo->prepare('DELETE FROM clients WHERE id = :client_id')->execute(['client_id' => $clientId]);

        $pdo->commit();
        log_message('info', "Successfully hard-deleted all Hub database records for client {$clientId}.");
        return true;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_message('error', "Failed to delete client {$clientId} data in Hub: " . $e->getMessage());
        return false;
    }
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

    $action = $input['action'] ?? 'create';
    $targetClientId = isset($input['client_id']) ? (int) $input['client_id'] : 0;

    if ($action === 'create' || $action === 'update') {
        $name = $input['name'] ?? '';
        $websiteUrl = $input['website_url'] ?? '';
        $localDevUrl = isset($input['local_dev_url']) ? trim($input['local_dev_url']) : null;
        if (empty($name) || empty($websiteUrl)) {
            header('Content-Type: application/json', true, 400);
            echo json_encode([
                'success' => false,
                'error' => 'Missing required fields: name, website_url'
            ]);
            exit();
        }
    }

    if ($action === 'delete') {
        if ($targetClientId <= 0) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => 'Missing or invalid client_id for delete action.']);
            exit();
        }
        $ok = deleteClientData($pdo, $targetClientId);
        if ($ok) {
            header('Content-Type: application/json', true, 200);
            echo json_encode(['success' => true, 'message' => 'Client account and all associated data permanently deleted.']);
        } else {
            header('Content-Type: application/json', true, 500);
            echo json_encode(['success' => false, 'error' => 'Failed to delete client data from Hub.']);
        }
        exit();
    }

    if ($action === 'extend') {
        if ($targetClientId <= 0) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => 'Missing or invalid client_id for extend action.']);
            exit();
        }
        try {
            $stmt = $pdo->prepare("
                UPDATE clients 
                SET expiry_date = DATE_ADD(IFNULL(expiry_date, NOW()), INTERVAL 1 YEAR), status = 'active', inactive_since = NULL
                WHERE id = :client_id
            ");
            $stmt->execute(['client_id' => $targetClientId]);

            // Fetch updated expiry date
            $stmtExpiry = $pdo->prepare('SELECT expiry_date FROM clients WHERE id = :client_id LIMIT 1');
            $stmtExpiry->execute(['client_id' => $targetClientId]);
            $newExpiry = $stmtExpiry->fetchColumn();

            log_message('info', "Extended subscription plan for client {$targetClientId} by 1 year", ['expiry_date' => $newExpiry]);
            header('Content-Type: application/json', true, 200);
            echo json_encode([
                'success' => true,
                'message' => 'Subscription plan extended successfully.',
                'expiry_date' => $newExpiry
            ]);
        } catch (Exception $e) {
            log_message('error', "Plan extension failed for client {$targetClientId}", ['error' => $e->getMessage()]);
            header('Content-Type: application/json', true, 500);
            echo json_encode(['success' => false, 'error' => 'Plan extension failed.']);
        }
        exit();
    }

    if ($action === 'status') {
        $newStatus = $input['status'] ?? '';
        if ($targetClientId <= 0 || !in_array($newStatus, ['active', 'inactive'], true)) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => 'Missing or invalid client_id or status value.']);
            exit();
        }
        try {
            $inactiveSince = ($newStatus === 'inactive') ? date('Y-m-d H:i:s') : null;
            $stmt = $pdo->prepare('
                UPDATE clients 
                SET status = :status, inactive_since = :inactive_since
                WHERE id = :client_id
            ');
            $stmt->execute([
                'status' => $newStatus,
                'inactive_since' => $inactiveSince,
                'client_id' => $targetClientId
            ]);
            log_message('info', "Updated client {$targetClientId} status to {$newStatus}");
            header('Content-Type: application/json', true, 200);
            echo json_encode(['success' => true, 'message' => "Client status updated to {$newStatus} successfully."]);
        } catch (Exception $e) {
            log_message('error', "Status update failed for client {$targetClientId}", ['error' => $e->getMessage()]);
            header('Content-Type: application/json', true, 500);
            echo json_encode(['success' => false, 'error' => 'Status update failed.']);
        }
        exit();
    }

    if ($action === 'resend_setup_link') {
        if ($targetClientId <= 0) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => 'Missing or invalid client_id for resend_setup_link action.']);
            exit();
        }
        try {
            $stmtC = $pdo->prepare('SELECT id, name, website_url, local_dev_url FROM clients WHERE id = :cid LIMIT 1');
            $stmtC->execute(['cid' => $targetClientId]);
            $clientRow = $stmtC->fetch();
            if (!$clientRow) {
                header('Content-Type: application/json', true, 404);
                echo json_encode(['success' => false, 'error' => 'Client profile not found.']);
                exit();
            }

            $stmtU = $pdo->prepare('SELECT id, email FROM users WHERE client_id = :cid ORDER BY id ASC LIMIT 1');
            $stmtU->execute(['cid' => $targetClientId]);
            $userRow = $stmtU->fetch();

            $clientEmail = !empty($userRow['email']) ? $userRow['email'] : trim($input['email'] ?? '');
            if (empty($clientEmail)) {
                header('Content-Type: application/json', true, 400);
                echo json_encode(['success' => false, 'error' => 'No user email associated with this client profile.']);
                exit();
            }

            if (!$userRow) {
                $tempPass = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                $stmtIns = $pdo->prepare("INSERT INTO users (client_id, email, password, role) VALUES (:cid, :email, :pass, 'client')");
                $stmtIns->execute(['cid' => $targetClientId, 'email' => $clientEmail, 'pass' => $tempPass]);
                $userId = $pdo->lastInsertId();
            } else {
                $userId = (int)$userRow['id'];
            }

            // Clear previous tokens
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = :user_id')->execute(['user_id' => $userId]);

            $setupToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $setupToken);

            $pdo->prepare('
                INSERT INTO password_resets (user_id, reset_token, expires_at)
                VALUES (:user_id, :token, DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ')->execute(['user_id' => $userId, 'token' => $tokenHash]);

            $dashUrl = !empty($clientRow['local_dev_url']) ? $clientRow['local_dev_url'] : $clientRow['website_url'];
            $setupLink = rtrim($dashUrl, '/') . '/auth/reset_password.php?token=' . urlencode($setupToken);

            $agencyDomain = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : (getenv('AGENCY_DASHBOARD_DOMAIN') ?: '');
            $agencyName   = getenv('AGENCY_NAME') ?: $agencyDomain;
            $mailFrom     = defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : (getenv('MAIL_FROM_ADDRESS') ?: 'noreply@' . $agencyDomain);
            $mailFromName = defined('MAIL_FROM_NAME')    ? MAIL_FROM_NAME    : (getenv('MAIL_FROM_NAME')    ?: $agencyName);
            $subject      = 'Set Up Your ' . $agencyName . ' Workspace Password';

            $welcomeMessage = '
            <!DOCTYPE html>
            <html>
            <head><meta charset="UTF-8"><title>Set Up Your Password</title></head>
            <body style="font-family: Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 20px; color: #333333;">
                <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <tr style="background-color: #2b5aed; color: #ffffff;">
                        <td style="padding: 24px 30px; text-align: center;">
                            <h1 style="margin: 0; font-size: 24px; font-weight: bold;">' . htmlspecialchars($agencyName) . ' Workspace</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 30px;">
                            <h2 style="margin-top: 0; font-size: 20px; color: #1e293b;">Hello, ' . htmlspecialchars($clientRow['name']) . '!</h2>
                            <p style="font-size: 15px; line-height: 1.6; color: #475569;">
                                Click the button below to set up or update your workspace account password:
                            </p>
                            <div style="text-align: center; margin: 30px 0;">
                                <a href="' . htmlspecialchars($setupLink) . '" style="display: inline-block; padding: 12px 28px; background-color: #2b5aed; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 15px;">Set Up Your Password</a>
                            </div>
                            <p style="font-size: 13px; line-height: 1.5; color: #64748b;">
                                If the button above does not work, copy and paste this URL into your browser:<br>
                                <a href="' . htmlspecialchars($setupLink) . '" style="color: #2b5aed; word-break: break-all;">' . htmlspecialchars($setupLink) . '</a>
                            </p>
                            <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 25px 0;">
                            <p style="font-size: 12px; color: #94a3b8; margin-bottom: 0;">
                                This link will expire in 24 hours.
                            </p>
                        </td>
                    </tr>
                </table>
            </body>
            </html>';

            $mailSent = sendEmail($clientEmail, $subject, $welcomeMessage, $mailFrom, $mailFromName);

            header('Content-Type: application/json', true, 200);
            echo json_encode([
                'success' => true,
                'message' => 'Password setup link generated and dispatched successfully.',
                'setup_token' => $setupToken,
                'setup_link' => $setupLink,
                'mail_sent' => $mailSent
            ]);
            exit();
        } catch (Exception $e) {
            log_message('error', "Failed to resend setup link for client {$targetClientId}", ['error' => $e->getMessage()]);
            header('Content-Type: application/json', true, 500);
            echo json_encode(['success' => false, 'error' => 'Failed to generate setup link.']);
            exit();
        }
    }

    if ($action === 'update') {
        if ($targetClientId <= 0) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => 'Missing or invalid client_id for update action.']);
            exit();
        }
        $name = trim($input['name'] ?? '');
        $websiteUrl = trim($input['website_url'] ?? '');
        $localDevUrl = isset($input['local_dev_url']) ? trim($input['local_dev_url']) : null;
        if (empty($name) || empty($websiteUrl)) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => 'Missing required fields: name, website_url']);
            exit();
        }
        try {
            $stmt = $pdo->prepare("
                UPDATE clients 
                SET name = :name, website_url = :website_url, local_dev_url = :local_dev_url
                WHERE id = :client_id
            ");
            $stmt->execute([
                'name'          => $name,
                'website_url'   => $websiteUrl,
                'local_dev_url' => $localDevUrl,
                'client_id'     => $targetClientId
            ]);

            log_message('info', "Updated client information for client #{$targetClientId}");
            header('Content-Type: application/json', true, 200);
            echo json_encode(['success' => true, 'message' => 'Client profile updated successfully.']);
        } catch (Exception $e) {
            log_message('error', "Client update failed for client #{$targetClientId}", ['error' => $e->getMessage()]);
            header('Content-Type: application/json', true, 500);
            echo json_encode(['success' => false, 'error' => 'Client profile update failed.']);
        }
        exit();
    }

    try {
        $pdo->beginTransaction();

        $email = trim($input['email'] ?? '');
        $setupToken = null;
        $setupLink = null;
        $mailSent = false;

        // If email provided, purge any orphaned users without valid client_id before checking existence
        if (!empty($email)) {
            $pdo->prepare("
                DELETE pr FROM password_resets pr
                JOIN users u ON pr.user_id = u.id
                LEFT JOIN clients c ON u.client_id = c.id
                WHERE LOWER(u.email) = LOWER(:email) AND c.id IS NULL
            ")->execute(['email' => $email]);

            $pdo->prepare("
                DELETE u FROM users u
                LEFT JOIN clients c ON u.client_id = c.id
                WHERE LOWER(u.email) = LOWER(:email) AND c.id IS NULL
            ")->execute(['email' => $email]);

            $stmtUserCheck = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
            $stmtUserCheck->execute(['email' => $email]);
            if ($stmtUserCheck->fetch()) {
                $pdo->rollBack();
                header('Content-Type: application/json', true, 400);
                echo json_encode([
                    'success' => false,
                    'error' => 'A user account with this email address already exists in the Hub.'
                ]);
                exit();
            }
        }

        // 1. Insert new client
        $stmt = $pdo->prepare("
            INSERT INTO clients (name, website_url, local_dev_url, expiry_date, status, inactive_since)
            VALUES (:name, :website_url, :local_dev_url, DATE_ADD(NOW(), INTERVAL 1 YEAR), 'active', NULL)
        ");
        $stmt->execute([
            'name' => $name,
            'website_url' => $websiteUrl,
            'local_dev_url' => $localDevUrl
        ]);
        $clientId = $pdo->lastInsertId();

        // 2. If email provided, create client user and generate password setup token
        $setupToken = null;
        $setupLink = null;
        $mailSent = false;

        if (!empty($email)) {
            $tempPass = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            $stmtUser = $pdo->prepare("
                INSERT INTO users (client_id, email, password, role)
                VALUES (:client_id, :email, :password, 'client')
            ");
            $stmtUser->execute([
                'client_id' => $clientId,
                'email' => $email,
                'password' => $tempPass
            ]);
            $newUserId = $pdo->lastInsertId();

            // Clear any existing password reset tokens for this user first
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = :user_id')->execute(['user_id' => $newUserId]);

            $setupToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $setupToken);

            $stmtReset = $pdo->prepare('
                INSERT INTO password_resets (user_id, reset_token, expires_at)
                VALUES (:user_id, :token, DATE_ADD(NOW(), INTERVAL 24 HOUR))
            ');
            $stmtReset->execute([
                'user_id' => $newUserId,
                'token' => $tokenHash,
            ]);

            // Use the website_url as the dashboard base — the /dashboard subfolder is the client install
            $dashUrl = !empty($localDevUrl) ? $localDevUrl : $websiteUrl;
            $setupLink = rtrim($dashUrl, '/') . '/auth/reset_password.php?token=' . urlencode($setupToken);

            // All sender details come from env — no hardcoded domain or brand name
            $agencyDomain = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : (getenv('AGENCY_DASHBOARD_DOMAIN') ?: '');
            $agencyName   = getenv('AGENCY_NAME') ?: $agencyDomain;
            $mailFrom     = defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : (getenv('MAIL_FROM_ADDRESS') ?: 'noreply@' . $agencyDomain);
            $mailFromName = defined('MAIL_FROM_NAME')    ? MAIL_FROM_NAME    : (getenv('MAIL_FROM_NAME')    ?: $agencyName);
            $subject      = 'Welcome to ' . $agencyName . ' — Set Up Your Workspace Password';

            $welcomeMessage = '
            <!DOCTYPE html>
            <html>
            <head><meta charset="UTF-8"><title>Set Up Your Password</title></head>
            <body style="font-family: Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 20px; color: #333333;">
                <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <tr style="background-color: #2b5aed; color: #ffffff;">
                        <td style="padding: 24px 30px; text-align: center;">
                            <h1 style="margin: 0; font-size: 24px; font-weight: bold;">' . htmlspecialchars($agencyName) . ' Workspace</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 30px;">
                            <h2 style="margin-top: 0; font-size: 20px; color: #1e293b;">Welcome, ' . htmlspecialchars($name) . '!</h2>
                            <p style="font-size: 15px; line-height: 1.6; color: #475569;">
                                An account has been created for your workspace on <strong>' . htmlspecialchars($websiteUrl) . '</strong>.
                            </p>
                            <p style="font-size: 15px; line-height: 1.6; color: #475569;">
                                Click the button below to set up your password and access your social media dashboard:
                            </p>
                            <div style="text-align: center; margin: 30px 0;">
                                <a href="' . htmlspecialchars($setupLink) . '" style="display: inline-block; padding: 12px 28px; background-color: #2b5aed; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 15px;">Set Up Your Password</a>
                            </div>
                            <p style="font-size: 13px; line-height: 1.5; color: #64748b;">
                                If the button above does not work, copy and paste this URL into your browser:<br>
                                <a href="' . htmlspecialchars($setupLink) . '" style="color: #2b5aed; word-break: break-all;">' . htmlspecialchars($setupLink) . '</a>
                            </p>
                            <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 25px 0;">
                            <p style="font-size: 12px; color: #94a3b8; margin-bottom: 0;">
                                This link will expire in 24 hours. If you did not request this account, please contact support.
                            </p>
                        </td>
                    </tr>
                </table>
            </body>
            </html>';

            $mailSent = sendEmail($email, $subject, $welcomeMessage, $mailFrom, $mailFromName);
        }

        $pdo->commit();
        log_message('info', 'Created new Hub client via Dashboard Admin API', ['client_id' => $clientId, 'name' => $name, 'email' => $email]);

        header('Content-Type: application/json', true, 201);
        echo json_encode([
            'success' => true,
            'client_id' => (int) $clientId,
            'name' => $name,
            'website_url' => $websiteUrl,
            'setup_token' => $setupToken,
            'setup_link' => $setupLink,
            'mail_sent' => $mailSent
        ]);
    } catch (Exception $e) {
        $pdo->rollBack();
        log_message('error', 'Failed to create client in Hub database', ['exception' => $e->getMessage()]);
        header('Content-Type: application/json', true, 500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to create client due to a database transaction error.'
        ]);
    }
    exit();
}

if ($method === 'GET') {
    $targetClientId = isset($_GET['client_id']) ? (int) $_GET['client_id'] : 0;

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    if ($targetClientId <= 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT c.id, c.name, c.website_url, c.local_dev_url, c.created_at, c.status, c.expiry_date, c.inactive_since, COUNT(pc.id) as connection_count
                FROM clients c
                LEFT JOIN platform_connections pc ON c.id = pc.client_id AND pc.status = 'connected'
                GROUP BY c.id, c.name, c.website_url, c.local_dev_url, c.created_at, c.status, c.expiry_date, c.inactive_since
                ORDER BY c.created_at DESC
            ");
            $stmt->execute();
            $clientsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

            header('Content-Type: application/json', true, 200);
            echo json_encode([
                'success' => true,
                'clients' => $clientsList
            ]);
            exit();
        } catch (Exception $e) {
            log_message('error', 'Database list query error in clients.php', ['error' => $e->getMessage()]);
            header('Content-Type: application/json', true, 500);
            echo json_encode(['success' => false, 'error' => 'Failed to retrieve clients list.']);
            exit();
        }
    }

    try {
        $stmt = $pdo->prepare('SELECT id, name, website_url, local_dev_url, created_at, status, expiry_date, inactive_since FROM clients WHERE id = :client_id LIMIT 1');
        $stmt->execute(['client_id' => $targetClientId]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$client) {
            header('Content-Type: application/json', true, 404);
            echo json_encode(['success' => false, 'error' => 'Client not found.']);
            exit();
        }

        header('Content-Type: application/json', true, 200);
        echo json_encode([
            'success' => true,
            'client' => [
                'id' => (int) $client['id'],
                'name' => $client['name'],
                'website_url' => $client['website_url'],
                'local_dev_url' => $client['local_dev_url'],
                'created_at' => $client['created_at'],
                'status' => $client['status'],
                'expiry_date' => $client['expiry_date'],
                'inactive_since' => $client['inactive_since']
            ]
        ]);
        exit();
    } catch (Exception $e) {
        log_message('error', "Failed to retrieve client {$targetClientId}", ['error' => $e->getMessage()]);
        header('Content-Type: application/json', true, 500);
        echo json_encode(['success' => false, 'error' => 'Failed to retrieve client.']);
        exit();
    }
}

header('Content-Type: application/json', true, 405);
echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
exit();
