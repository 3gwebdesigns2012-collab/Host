-- NetFlow ISP - Database Schema
-- Compatible with MySQL 5.7+ and MariaDB 10.3+
-- Charset: utf8mb4, Collation: utf8mb4_unicode_ci, Engine: InnoDB

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `phone` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` VARCHAR(30) NOT NULL DEFAULT 'reseller',
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `email_verified_at` DATETIME NULL,
  `phone_verified_at` DATETIME NULL,
  `referral_code` VARCHAR(50) NULL,
  `referred_by` INT NULL,
  `two_factor_secret` VARCHAR(255) NULL,
  `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `verifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `code_hash` VARCHAR(255) NOT NULL,
  `channel` VARCHAR(50) NOT NULL DEFAULT 'all',
  `expires_at` DATETIME NOT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `used` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sessions_user` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `token` VARCHAR(255) NOT NULL UNIQUE,
  `ip` VARCHAR(45) NULL,
  `user_agent` TEXT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reseller_plans` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `currency` VARCHAR(10) NOT NULL DEFAULT 'KES',
  `max_routers` INT NOT NULL DEFAULT 1,
  `max_users` INT NOT NULL DEFAULT 50,
  `max_themes` INT NOT NULL DEFAULT 1,
  `sms_quota` INT NOT NULL DEFAULT 100,
  `features_json` TEXT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reseller_subscriptions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `plan_id` INT NOT NULL,
  `starts_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `routers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `ip` VARCHAR(45) NOT NULL,
  `api_port` INT NOT NULL DEFAULT 8728,
  `api_user` VARCHAR(100) NOT NULL,
  `api_pass_enc` TEXT NOT NULL,
  `hotspot_iface` VARCHAR(100) NOT NULL DEFAULT 'wlan1',
  `radius_secret_enc` TEXT NULL,
  `hmac_secret` VARCHAR(255) NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'active',
  `last_seen_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `portal_themes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(100) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `thumbnail` VARCHAR(255) NOT NULL,
  `html_file` VARCHAR(255) NOT NULL,
  `css_file` VARCHAR(255) NOT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reseller_theme` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `theme_id` INT NOT NULL,
  `logo_path` VARCHAR(255) NULL,
  `brand_color` VARCHAR(20) NOT NULL DEFAULT '#0d6efd',
  `headline` VARCHAR(255) NULL,
  `hero_path` VARCHAR(255) NULL,
  `settings_json` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `packages` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `model` VARCHAR(20) NOT NULL DEFAULT 'time',
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `currency` VARCHAR(10) NOT NULL DEFAULT 'KES',
  `duration_mins` INT NULL,
  `speed_mbps` INT NULL,
  `data_mb` INT NULL,
  `device_limit` INT NOT NULL DEFAULT 1,
  `description` TEXT NULL,
  `featured` TINYINT(1) NOT NULL DEFAULT 0,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `gateway_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NULL,
  `gateway` VARCHAR(30) NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `config_enc` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `package_id` INT NOT NULL,
  `phone` VARCHAR(50) NOT NULL,
  `gateway` VARCHAR(30) NOT NULL,
  `gateway_txn_id` VARCHAR(100) NOT NULL UNIQUE,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `currency` VARCHAR(10) NOT NULL DEFAULT 'KES',
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `raw_response` TEXT NULL,
  `idempotency_key` VARCHAR(100) NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_events` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `gateway` VARCHAR(30) NOT NULL,
  `event_id` VARCHAR(100) NOT NULL UNIQUE,
  `payload` TEXT NOT NULL,
  `verified` TINYINT(1) NOT NULL DEFAULT 0,
  `processed` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hotspot_sessions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `router_id` INT NOT NULL,
  `package_id` INT NOT NULL,
  `payment_id` INT NOT NULL,
  `phone` VARCHAR(50) NOT NULL,
  `session_token` VARCHAR(100) NOT NULL UNIQUE,
  `starts_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `data_limit_mb` INT NULL,
  `speed_mbps` INT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending_connect',
  `bytes_in` BIGINT NOT NULL DEFAULT 0,
  `bytes_out` BIGINT NOT NULL DEFAULT 0,
  `last_sync_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `router_commands` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `router_id` INT NOT NULL,
  `session_id` INT NULL,
  `command` VARCHAR(100) NOT NULL,
  `payload` TEXT NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `response` TEXT NULL,
  `retries` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `provider` VARCHAR(30) NOT NULL,
  `endpoint` VARCHAR(30) NOT NULL,
  `campaign` VARCHAR(100) NULL,
  `to_phone` VARCHAR(50) NOT NULL,
  `message` TEXT NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'queued',
  `gateway_response` TEXT NULL,
  `message_id` VARCHAR(100) NULL,
  `sender_user_id` INT NULL,
  `reseller_id` INT NULL,
  `request_id` VARCHAR(100) NULL,
  `error_message` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `to_email` VARCHAR(255) NOT NULL,
  `subject` VARCHAR(255) NOT NULL,
  `body` TEXT NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'sent',
  `error_message` TEXT NULL,
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `active_provider` VARCHAR(30) NOT NULL DEFAULT 'vertext',
  `vertext_api_key_enc` TEXT NULL,
  `vertext_sender_id` VARCHAR(50) NULL,
  `at_api_key_enc` TEXT NULL,
  `at_username` VARCHAR(100) NULL,
  `at_sender_id` VARCHAR(50) NULL,
  `otp_ttl_minutes` INT NOT NULL DEFAULT 5,
  `daily_cap_per_phone` INT NOT NULL DEFAULT 10,
  `daily_cap_per_reseller` INT NOT NULL DEFAULT 5000,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_templates` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(100) NOT NULL UNIQUE,
  `body` TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(100) NOT NULL UNIQUE,
  `value` TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `role` VARCHAR(30) NULL,
  `action` VARCHAR(100) NOT NULL,
  `target` VARCHAR(100) NULL,
  `meta` TEXT NULL,
  `ip` VARCHAR(45) NULL,
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(100) NOT NULL UNIQUE,
  `count` INT NOT NULL DEFAULT 1,
  `reset_at` INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fraud_flags` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `phone` VARCHAR(50) NOT NULL,
  `reason` TEXT NOT NULL,
  `severity` VARCHAR(20) NOT NULL DEFAULT 'medium',
  `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
