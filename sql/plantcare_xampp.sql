-- ============================================================
-- PlantCare Laravel: import lewat phpMyAdmin (XAMPP, MariaDB 10.4 / MySQL 8)
-- Halaman depan phpMyAdmin > Import > pilih file ini > Import/Go
--
-- PERHATIAN: empat database di bawah (berakhiran _laravel) dihapus lalu dibuat ulang.
-- Database lain dan akun MySQL tidak disentuh.
-- Akun demo: admin / 123456 dan plantlover / 123456
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ===== db_auth_laravel =====
DROP DATABASE IF EXISTS `db_auth_laravel`;
CREATE DATABASE `db_auth_laravel` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_auth_laravel`;

CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(60) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('user','admin') NOT NULL DEFAULT 'user',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_username_unique` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `personal_access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_01_01_000001_create_auth_tables', 1);

INSERT INTO `users` (`id`, `username`, `password_hash`, `role`, `created_at`, `updated_at`) VALUES
(1, 'admin', '$2y$12$y3jWRdFNCQBjgHas/r9T/OvuDpdLUbB/Ry2EJk/Bws0em8Li1ZYRi', 'admin', NOW(), NOW()),
(2, 'plantlover', '$2y$12$y3jWRdFNCQBjgHas/r9T/OvuDpdLUbB/Ry2EJk/Bws0em8Li1ZYRi', 'user', NOW(), NOW());

-- ===== db_transaction_laravel =====
DROP DATABASE IF EXISTS `db_transaction_laravel`;
CREATE DATABASE `db_transaction_laravel` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_transaction_laravel`;

CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `plants` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `category` varchar(80) NOT NULL,
  `location` varchar(100) NOT NULL,
  `acquired_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `watering_frequency` smallint(5) unsigned NOT NULL DEFAULT 7,
  `fertilizing_frequency` smallint(5) unsigned NOT NULL DEFAULT 30,
  `fertilizer_type` varchar(120) NOT NULL,
  `image_url` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `plants_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `schedules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `plant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `mode` enum('watering','fertilizing') NOT NULL,
  `frequency_days` smallint(5) unsigned NOT NULL,
  `next_date` date NOT NULL,
  `last_date` date DEFAULT NULL,
  `completed_date` date DEFAULT NULL,
  `prev_next_date` date DEFAULT NULL,
  `prev_last_date` date DEFAULT NULL,
  `last_event_id` char(36) DEFAULT NULL,
  `time_slot` varchar(40) NOT NULL DEFAULT 'Pagi Hari',
  `fertilizer_type` varchar(120) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `schedules_plant_id_mode_unique` (`plant_id`,`mode`),
  KEY `schedules_user_id_mode_index` (`user_id`,`mode`),
  KEY `schedules_next_date_index` (`next_date`),
  KEY `schedules_last_event_id_index` (`last_event_id`),
  CONSTRAINT `schedules_plant_id_foreign` FOREIGN KEY (`plant_id`) REFERENCES `plants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `care_histories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `plant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `plant_name` varchar(120) NOT NULL,
  `plant_image` varchar(255) NOT NULL,
  `care_type` enum('Penyiraman','Pemupukan') NOT NULL,
  `care_date` date NOT NULL,
  `notes` text DEFAULT NULL,
  `saga_status` enum('pending','confirmed','failed') NOT NULL DEFAULT 'pending',
  `event_id` char(36) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `care_histories_event_id_unique` (`event_id`),
  KEY `care_histories_user_id_care_date_index` (`user_id`,`care_date`),
  KEY `care_histories_plant_id_index` (`plant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `idempotency_keys` (
  `idempotency_key` char(64) NOT NULL,
  `endpoint` varchar(150) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `response_code` smallint(5) unsigned DEFAULT NULL,
  `response_body` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`idempotency_key`),
  KEY `idempotency_keys_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `outbox_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `event` varchar(60) NOT NULL,
  `event_id` char(36) NOT NULL,
  `correlation_id` varchar(64) NOT NULL,
  `data` text NOT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `outbox_events_published_at_index` (`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_01_01_000001_create_transaction_tables', 1);

-- Tanggal dihitung dari hari import, jadi selalu ada jadwal terlambat, hari ini, dan mendatang.
INSERT INTO `plants` (`id`, `user_id`, `name`, `category`, `location`, `acquired_date`, `description`, `watering_frequency`, `fertilizing_frequency`, `fertilizer_type`, `image_url`, `created_at`, `updated_at`) VALUES
(1, 1, 'Monstera Deliciosa', 'Tanaman Tropis', 'Ruang Tamu', CURDATE() - INTERVAL 90 DAY, 'Daun besar berlubang alami. Suka cahaya terang tidak langsung.', 7, 30, 'Pupuk Cair Organik', 'assets/images/monstera.jpg', NOW(), NOW()),
(2, 1, 'Golden Pothos', 'Tanaman Indoor', 'Dapur', CURDATE() - INTERVAL 110 DAY, 'Tanaman rambat yang mudah dirawat dan tahan cahaya redup.', 5, 30, 'Pupuk NPK Seimbang', 'assets/images/pothos.jpg', NOW(), NOW()),
(3, 1, 'Snake Plant', 'Sukulen', 'Kamar Tidur', CURDATE() - INTERVAL 130 DAY, 'Tahan kering. Biarkan media tanam kering sebelum disiram lagi.', 14, 60, 'Pupuk Kaktus', 'assets/images/snake.jpg', NOW(), NOW()),
(4, 1, 'Peace Lily', 'Tanaman Indoor', 'Ruang Kerja', CURDATE() - INTERVAL 150 DAY, 'Bunga putih anggun. Daunnya terkulai saat butuh air.', 5, 45, 'Pupuk Cair Organik', 'assets/images/peacelily.jpg', NOW(), NOW()),
(5, 1, 'Calathea Orbifolia', 'Tanaman Hias Daun', 'Ruang Keluarga', CURDATE() - INTERVAL 170 DAY, 'Menyukai kelembapan tinggi dan air tanpa kaporit.', 4, 30, 'Pupuk Daun', 'assets/images/calathea.jpg', NOW(), NOW()),
(6, 1, 'Philodendron', 'Tanaman Tropis', 'Teras', CURDATE() - INTERVAL 190 DAY, 'Tumbuh cepat, cocok dirambatkan pada tiang moss.', 7, 30, 'Pupuk NPK Seimbang', 'assets/images/philodendron.jpg', NOW(), NOW()),
(7, 1, 'ZZ Plant', 'Sukulen', 'Lorong', CURDATE() - INTERVAL 210 DAY, 'Menyimpan air di rimpangnya, sangat toleran.', 14, 60, 'Pupuk Lepas Lambat', 'assets/images/zz.jpg', NOW(), NOW()),
(8, 1, 'Fiddle Leaf Fig', 'Tanaman Hias Daun', 'Ruang Tamu', CURDATE() - INTERVAL 230 DAY, 'Butuh cahaya terang dan posisi yang tidak dipindah-pindah.', 7, 30, 'Pupuk Cair Organik', 'assets/images/fiddle.jpg', NOW(), NOW());

INSERT INTO `schedules` (`plant_id`, `user_id`, `mode`, `frequency_days`, `next_date`, `last_date`, `fertilizer_type`, `created_at`, `updated_at`) VALUES
(1, 1, 'watering', 7, CURDATE(), CURDATE() - INTERVAL 7 DAY, NULL, NOW(), NOW()),
(1, 1, 'fertilizing', 30, CURDATE() + INTERVAL 5 DAY, CURDATE() - INTERVAL 25 DAY, 'Pupuk Cair Organik', NOW(), NOW()),
(2, 1, 'watering', 5, CURDATE() - INTERVAL 2 DAY, CURDATE() - INTERVAL 7 DAY, NULL, NOW(), NOW()),
(2, 1, 'fertilizing', 30, CURDATE() + INTERVAL 12 DAY, CURDATE() - INTERVAL 18 DAY, 'Pupuk NPK Seimbang', NOW(), NOW()),
(3, 1, 'watering', 14, CURDATE() + INTERVAL 6 DAY, CURDATE() - INTERVAL 8 DAY, NULL, NOW(), NOW()),
(3, 1, 'fertilizing', 60, CURDATE() + INTERVAL 20 DAY, CURDATE() - INTERVAL 40 DAY, 'Pupuk Kaktus', NOW(), NOW()),
(4, 1, 'watering', 5, CURDATE() + INTERVAL 1 DAY, CURDATE() - INTERVAL 4 DAY, NULL, NOW(), NOW()),
(4, 1, 'fertilizing', 45, CURDATE(), CURDATE() - INTERVAL 45 DAY, 'Pupuk Cair Organik', NOW(), NOW()),
(5, 1, 'watering', 4, CURDATE(), CURDATE() - INTERVAL 4 DAY, NULL, NOW(), NOW()),
(5, 1, 'fertilizing', 30, CURDATE() - INTERVAL 3 DAY, CURDATE() - INTERVAL 33 DAY, 'Pupuk Daun', NOW(), NOW()),
(6, 1, 'watering', 7, CURDATE() + INTERVAL 3 DAY, CURDATE() - INTERVAL 4 DAY, NULL, NOW(), NOW()),
(6, 1, 'fertilizing', 30, CURDATE() + INTERVAL 9 DAY, CURDATE() - INTERVAL 21 DAY, 'Pupuk NPK Seimbang', NOW(), NOW()),
(7, 1, 'watering', 14, CURDATE() + INTERVAL 10 DAY, CURDATE() - INTERVAL 4 DAY, NULL, NOW(), NOW()),
(7, 1, 'fertilizing', 60, CURDATE() + INTERVAL 31 DAY, CURDATE() - INTERVAL 29 DAY, 'Pupuk Lepas Lambat', NOW(), NOW()),
(8, 1, 'watering', 7, CURDATE() - INTERVAL 1 DAY, CURDATE() - INTERVAL 8 DAY, NULL, NOW(), NOW()),
(8, 1, 'fertilizing', 30, CURDATE() + INTERVAL 15 DAY, CURDATE() - INTERVAL 15 DAY, 'Pupuk Cair Organik', NOW(), NOW());

INSERT INTO `care_histories` (`plant_id`, `user_id`, `plant_name`, `plant_image`, `care_type`, `care_date`, `saga_status`, `created_at`, `updated_at`) VALUES
(1, 1, 'Monstera Deliciosa', 'assets/images/monstera.jpg', 'Penyiraman', CURDATE() - INTERVAL 7 DAY, 'confirmed', NOW(), NOW()),
(1, 1, 'Monstera Deliciosa', 'assets/images/monstera.jpg', 'Pemupukan', CURDATE() - INTERVAL 25 DAY, 'confirmed', NOW(), NOW()),
(2, 1, 'Golden Pothos', 'assets/images/pothos.jpg', 'Penyiraman', CURDATE() - INTERVAL 7 DAY, 'confirmed', NOW(), NOW()),
(2, 1, 'Golden Pothos', 'assets/images/pothos.jpg', 'Pemupukan', CURDATE() - INTERVAL 18 DAY, 'confirmed', NOW(), NOW()),
(3, 1, 'Snake Plant', 'assets/images/snake.jpg', 'Penyiraman', CURDATE() - INTERVAL 8 DAY, 'confirmed', NOW(), NOW()),
(3, 1, 'Snake Plant', 'assets/images/snake.jpg', 'Pemupukan', CURDATE() - INTERVAL 40 DAY, 'confirmed', NOW(), NOW()),
(4, 1, 'Peace Lily', 'assets/images/peacelily.jpg', 'Penyiraman', CURDATE() - INTERVAL 4 DAY, 'confirmed', NOW(), NOW()),
(4, 1, 'Peace Lily', 'assets/images/peacelily.jpg', 'Pemupukan', CURDATE() - INTERVAL 45 DAY, 'confirmed', NOW(), NOW()),
(5, 1, 'Calathea Orbifolia', 'assets/images/calathea.jpg', 'Penyiraman', CURDATE() - INTERVAL 4 DAY, 'confirmed', NOW(), NOW()),
(5, 1, 'Calathea Orbifolia', 'assets/images/calathea.jpg', 'Pemupukan', CURDATE() - INTERVAL 33 DAY, 'confirmed', NOW(), NOW()),
(6, 1, 'Philodendron', 'assets/images/philodendron.jpg', 'Penyiraman', CURDATE() - INTERVAL 4 DAY, 'confirmed', NOW(), NOW()),
(6, 1, 'Philodendron', 'assets/images/philodendron.jpg', 'Pemupukan', CURDATE() - INTERVAL 21 DAY, 'confirmed', NOW(), NOW()),
(7, 1, 'ZZ Plant', 'assets/images/zz.jpg', 'Penyiraman', CURDATE() - INTERVAL 4 DAY, 'confirmed', NOW(), NOW()),
(7, 1, 'ZZ Plant', 'assets/images/zz.jpg', 'Pemupukan', CURDATE() - INTERVAL 29 DAY, 'confirmed', NOW(), NOW()),
(8, 1, 'Fiddle Leaf Fig', 'assets/images/fiddle.jpg', 'Penyiraman', CURDATE() - INTERVAL 8 DAY, 'confirmed', NOW(), NOW()),
(8, 1, 'Fiddle Leaf Fig', 'assets/images/fiddle.jpg', 'Pemupukan', CURDATE() - INTERVAL 15 DAY, 'confirmed', NOW(), NOW());

-- ===== db_worker_laravel =====
DROP DATABASE IF EXISTS `db_worker_laravel`;
CREATE DATABASE `db_worker_laravel` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_worker_laravel`;

CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reminders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `plant_id` bigint(20) unsigned NOT NULL,
  `mode` enum('watering','fertilizing') NOT NULL,
  `remind_date` date NOT NULL,
  `status` enum('scheduled','sent','cancelled') NOT NULL DEFAULT 'scheduled',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reminders_plant_id_mode_remind_date_unique` (`plant_id`,`mode`,`remind_date`),
  KEY `reminders_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `plant_id` bigint(20) unsigned DEFAULT NULL,
  `mode` enum('watering','fertilizing') DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `trigger_type` enum('due-today','overdue','care-failed') NOT NULL,
  `dedup_key` varchar(180) NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notifications_dedup_key_unique` (`dedup_key`),
  KEY `notifications_user_id_is_read_index` (`user_id`,`is_read`),
  KEY `notifications_plant_id_index` (`plant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notification_preferences` (
  `user_id` bigint(20) unsigned NOT NULL,
  `enable_in_app` tinyint(1) NOT NULL DEFAULT 1,
  `enable_browser` tinyint(1) NOT NULL DEFAULT 0,
  `remind_hour` time NOT NULL DEFAULT '07:00:00',
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `correlation_id` varchar(64) NOT NULL,
  `event_name` varchar(60) NOT NULL,
  `event_id` char(36) NOT NULL,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `payload` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `audit_logs_event_name_event_id_unique` (`event_name`,`event_id`),
  KEY `audit_logs_correlation_id_index` (`correlation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_01_01_000001_create_worker_tables', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_01_01_000002_create_broker_tables', 1);
-- ===== db_broker_laravel =====
DROP DATABASE IF EXISTS `db_broker_laravel`;
CREATE DATABASE `db_broker_laravel` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_broker_laravel`;

CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `circuit_breakers` (
  `service_name` varchar(80) NOT NULL,
  `state` enum('CLOSED','OPEN','HALF_OPEN') NOT NULL DEFAULT 'CLOSED',
  `failure_count` int(10) unsigned NOT NULL DEFAULT 0,
  `changed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`service_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
