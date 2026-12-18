-- NetFlow ISP - Database Seed Data
-- Compatible with MySQL 5.7+ and MariaDB 10.3+

-- 1. Default Admin User (Password: Admin@NetFlow2026!)
INSERT INTO `users` (`id`, `name`, `email`, `phone`, `password_hash`, `role`, `status`, `email_verified_at`, `phone_verified_at`, `referral_code`, `created_at`, `updated_at`)
VALUES (1, 'NetFlow Super Admin', 'admin@netflow.co.ke', '+254700000000', '$2y$12$NNbb26EutpHv5Iq8jCBX2u6nidfn9ad4F4v/jRe3MqBtyqXEonRJq', 'admin', 'active', NOW(), NOW(), 'ADMIN2026', NOW(), NOW())
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

-- 2. Demo Reseller User (Password: Reseller@1234!)
INSERT INTO `users` (`id`, `name`, `email`, `phone`, `password_hash`, `role`, `status`, `email_verified_at`, `phone_verified_at`, `referral_code`, `created_at`, `updated_at`)
VALUES (2, 'Demo Reseller ISP', 'demo@reseller.com', '+254711111111', '$2y$12$6qnWyqV1xKi3Ulkz2sc0s.PJuICpSMTuQqW.1xIG4sbQvIk7jztWO', 'reseller', 'active', NOW(), NOW(), 'DEMO2026', NOW(), NOW())
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

-- 3. Reseller Plans
INSERT INTO `reseller_plans` (`id`, `name`, `price`, `currency`, `max_routers`, `max_users`, `max_themes`, `sms_quota`, `features_json`, `active`, `sort`, `created_at`)
VALUES
(1, 'Starter Plan', 1500.00, 'KES', 1, 50, 1, 100, '{"description":"Ideal for small cafes, cyber cafes and retail shops","custom_domain":false,"api_access":false,"priority_support":false}', 1, 1, NOW()),
(2, 'Growth Plan', 4500.00, 'KES', 5, 500, 20, 1000, '{"description":"Perfect for growing estates, hostels and multi-point hotspots","custom_domain":true,"api_access":true,"priority_support":true}', 1, 2, NOW()),
(3, 'Enterprise Plan', 12000.00, 'KES', 999, 99999, 20, 10000, '{"description":"Unlimited scale for regional ISPs, universities and malls","custom_domain":true,"api_access":true,"priority_support":true,"white_label":true}', 1, 3, NOW())
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Reseller Subscription for Demo Reseller
INSERT INTO `reseller_subscriptions` (`id`, `reseller_id`, `plan_id`, `starts_at`, `expires_at`, `status`, `created_at`)
VALUES (1, 2, 2, NOW(), DATE_ADD(NOW(), INTERVAL 1 YEAR), 'active', NOW())
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- 4. 20 Distinct Portal Themes
INSERT INTO `portal_themes` (`id`, `slug`, `name`, `thumbnail`, `html_file`, `css_file`, `active`, `sort`, `created_at`)
VALUES
(1, 'neonwave', 'NeonWave', '/assets/img/themes/neonwave.png', 'neonwave.html', 'neonwave.css', 1, 1, NOW()),
(2, 'sunsetfiber', 'SunsetFiber', '/assets/img/themes/sunsetfiber.png', 'sunsetfiber.html', 'sunsetfiber.css', 1, 2, NOW()),
(3, 'oceanbreeze', 'OceanBreeze', '/assets/img/themes/oceanbreeze.png', 'oceanbreeze.html', 'oceanbreeze.css', 1, 3, NOW()),
(4, 'midnightblue', 'MidnightBlue', '/assets/img/themes/midnightblue.png', 'midnightblue.html', 'midnightblue.css', 1, 4, NOW()),
(5, 'forestnet', 'ForestNet', '/assets/img/themes/forestnet.png', 'forestnet.html', 'forestnet.css', 1, 5, NOW()),
(6, 'auroralite', 'AuroraLite', '/assets/img/themes/auroralite.png', 'auroralite.html', 'auroralite.css', 1, 6, NOW()),
(7, 'cyberpulse', 'CyberPulse', '/assets/img/themes/cyberpulse.png', 'cyberpulse.html', 'cyberpulse.css', 1, 7, NOW()),
(8, 'skylinewifi', 'SkylineWiFi', '/assets/img/themes/skylinewifi.png', 'skylinewifi.html', 'skylinewifi.css', 1, 8, NOW()),
(9, 'retrodial', 'RetroDial', '/assets/img/themes/retrodial.png', 'retrodial.html', 'retrodial.css', 1, 9, NOW()),
(10, 'crystalmesh', 'CrystalMesh', '/assets/img/themes/crystalmesh.png', 'crystalmesh.html', 'crystalmesh.css', 1, 10, NOW()),
(11, 'monsoonnet', 'MonsoonNet', '/assets/img/themes/monsoonnet.png', 'monsoonnet.html', 'monsoonnet.css', 1, 11, NOW()),
(12, 'coralreef', 'CoralReef', '/assets/img/themes/coralreef.png', 'coralreef.html', 'coralreef.css', 1, 12, NOW()),
(13, 'solarflare', 'SolarFlare', '/assets/img/themes/solarflare.png', 'solarflare.html', 'solarflare.css', 1, 13, NOW()),
(14, 'aerolink', 'AeroLink', '/assets/img/themes/aerolink.png', 'aerolink.html', 'aerolink.css', 1, 14, NOW()),
(15, 'pixelpod', 'PixelPod', '/assets/img/themes/pixelpod.png', 'pixelpod.html', 'pixelpod.css', 1, 15, NOW()),
(16, 'velvetnet', 'VelvetNet', '/assets/img/themes/velvetnet.png', 'velvetnet.html', 'velvetnet.css', 1, 16, NOW()),
(17, 'terrafiber', 'TerraFiber', '/assets/img/themes/terrafiber.png', 'terrafiber.html', 'terrafiber.css', 1, 17, NOW()),
(18, 'glaciernet', 'GlacierNet', '/assets/img/themes/glaciernet.png', 'glaciernet.html', 'glaciernet.css', 1, 18, NOW()),
(19, 'ambergrid', 'AmberGrid', '/assets/img/themes/ambergrid.png', 'ambergrid.html', 'ambergrid.css', 1, 19, NOW()),
(20, 'nebulalink', 'NebulaLink', '/assets/img/themes/nebulalink.png', 'nebulalink.html', 'nebulalink.css', 1, 20, NOW())
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 5. Demo Reseller Theme Configuration
INSERT INTO `reseller_theme` (`id`, `reseller_id`, `theme_id`, `logo_path`, `brand_color`, `headline`, `hero_path`, `settings_json`, `created_at`, `updated_at`)
VALUES (1, 2, 1, '/assets/img/logo.svg', '#2563eb', 'High-Speed WiFi Hotspot & Fiber Internet', '/assets/img/hero-default.jpg', '{"show_brand_badge":true,"whatsapp":"+254711111111","telegram":"demo_hotspot"}', NOW(), NOW())
ON DUPLICATE KEY UPDATE `headline` = VALUES(`headline`);

-- 6. Demo Router for Demo Reseller
INSERT INTO `routers` (`id`, `reseller_id`, `name`, `ip`, `api_port`, `api_user`, `api_pass_enc`, `hotspot_iface`, `radius_secret_enc`, `hmac_secret`, `status`, `last_seen_at`, `created_at`, `updated_at`)
VALUES (1, 2, 'CBD Main Station Router', '192.168.88.1', 8728, 'admin', 'bWlrcm90aWtwYXNz', 'wlan1', 'cmFkaXVzc2VjcmV0', 'f8a42b0cd3e412984ac8e09f5bc3e211', 'active', NOW(), NOW(), NOW())
ON DUPLICATE KEY UPDATE `ip` = VALUES(`ip`);

-- 7. 12 Demo Packages across Time, Speed, and Data models
INSERT INTO `packages` (`id`, `reseller_id`, `name`, `model`, `price`, `currency`, `duration_mins`, `speed_mbps`, `data_mb`, `device_limit`, `description`, `featured`, `active`, `sort`, `created_at`, `updated_at`)
VALUES
-- Time-based
(1, 2, '1 Hour Fast Access', 'time', 20.00, 'KES', 60, 5, NULL, 1, 'Quick 1-hour internet access. Great for browsing, messaging, and emails.', 0, 1, 1, NOW(), NOW()),
(2, 2, '3 Hours Surf Pass', 'time', 50.00, 'KES', 180, 8, NULL, 1, 'Enjoy 3 hours of continuous fast browsing and streaming.', 1, 1, 2, NOW(), NOW()),
(3, 2, '12 Hours Day Pass', 'time', 100.00, 'KES', 720, 10, NULL, 1, 'Full day access (12 hours). Ideal for students, remote work, and cafes.', 1, 1, 3, NOW(), NOW()),
(4, 2, '24 Hours 1-Day Pass', 'time', 150.00, 'KES', 1440, 15, NULL, 1, 'Full 24-hour unlimited pass for power users.', 0, 1, 4, NOW(), NOW()),
(5, 2, '7 Days Weekly Pass', 'time', 600.00, 'KES', 10080, 15, NULL, 2, 'Full week access with support for 2 devices.', 0, 1, 5, NOW(), NOW()),
(6, 2, '30 Days Monthly Pass', 'time', 2000.00, 'KES', 43200, 20, NULL, 3, 'Month-long unlimited connectivity for home or office.', 1, 1, 6, NOW(), NOW()),

-- Speed-based
(7, 2, '5 Mbps Turbo Pass (24h)', 'speed', 120.00, 'KES', 1440, 5, NULL, 1, 'Steady 5 Mbps bandwidth for 24 hours. HD video capable.', 0, 1, 7, NOW(), NOW()),
(8, 2, '10 Mbps Ultra Stream (24h)', 'speed', 180.00, 'KES', 1440, 10, NULL, 2, 'Ultra-fast 10 Mbps speed for gaming, 4K streaming, and multi-device.', 1, 1, 8, NOW(), NOW()),
(9, 2, '20 Mbps Pro Gamer Pass (24h)', 'speed', 280.00, 'KES', 1440, 20, NULL, 3, 'Blazing 20 Mbps connection with lowest ping and max throughput.', 0, 1, 9, NOW(), NOW()),

-- Data-based
(10, 2, '1 GB Fast Bundle', 'data', 35.00, 'KES', 1440, 10, 1024, 1, '1 GB high-speed bundle valid for 24 hours.', 0, 1, 10, NOW(), NOW()),
(11, 2, '5 GB Super Bundle', 'data', 150.00, 'KES', 4320, 15, 5120, 2, '5 GB data bundle valid for 3 days.', 1, 1, 11, NOW(), NOW()),
(12, 2, '10 GB Mega Bundle', 'data', 280.00, 'KES', 10080, 20, 10240, 3, '10 GB data bundle valid for 7 days. Best value per GB.', 0, 1, 12, NOW(), NOW())
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 8. Payment Gateways Settings (Platform fallback + Demo Reseller)
INSERT INTO `gateway_settings` (`id`, `reseller_id`, `gateway`, `enabled`, `config_enc`, `created_at`, `updated_at`)
VALUES
(1, NULL, 'mpesa', 1, '{"consumer_key":"sandbox_key","consumer_secret":"sandbox_secret","shortcode":"174379","passkey":"bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919","env":"sandbox"}', NOW(), NOW()),
(2, NULL, 'paystack', 1, '{"public_key":"pk_test_sample","secret_key":"sk_test_sample","merchant_email":"billing@netflow.co.ke"}', NOW(), NOW()),
(3, NULL, 'intasend', 1, '{"publishable_key":"ISPubKey_test_sample","secret_key":"ISSecretKey_test_sample","payment_link_id":"PLINK_sample"}', NOW(), NOW()),
(4, 2, 'mpesa', 1, '{"consumer_key":"sandbox_key","consumer_secret":"sandbox_secret","shortcode":"174379","passkey":"bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919","env":"sandbox"}', NOW(), NOW()),
(5, 2, 'paystack', 1, '{"public_key":"pk_test_sample","secret_key":"sk_test_sample","merchant_email":"demo@reseller.com"}', NOW(), NOW()),
(6, 2, 'intasend', 1, '{"publishable_key":"ISPubKey_test_sample","secret_key":"ISSecretKey_test_sample","payment_link_id":"PLINK_sample"}', NOW(), NOW())
ON DUPLICATE KEY UPDATE `gateway` = VALUES(`gateway`);

-- 9. SMS Settings (Single Source of Truth)
INSERT INTO `sms_settings` (`id`, `active_provider`, `vertext_api_key_enc`, `vertext_sender_id`, `at_api_key_enc`, `at_username`, `at_sender_id`, `otp_ttl_minutes`, `daily_cap_per_phone`, `daily_cap_per_reseller`, `updated_at`)
VALUES (1, 'vertext', 'dmVydGV4dF9kZW1vX2tleV8yMDI2', 'NETFLOW', 'YXRfZGVtb19rZXlfMjAyNg==', 'sandbox', 'NETFLOW', 5, 10, 5000, NOW())
ON DUPLICATE KEY UPDATE `active_provider` = VALUES(`active_provider`);

-- 10. SMS Templates
INSERT INTO `sms_templates` (`id`, `key`, `body`, `updated_at`)
VALUES
(1, 'OTP_VERIFY', 'Your NetFlow verification code is {{code}}. Valid for {{ttl}} minutes. Do not share.', NOW()),
(2, 'PAYMENT_SUCCESS', 'Hi {{name}}, your {{package}} is active until {{expiry}}. Enjoy! — {{brand}}', NOW()),
(3, 'SESSION_EXPIRING', 'Your {{package}} expires in {{mins}} min. Renew now: {{portal_url}}', NOW()),
(4, 'SESSION_EXPIRED', 'Your {{package}} has ended. Reconnect at {{portal_url}}', NOW())
ON DUPLICATE KEY UPDATE `body` = VALUES(`body`);

-- 11. Platform Settings
INSERT INTO `settings` (`id`, `key`, `value`, `updated_at`)
VALUES
(1, 'platform_name', 'NetFlow ISP Platform', NOW()),
(2, 'site_url', 'http://netflow.co.ke', NOW()),
(3, 'currency', 'KES', NOW()),
(4, 'tax_rate', '16', NOW()),
(5, 'support_email', 'support@netflow.co.ke', NOW()),
(6, 'support_phone', '+254700000000', NOW()),
(7, 'registration_enabled', '1', NOW()),
(8, 'maintenance_mode', '0', NOW()),
(9, 'max_otp_resends_daily', '3', NOW())
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
