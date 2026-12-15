-- Dashboard Database Schema (Fresh and Updated)
-- Cleaned of WhatsApp and Post-Editing references

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `analytics_cache`;
DROP TABLE IF EXISTS `client_hub_keys`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `posts_cache`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users Table (Staff & Admins only on Super Admin Dashboard; Clients authenticate via Hub API)
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `client_id` INT NULL DEFAULT NULL, -- NULL for agency staff/admin, set for client-role users
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('client', 'staff', 'admin') NOT NULL DEFAULT 'client',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `last_login_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Client Hub Keys Table (For mapping clients to their Hub API keys, if used by Super Admin)
CREATE TABLE `client_hub_keys` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `client_id` INT NOT NULL UNIQUE,
  `hub_api_key` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Posts Cache Table (Local plugin side cache)
CREATE TABLE `posts_cache` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `hub_post_id` INT NULL DEFAULT NULL,
  `client_id` INT NOT NULL,
  `content` TEXT NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'draft',
  `platform` VARCHAR(50) NOT NULL,
  `media_path` VARCHAR(512) DEFAULT NULL,
  `scheduled_at` TIMESTAMP NULL DEFAULT NULL,
  `published_at` TIMESTAMP NULL DEFAULT NULL,
  `external_post_id` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `retry_count` INT NOT NULL DEFAULT 0,
  `last_attempt_at` TIMESTAMP NULL DEFAULT NULL,
  `views_count` INT NOT NULL DEFAULT 0,
  `likes_count` INT NOT NULL DEFAULT 0,
  `comments_count` INT NOT NULL DEFAULT 0,
  `duration` VARCHAR(50) DEFAULT NULL,
  `shares_count` INT NOT NULL DEFAULT 0,
  `impressions_count` INT NOT NULL DEFAULT 0,
  `reach_count` INT NOT NULL DEFAULT 0,
  `clicks_count` INT NOT NULL DEFAULT 0,
  `engagement_count` INT NOT NULL DEFAULT 0,
  UNIQUE KEY `idx_hub_post` (`hub_post_id`),
  UNIQUE KEY `idx_platform_post` (`client_id`, `platform`, `external_post_id`),
  KEY `idx_status` (`status`),
  KEY `idx_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Password Resets Table
CREATE TABLE `password_resets` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `reset_token` VARCHAR(255) NOT NULL UNIQUE,
  `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `used` TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Login Attempts Table
CREATE TABLE `login_attempts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `email` VARCHAR(255) NOT NULL,
  `ip_address` VARCHAR(50) NOT NULL,
  `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_attempt_lookup` (`email`, `ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Analytics Cache Table
CREATE TABLE `analytics_cache` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `client_id` INT NOT NULL,
  `platform` VARCHAR(50) NOT NULL,
  `metric_name` VARCHAR(100) NOT NULL,
  `metric_value` TEXT NOT NULL,
  `period` VARCHAR(50) DEFAULT 'lifetime',
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_client_platform` (`client_id`, `platform`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Seed Default Admin User
-- Email: admin@ourcompany.com
-- Password: adminpassword (Bcrypt Hashed)
INSERT INTO `users` (`email`, `password`, `role`)
VALUES ('admin@ourcompany.com', '$2y$10$xRiv1SxQiiY3LlzbsXcHVuhtV.Zv6yfZnvs59H7.SjpiX3ysTSxD.', 'admin')
ON DUPLICATE KEY UPDATE id=id;
