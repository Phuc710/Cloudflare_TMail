-- ============================================================================
-- KaiMail - Complete Master Database Schema & Default Seed
-- ============================================================================
-- Compatible: MySQL 5.7+ / MySQL 8.0+ / MariaDB 10.3+
-- Usage (phpMyAdmin / Hosting): Select target database first, then import.
-- Optional (CLI fresh DB):
--   CREATE DATABASE IF NOT EXISTS `kaishopi_kaimail` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--   USE `kaishopi_kaimail`;
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- 1. TABLE: domains
-- Description: Quản lý tên miền nhận email (hệ thống & custom domain)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `domains` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `domain` VARCHAR(255) NOT NULL UNIQUE,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `webhook_secret` VARCHAR(64) NULL,
    `verify_token` VARCHAR(64) NULL,
    `type` ENUM('system', 'custom') NOT NULL DEFAULT 'system',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_domain` (`domain`),
    INDEX `idx_active` (`is_active`),
    INDEX `idx_type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. TABLE: emails
-- Description: Hộp thư tạm thời được tạo
-- ============================================================================
CREATE TABLE IF NOT EXISTS `emails` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `domain_id` INT NOT NULL,
    `email` VARCHAR(255) NOT NULL UNIQUE,
    `name_type` ENUM('vn', 'en', 'custom') DEFAULT 'en',
    `is_done` TINYINT(1) NOT NULL DEFAULT 0,
    `created_by` VARCHAR(20) DEFAULT 'user',
    `note` VARCHAR(500) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`domain_id`) REFERENCES `domains`(`id`) ON DELETE CASCADE,
    INDEX `idx_email` (`email`),
    INDEX `idx_domain_id` (`domain_id`),
    INDEX `idx_created_by` (`created_by`),
    INDEX `idx_emails_createdby_createdat` (`created_by`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. TABLE: messages
-- Description: Thư đến trong từng temp mail
-- ============================================================================
CREATE TABLE IF NOT EXISTS `messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email_id` INT NOT NULL,
    `from_email` VARCHAR(255) NOT NULL,
    `from_name` VARCHAR(255) DEFAULT '',
    `subject` VARCHAR(500) DEFAULT '(No subject)',
    `snippet` VARCHAR(255) DEFAULT '',
    `body_text` LONGTEXT,
    `body_html` LONGTEXT,
    `message_id` VARCHAR(255) NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `received_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`email_id`) REFERENCES `emails`(`id`) ON DELETE CASCADE,
    INDEX `idx_email_id` (`email_id`),
    INDEX `idx_received` (`received_at`),
    INDEX `idx_messages_email_received` (`email_id`, `received_at`),
    INDEX `idx_messages_email_read` (`email_id`, `is_read`),
    FULLTEXT INDEX `idx_content_search` (`subject`, `body_text`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. TABLE: api_tokens
-- Description: Quản lý API Token đa người dùng (Multi-tenant)
-- ============================================================================
CREATE TABLE IF NOT EXISTS `api_tokens` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `key_id` VARCHAR(48) NOT NULL UNIQUE,
    `secret_key` VARCHAR(64) NOT NULL,
    `rate_limit_per_min` INT DEFAULT 120,
    `total_requests` BIGINT DEFAULT 0,
    `last_used_at` DATETIME NULL,
    `expires_at` DATETIME NULL,
    `status` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_key_id` (`key_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. TABLE: settings
-- Description: Cấu hình hệ thống toàn cục
-- ============================================================================
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(100) NOT NULL UNIQUE,
    `setting_value` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. TABLE: qr_presets
-- Description: Quản lý mẫu QR Code và presets hệ thống
-- ============================================================================
CREATE TABLE IF NOT EXISTS `qr_presets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `content` TEXT NOT NULL,
    `category` VARCHAR(50) DEFAULT 'general',
    `sort_order` INT DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_is_active` (`is_active`),
    INDEX `idx_sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 7. TABLE: ad_campaigns
-- Description: Vị trí quảng cáo / tài trợ cố định trên hệ thống
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ad_campaigns` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL DEFAULT '',
    `placement` VARCHAR(40) NOT NULL DEFAULT 'mail_empty',
    `render_type` VARCHAR(20) NOT NULL DEFAULT 'card',
    `title` VARCHAR(160) NOT NULL DEFAULT '',
    `description` VARCHAR(300) NOT NULL DEFAULT '',
    `cta_text` VARCHAR(60) NOT NULL DEFAULT 'Truy cập website',
    `image_url` VARCHAR(500) NOT NULL DEFAULT '',
    `destination_url` VARCHAR(1000) NOT NULL DEFAULT '',
    `badge_text` VARCHAR(40) NOT NULL DEFAULT 'Tài trợ',
    `weight` INT NOT NULL DEFAULT 10,
    `device` VARCHAR(20) NOT NULL DEFAULT 'all',
    `starts_at` DATETIME NULL DEFAULT NULL,
    `ends_at` DATETIME NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ad_active_placement` (`is_active`, `placement`, `device`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 8. TABLE: ad_events
-- Description: Thống kê impression / click / dismiss quảng cáo
-- ============================================================================
CREATE TABLE IF NOT EXISTS `ad_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `campaign_id` INT UNSIGNED NOT NULL,
    `event_type` VARCHAR(20) NOT NULL,
    `placement` VARCHAR(40) NOT NULL DEFAULT '',
    `session_hash` VARCHAR(64) NOT NULL DEFAULT '',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ad_events_campaign` (`campaign_id`, `event_type`, `created_at`),
    INDEX `idx_ad_events_placement` (`placement`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DEFAULT SEED DATA (Idempotent - Safe to re-import)
-- ============================================================================

-- Default active domain
INSERT IGNORE INTO `domains` (`domain`, `is_active`, `type`) VALUES
('kaishop.id.vn', 1, 'system');

-- Default system settings
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
('webhook_secret', 'CHANGE_ME_IN_ENV_ONLY'),
('default_domain', 'kaishop.id.vn'),
('primary_url', 'https://tmail.kaishop.id.vn'),
('api_domains', 'kaishop.id.vn,trongnghia.store'),
('app_name', 'KaiMail'),
('app_version', '1.0'),
('maintenance_mode', '0'),
('qr_preset_text', '');

-- Default fixed ad placements (empty & inactive by default, matches AdService)
INSERT INTO `ad_campaigns` (`name`, `placement`, `render_type`, `title`, `description`, `cta_text`, `image_url`, `destination_url`, `badge_text`, `weight`, `device`, `is_active`)
SELECT 'left_sidebar', 'left_sidebar', 'image_only', '', '', '', '', '', 'Tài trợ', 10, 'desktop', 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ad_campaigns` WHERE `placement` = 'left_sidebar');

INSERT INTO `ad_campaigns` (`name`, `placement`, `render_type`, `title`, `description`, `cta_text`, `image_url`, `destination_url`, `badge_text`, `weight`, `device`, `is_active`)
SELECT 'right_sidebar', 'right_sidebar', 'image_only', '', '', '', '', '', 'Tài trợ', 10, 'desktop', 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ad_campaigns` WHERE `placement` = 'right_sidebar');

INSERT INTO `ad_campaigns` (`name`, `placement`, `render_type`, `title`, `description`, `cta_text`, `image_url`, `destination_url`, `badge_text`, `weight`, `device`, `is_active`)
SELECT 'header_marquee', 'header_marquee', 'marquee', '', '', '', '', '', 'Tài trợ', 10, 'all', 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ad_campaigns` WHERE `placement` = 'header_marquee');

INSERT INTO `ad_campaigns` (`name`, `placement`, `render_type`, `title`, `description`, `cta_text`, `image_url`, `destination_url`, `badge_text`, `weight`, `device`, `is_active`)
SELECT 'bottom_banner', 'bottom_banner', 'image_only', '', '', '', '', '', 'Tài trợ', 10, 'all', 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `ad_campaigns` WHERE `placement` = 'bottom_banner');

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- OPTIONAL: MySQL Scheduled Retention Event (30-Day User/API Auto-Clean)
-- Note: PHP DatabaseCleanupService & scripts/auto_clean_db.php already run
--       this cleanup automatically. Uncomment below only if DB user has EVENT
--       privilege (e.g. VPS/root):
-- ============================================================================
-- CREATE EVENT IF NOT EXISTS `evt_auto_clean_tempmail_30days`
-- ON SCHEDULE EVERY 1 DAY
-- STARTS CURRENT_TIMESTAMP
-- COMMENT 'Purge User and API tempmails older than 30 days while preserving Admin emails'
-- DO
--   DELETE FROM `emails`
--   WHERE (`created_by` IS NULL OR `created_by` != 'admin')
--     AND `created_at` < NOW() - INTERVAL 30 DAY;
