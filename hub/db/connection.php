<?php

/**
 * DB Connection.
 * Returns a shared PDO instance configured with error exceptions.
 */
require_once __DIR__ . '/../config/config.php';

if (!function_exists('ensureActivePdo')) {
    function ensureActivePdo(&$pdo)
    {
        try {
            if ($pdo instanceof PDO) {
                @$pdo->query('SELECT 1');
                return $pdo;
            }
        } catch (Throwable $e) {
            unset($GLOBALS['hub_pdo']);
        }
        $pdo = require __DIR__ . '/connection.php';
        return $pdo;
    }
}

if (isset($GLOBALS['hub_pdo']) && $GLOBALS['hub_pdo'] instanceof PDO) {
    try {
        @$GLOBALS['hub_pdo']->query('SELECT 1');
        return $GLOBALS['hub_pdo'];
    } catch (PDOException $e) {
        unset($GLOBALS['hub_pdo']);
    }
}

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $primaryEx) {
        $hostOnly = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0]);
        $isLocal = in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true);
        if ($isLocal) {
            try {
                $localDsn = 'mysql:host=127.0.0.1;port=3306;dbname=hub_db;charset=utf8mb4';
                $pdo = new PDO($localDsn, 'root', '', $options);
            } catch (PDOException $localEx) {
                throw $primaryEx;
            }
        } else {
            throw $primaryEx;
        }
    }
    try {
        $pdo->exec("SET time_zone = '+05:30'");
    } catch (Exception $tzEx) {
        // Gracefully ignore if database doesn't support setting timezone
    }
    $GLOBALS['hub_pdo'] = $pdo;

    // Ensure essential Hub schema tables exist
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS client_installations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL,
                install_key_hash VARCHAR(64) NOT NULL UNIQUE,
                status ENUM('active', 'suspended', 'revoked') DEFAULT 'active',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_used_at DATETIME NULL,
                INDEX idx_install_hash (install_key_hash),
                INDEX idx_client_id (client_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE IF NOT EXISTS login_attempts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(255) NOT NULL,
                ip_address VARCHAR(45) NOT NULL,
                attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_email_ip (email, ip_address, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE IF NOT EXISTS hub_sso_sessions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_key VARCHAR(64) NOT NULL UNIQUE,
                client_id INT NULL,
                user_id INT NULL,
                access_mode ENUM('client', 'admin_impersonation') DEFAULT 'client',
                expires_at DATETIME NOT NULL,
                revoked_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_used_at DATETIME NULL,
                INDEX idx_session_key (session_key),
                INDEX idx_client_user (client_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        try {
            $pdo->exec("ALTER TABLE hub_sso_sessions ADD COLUMN access_mode ENUM('client', 'admin_impersonation') DEFAULT 'client' AFTER user_id");
        } catch (Exception $alterEx) {
            // Column already exists
        }

        try {
            $pdo->exec('ALTER TABLE hub_sso_sessions ADD COLUMN revoked_at DATETIME NULL AFTER expires_at');
        } catch (Exception $alterEx2) {
            // Column already exists
        }

        // Ensure platform_posts schema table and columns exist
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS platform_posts (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    client_id INT NOT NULL,
                    platform VARCHAR(50) NOT NULL,
                    platform_post_id VARCHAR(255) NOT NULL,
                    message LONGTEXT NULL,
                    picture TEXT NULL,
                    attachments LONGTEXT NULL,
                    reactions LONGTEXT NULL,
                    comments_count INT DEFAULT 0,
                    shares_count INT DEFAULT 0,
                    impressions INT DEFAULT 0,
                    reach INT DEFAULT 0,
                    clicks INT DEFAULT 0,
                    engagement INT DEFAULT 0,
                    published_at DATETIME NULL,
                    created_time DATETIME NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    sync_status VARCHAR(50) DEFAULT 'synced',
                    last_synced_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_client_plat (client_id, platform),
                    UNIQUE KEY idx_client_plat_post (client_id, platform, platform_post_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");

            $ppCols = [
                'attachments'    => "LONGTEXT NULL",
                'reactions'      => "LONGTEXT NULL",
                'comments_count' => "INT DEFAULT 0",
                'shares_count'   => "INT DEFAULT 0",
                'impressions'    => "INT DEFAULT 0",
                'reach'          => "INT DEFAULT 0",
                'clicks'         => "INT DEFAULT 0",
                'engagement'     => "INT DEFAULT 0",
                'published_at'   => "DATETIME NULL",
                'created_time'   => "DATETIME NULL",
                'created_at'     => "DATETIME DEFAULT CURRENT_TIMESTAMP",
                'sync_status'    => "VARCHAR(50) DEFAULT 'synced'",
                'last_synced_at' => "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
            ];
            $existingCols = $pdo->query("SHOW COLUMNS FROM platform_posts")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            foreach ($ppCols as $col => $def) {
                if (!in_array($col, $existingCols, true)) {
                    @$pdo->exec("ALTER TABLE platform_posts ADD COLUMN `{$col}` {$def}");
                }
            }
        } catch (Exception $ppEx) {
            // Non-blocking
        }

        // Ensure platform_connections has last_synced_at
        try {
            $existingConnCols = $pdo->query("SHOW COLUMNS FROM platform_connections")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if (!in_array('last_synced_at', $existingConnCols, true)) {
                @$pdo->exec("ALTER TABLE platform_connections ADD COLUMN `last_synced_at` DATETIME NULL");
            }
        } catch (Exception $connEx) {
            // Non-blocking
        }

        // Ensure posts table has updated_at and visibility columns
        try {
            $existingPostCols = $pdo->query("SHOW COLUMNS FROM posts")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if (!in_array('updated_at', $existingPostCols, true)) {
                @$pdo->exec("ALTER TABLE posts ADD COLUMN `updated_at` DATETIME NULL");
            }
            if (!in_array('visibility', $existingPostCols, true)) {
                @$pdo->exec("ALTER TABLE posts ADD COLUMN `visibility` VARCHAR(20) DEFAULT 'public'");
            }
            if (!in_array('platform', $existingPostCols, true)) {
                @$pdo->exec("ALTER TABLE posts ADD COLUMN `platform` VARCHAR(50) NULL");
            }
        } catch (Exception $postsEx) {
            // Non-blocking
        }
    } catch (Exception $schemaEx) {
        // Non-blocking
    }

    return $pdo;
} catch (PDOException $e) {
    error_log('[Hub DB Error] ' . $e->getMessage());

    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Content-Type: application/json', true, 500);
        echo json_encode([
            'success' => false,
            'error' => 'Database service unavailable. Please try again later.'
        ]);
        exit();
    } else {
        throw new PDOException('Database connection failure', (int) $e->getCode());
    }
}
