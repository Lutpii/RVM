-- Generated from current migrations and LocalFixtureSeeder; synthetic local data only.
-- Local passwords: password. No production records, tokens or payout accounts.
SET NAMES utf8mb4;
SET @OLD_SQL_MODE=@@SQL_MODE;
SET SQL_MODE='NO_BACKSLASH_ESCAPES,NO_AUTO_VALUE_ON_ZERO';
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE `admin_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` bigint unsigned NOT NULL,
  `action` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_id` bigint unsigned DEFAULT NULL,
  `details` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `admin_logs_admin_id_foreign` (`admin_id`),
  CONSTRAINT `admin_logs_admin_id_foreign` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `app_settings` (
  `key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` json NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bin_alert_episodes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `machine_id` bigint unsigned NOT NULL,
  `material` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `highest_band` tinyint unsigned NOT NULL,
  `opened_at` datetime NOT NULL,
  `last_notified_at` datetime DEFAULT NULL,
  `acknowledged_by` bigint unsigned DEFAULT NULL,
  `acknowledged_actor_id` bigint unsigned DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bae_machine_fk` (`machine_id`),
  KEY `bae_ack_user_fk` (`acknowledged_by`),
  CONSTRAINT `bae_ack_user_fk` FOREIGN KEY (`acknowledged_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bae_machine_fk` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bin_alert_notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `episode_id` bigint unsigned NOT NULL,
  `band` tinyint unsigned NOT NULL,
  `slot` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `next_attempt_at` datetime NOT NULL,
  `lease_token` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lease_until` datetime DEFAULT NULL,
  `telegram_message_id` bigint unsigned DEFAULT NULL,
  `last_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ban_delivery_uq` (`episode_id`,`band`,`slot`),
  CONSTRAINT `ban_episode_fk` FOREIGN KEY (`episode_id`) REFERENCES `bin_alert_episodes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bin_alert_states` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `machine_id` bigint unsigned NOT NULL,
  `material` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `current_episode_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bas_machine_material_uq` (`machine_id`,`material`),
  KEY `bas_episode_fk` (`current_episode_id`),
  CONSTRAINT `bas_episode_fk` FOREIGN KEY (`current_episode_id`) REFERENCES `bin_alert_episodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `bas_machine_fk` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cash_out_actions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `redemption_id` bigint unsigned NOT NULL,
  `action` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action_id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `claim_token` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `result` json NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_out_actions_action_id_unique` (`action_id`),
  KEY `cash_out_actions_redemption_id_foreign` (`redemption_id`),
  KEY `cash_out_actions_actor_id_foreign` (`actor_id`),
  CONSTRAINT `cash_out_actions_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cash_out_actions_redemption_id_foreign` FOREIGN KEY (`redemption_id`) REFERENCES `reward_redemptions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cash_out_notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `redemption_id` bigint unsigned NOT NULL,
  `channel` enum('telegram','email') COLLATE utf8mb4_unicode_ci NOT NULL,
  `step` enum('send','edit','reply','mail') COLLATE utf8mb4_unicode_ci NOT NULL,
  `event` enum('created','paid','rejected','failed') COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','sent','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `last_error` text COLLATE utf8mb4_unicode_ci,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `suppressed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cash_out_notifications_redemption_id_foreign` (`redemption_id`),
  CONSTRAINT `cash_out_notifications_redemption_id_foreign` FOREIGN KEY (`redemption_id`) REFERENCES `reward_redemptions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `compactor_batches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `machine_id` bigint unsigned NOT NULL,
  `plastic_count` int unsigned NOT NULL,
  `aluminum_count` int unsigned NOT NULL,
  `non_target_count` int unsigned NOT NULL DEFAULT '0',
  `points_earned` int unsigned NOT NULL,
  `carbon_kg` decimal(10,3) NOT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `compactor_batches_user_id_foreign` (`user_id`),
  KEY `compactor_batches_machine_id_created_at_index` (`machine_id`,`created_at`),
  CONSTRAINT `compactor_batches_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `compactor_batches_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `composter_deposits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `machine_id` bigint unsigned NOT NULL,
  `weight_kg` decimal(8,2) NOT NULL,
  `points_earned` int unsigned NOT NULL,
  `carbon_kg` decimal(10,3) NOT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `composter_deposits_user_id_foreign` (`user_id`),
  KEY `composter_deposits_machine_id_created_at_index` (`machine_id`,`created_at`),
  CONSTRAINT `composter_deposits_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `composter_deposits_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `demo_data_annotations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` bigint unsigned NOT NULL,
  `revision` int unsigned NOT NULL,
  `classification` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `demo_data_annotations_entity_type_entity_id_revision_unique` (`entity_type`,`entity_id`,`revision`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `demo_generation_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `run_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `seed` bigint unsigned NOT NULL,
  `window_start` timestamp NOT NULL,
  `window_end` timestamp NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `demo_generation_runs_run_key_unique` (`run_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `demo_points_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `points_change` bigint NOT NULL,
  `balance_after` bigint unsigned NOT NULL,
  `type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_kind` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_id` bigint unsigned DEFAULT NULL,
  `event_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `demo_points_history_event_key_unique` (`event_key`),
  KEY `demo_points_history_user_id_created_at_id_index` (`user_id`,`created_at`,`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `demo_points_history` (`id`, `user_id`, `points_change`, `balance_after`, `type`, `source_kind`, `source_id`, `event_key`, `created_at`, `updated_at`) VALUES ('1', '4', '10', '10', 'earned', 'transaction', '2', 'local-fixture-demo-earned', '2026-12-01 10:00:00', '2026-12-01 10:00:00');

CREATE TABLE `demo_source_keys` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `run_id` bigint unsigned NOT NULL,
  `entity_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `demo_source_keys_source_key_unique` (`source_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `detection_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ai_detected_type` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ai_confidence` decimal(5,4) DEFAULT NULL,
  `is_mock` tinyint(1) NOT NULL DEFAULT '0',
  `is_guest` tinyint(1) NOT NULL DEFAULT '0',
  `session_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `machine_id` bigint unsigned DEFAULT NULL,
  `ground_truth_correct` tinyint(1) DEFAULT NULL,
  `ground_truth_label` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `detection_logs_session_id_foreign` (`session_id`),
  KEY `detection_logs_user_id_foreign` (`user_id`),
  KEY `detection_logs_machine_id_foreign` (`machine_id`),
  KEY `detection_logs_reviewed_by_foreign` (`reviewed_by`),
  CONSTRAINT `detection_logs_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `detection_logs_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `detection_logs_session_id_foreign` FOREIGN KEY (`session_id`) REFERENCES `recycling_sessions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `detection_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `locations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `spot` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `locations` (`id`, `name`, `latitude`, `longitude`, `created_at`, `updated_at`, `spot`) VALUES ('1', 'FKOM', NULL, NULL, '2026-12-12 12:51:32', '2026-12-12 12:51:32', NULL);
INSERT INTO `locations` (`id`, `name`, `latitude`, `longitude`, `created_at`, `updated_at`, `spot`) VALUES ('2', 'FTKEE', NULL, NULL, '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL);
INSERT INTO `locations` (`id`, `name`, `latitude`, `longitude`, `created_at`, `updated_at`, `spot`) VALUES ('3', 'DSME', NULL, NULL, '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL);

CREATE TABLE `machine_maintenance_records` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `machine_id` bigint unsigned NOT NULL,
  `technician_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `action_taken` text COLLATE utf8mb4_unicode_ci,
  `status` enum('open','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `opened_by` bigint unsigned DEFAULT NULL,
  `closed_by` bigint unsigned DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `machine_maintenance_records_machine_id_foreign` (`machine_id`),
  KEY `machine_maintenance_records_opened_by_foreign` (`opened_by`),
  KEY `machine_maintenance_records_closed_by_foreign` (`closed_by`),
  CONSTRAINT `machine_maintenance_records_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `machine_maintenance_records_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `machine_maintenance_records_opened_by_foreign` FOREIGN KEY (`opened_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=68 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('1', '2014_10_12_000000_create_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('10', '2026_09_09_000001_create_detection_logs_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('11', '2026_09_10_000001_widen_points_history_type_enum', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('12', '2026_09_10_000002_create_reward_items_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('13', '2026_09_10_000003_create_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('14', '2026_09_13_000001_add_expired_status_to_recycling_sessions', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('15', '2026_09_14_000001_add_review_details_to_detection_logs_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('16', '2026_09_18_000001_add_cash_fields_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('17', '2026_10_28_000001_add_voucher_fields_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('18', '2026_10_28_000002_create_reward_item_images_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('19', '2026_11_11_000001_add_monitoring_fields_to_rvm_machines', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('2', '2014_10_12_100000_create_password_reset_tokens_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('20', '2026_11_11_000002_create_machine_maintenance_records_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('21', '2026_11_11_000003_add_account_status_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('22', '2026_11_11_000004_add_idempotency_key_to_transactions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('23', '2026_11_12_000001_add_avatar_icon_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('24', '2026_11_12_000002_add_is_demo_flags', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('25', '2026_11_13_000002_add_display_order_to_rvm_machines', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('26', '2026_11_15_000001_add_display_no_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('27', '2026_11_15_000002_add_last_login_at_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('28', '2026_11_16_000001_add_machine_type_and_locations', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('29', '2026_11_16_000002_create_platform_activity_tables', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('3', '2019_08_19_000000_create_failed_jobs_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('30', '2026_11_23_000001_add_translations_to_reward_items_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('31', '2026_11_24_000001_create_app_settings_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('32', '2026_11_30_000001_add_version_to_app_settings_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('33', '2026_11_30_000002_add_cash_out_columns_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('34', '2026_11_30_000003_create_user_payout_accounts_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('35', '2026_11_30_000004_create_cash_out_actions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('36', '2026_11_30_000005_create_cash_out_notifications_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('37', '2026_11_30_000006_add_refund_to_points_history_type', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('38', '2026_11_30_000007_backfill_legacy_cash_redemptions', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('39', '2026_11_30_000008_add_source_payout_account_id_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('4', '2019_12_14_000001_create_personal_access_tokens_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('40', '2026_12_01_000001_create_session_items_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('41', '2026_12_02_000001_add_account_role_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('42', '2026_12_02_000002_add_demo_total_points_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('43', '2026_12_02_000003_add_must_change_password_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('44', '2026_12_02_000004_add_credit_currency_to_recycling_sessions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('45', '2026_12_02_000005_add_demo_start_points_to_recycling_sessions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('46', '2026_12_02_000006_add_demo_end_points_to_recycling_sessions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('47', '2026_12_02_000007_add_demo_points_earned_to_recycling_sessions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('48', '2026_12_02_000008_add_demo_points_earned_to_transactions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('49', '2026_12_02_000009_add_is_demo_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('5', '2026_05_07_000001_add_ai_confidence_to_transactions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('50', '2026_12_02_000010_add_demo_refund_history_id_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('51', '2026_12_02_000011_add_is_demo_to_user_payout_accounts_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('52', '2026_12_02_000012_add_activity_count_to_rvm_machines_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('53', '2026_12_02_000013_add_suppressed_at_to_cash_out_notifications_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('54', '2026_12_02_000014_create_demo_points_history_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('55', '2026_12_02_000015_create_demo_data_annotations_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('56', '2026_12_02_000016_create_demo_generation_runs_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('57', '2026_12_02_000017_create_demo_source_keys_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('58', '2026_12_02_000018_create_operational_audit_logs_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('59', '2026_12_02_000019_add_is_demo_payout_status_index_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('6', '2026_05_07_000002_create_rvm_machines_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('60', '2026_12_02_000020_add_is_demo_started_at_index_to_recycling_sessions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('61', '2026_12_02_000021_add_account_role_index_to_users_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('62', '2026_12_03_000001_add_spot_to_locations_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('63', '2026_12_04_000001_add_expires_at_to_reward_redemptions_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('64', '2026_12_04_000002_create_reward_categories_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('65', '2026_12_05_000001_create_point_notices_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('66', '2026_12_06_000001_change_bin_levels_to_decimal', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('67', '2026_12_06_000002_create_bin_alert_episodes_table', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('7', '2026_05_07_000003_create_rvm_core_tables', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('8', '2026_05_10_000001_add_kiosk_token_to_qr_sessions', '1');
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES ('9', '2026_05_10_000003_fix_rvm_machines_schema', '1');

CREATE TABLE `operational_audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `principal` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `action` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `details` json NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `point_adjustment_operations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `operation_type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `original_actor_id` bigint unsigned NOT NULL,
  `original_user_id` bigint unsigned DEFAULT NULL,
  `currency` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` bigint unsigned DEFAULT NULL,
  `reason_code` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason_text` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `internal_note` text COLLATE utf8mb4_unicode_ci,
  `ledger_table` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ledger_id` bigint unsigned DEFAULT NULL,
  `response_json` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pao_request_key_uq` (`request_key`),
  KEY `pao_actor_fk` (`actor_id`),
  KEY `pao_user_fk` (`user_id`),
  CONSTRAINT `pao_actor_fk` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `pao_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `point_notices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `original_user_id` bigint unsigned NOT NULL,
  `currency` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ledger_table` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ledger_id` bigint unsigned NOT NULL,
  `direction` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `points` bigint unsigned NOT NULL,
  `balance_after` bigint unsigned NOT NULL,
  `reason_code` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason_text` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `seen_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pn_ledger_uq` (`ledger_table`,`ledger_id`),
  KEY `pn_unseen_idx` (`user_id`,`currency`,`seen_at`),
  CONSTRAINT `pn_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `points_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `transaction_id` bigint unsigned DEFAULT NULL,
  `session_id` bigint unsigned DEFAULT NULL,
  `points_change` int NOT NULL,
  `balance_after` int NOT NULL,
  `type` enum('earned','deducted','redeemed','refund') COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `points_history_source_source_id_index` (`source`,`source_id`),
  KEY `ph_user_retained_fk` (`user_id`),
  CONSTRAINT `ph_user_retained_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `points_history` (`id`, `user_id`, `transaction_id`, `session_id`, `points_change`, `balance_after`, `type`, `description`, `created_at`, `updated_at`, `source`, `source_id`) VALUES ('1', '2', '1', '1', '10', '10', 'earned', 'Local fixture recycling', '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, NULL);

CREATE TABLE `qr_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `machine_id` bigint unsigned NOT NULL,
  `qr_token` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kiosk_token` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','scanned','expired') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `scanned_by` bigint unsigned DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `qr_sessions_qr_token_unique` (`qr_token`),
  UNIQUE KEY `qr_sessions_kiosk_token_unique` (`kiosk_token`),
  KEY `qr_sessions_machine_id_foreign` (`machine_id`),
  CONSTRAINT `qr_sessions_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `recycling_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `machine_id` bigint unsigned NOT NULL,
  `status` enum('active','completed','expired') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `start_points` int NOT NULL DEFAULT '0',
  `end_points` int NOT NULL DEFAULT '0',
  `points_earned` int NOT NULL DEFAULT '0',
  `total_items` int NOT NULL DEFAULT '0',
  `started_at` timestamp NULL DEFAULT NULL,
  `ended_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '0',
  `credit_currency` varchar(8) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `demo_start_points` int NOT NULL DEFAULT '0',
  `demo_end_points` int NOT NULL DEFAULT '0',
  `demo_points_earned` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `recycling_sessions_session_code_unique` (`session_code`),
  KEY `recycling_sessions_user_id_foreign` (`user_id`),
  KEY `recycling_sessions_machine_id_foreign` (`machine_id`),
  KEY `recycling_sessions_is_demo_started_at_index` (`is_demo`,`started_at`),
  CONSTRAINT `recycling_sessions_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `recycling_sessions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `recycling_sessions` (`id`, `session_code`, `user_id`, `machine_id`, `status`, `start_points`, `end_points`, `points_earned`, `total_items`, `started_at`, `ended_at`, `created_at`, `updated_at`, `is_demo`, `credit_currency`, `demo_start_points`, `demo_end_points`, `demo_points_earned`) VALUES ('1', 'FIXTURE-USER1', '2', '1', 'completed', '0', '10', '10', '1', '2026-12-01 10:00:00', '2026-12-01 10:01:00', '2026-12-01 10:00:00', '2026-12-01 10:00:00', '0', 'real', '0', '0', '0');
INSERT INTO `recycling_sessions` (`id`, `session_code`, `user_id`, `machine_id`, `status`, `start_points`, `end_points`, `points_earned`, `total_items`, `started_at`, `ended_at`, `created_at`, `updated_at`, `is_demo`, `credit_currency`, `demo_start_points`, `demo_end_points`, `demo_points_earned`) VALUES ('2', 'FIXTURE-DEMO', '4', '4', 'completed', '0', '0', '0', '1', '2026-12-01 10:00:00', '2026-12-01 10:01:00', '2026-12-01 10:00:00', '2026-12-01 10:00:00', '1', 'demo', '0', '10', '10');

CREATE TABLE `reward_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `slug` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reward_categories_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reward_item_images` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reward_item_id` bigint unsigned NOT NULL,
  `mime` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `data` mediumblob NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reward_item_images_reward_item_id_unique` (`reward_item_id`),
  CONSTRAINT `reward_item_images_reward_item_id_foreign` FOREIGN KEY (`reward_item_id`) REFERENCES `reward_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reward_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `category` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `points_cost` int unsigned NOT NULL,
  `stock` int unsigned DEFAULT NULL,
  `valid_from` timestamp NULL DEFAULT NULL,
  `valid_until` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `image_stored_at` timestamp NULL DEFAULT NULL,
  `name_en` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_id` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description_en` text COLLATE utf8mb4_unicode_ci,
  `description_id` text COLLATE utf8mb4_unicode_ci,
  `category_en` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reward_category_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ri_reward_category_idx` (`reward_category_id`),
  CONSTRAINT `ri_reward_category_fk` FOREIGN KEY (`reward_category_id`) REFERENCES `reward_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `reward_items` (`id`, `name`, `description`, `category`, `image_path`, `points_cost`, `stock`, `valid_from`, `valid_until`, `is_active`, `created_at`, `updated_at`, `image_stored_at`, `name_en`, `name_id`, `description_en`, `description_id`, `category_en`, `category_id`, `reward_category_id`) VALUES ('1', 'Buku nota contoh tempatan', NULL, NULL, NULL, '100', '20', NULL, NULL, '1', '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, 'Local fixture notebook', 'Buku catatan contoh lokal', NULL, NULL, NULL, NULL, NULL);
INSERT INTO `reward_items` (`id`, `name`, `description`, `category`, `image_path`, `points_cost`, `stock`, `valid_from`, `valid_until`, `is_active`, `created_at`, `updated_at`, `image_stored_at`, `name_en`, `name_id`, `description_en`, `description_id`, `category_en`, `category_id`, `reward_category_id`) VALUES ('2', 'Botol contoh tempatan', NULL, NULL, NULL, '200', '20', NULL, NULL, '1', '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, 'Local fixture bottle', 'Botol contoh lokal', NULL, NULL, NULL, NULL, NULL);

CREATE TABLE `reward_redemptions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `reward_item_id` bigint unsigned DEFAULT NULL,
  `reward_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `points_spent` int unsigned NOT NULL,
  `cash_amount_rm` decimal(10,2) DEFAULT NULL,
  `ewallet_provider` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ewallet_account` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `voucher_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `used_at` timestamp NULL DEFAULT NULL,
  `used_by` bigint unsigned DEFAULT NULL,
  `payout_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payout_method` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `destination_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_token` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payout_reference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reject_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `operation_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `create_payload_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_name_snapshot` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_email_snapshot` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `provenance` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claimed_at` timestamp NULL DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `refunded_at` timestamp NULL DEFAULT NULL,
  `claimed_by` bigint unsigned DEFAULT NULL,
  `paid_by` bigint unsigned DEFAULT NULL,
  `amount_sen` int unsigned DEFAULT NULL,
  `rate_snapshot` json DEFAULT NULL,
  `refund_points_history_id` bigint unsigned DEFAULT NULL,
  `needs_reconciliation` tinyint(1) NOT NULL DEFAULT '0',
  `reconciliation_note` text COLLATE utf8mb4_unicode_ci,
  `telegram_message_id` bigint DEFAULT NULL,
  `source_payout_account_id` bigint unsigned DEFAULT NULL,
  `is_demo` tinyint(1) DEFAULT NULL,
  `demo_refund_history_id` bigint DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reward_redemptions_voucher_code_unique` (`voucher_code`),
  UNIQUE KEY `reward_redemptions_refund_points_history_id_unique` (`refund_points_history_id`),
  UNIQUE KEY `reward_redemptions_user_id_operation_id_unique` (`user_id`,`operation_id`),
  KEY `reward_redemptions_reward_item_id_foreign` (`reward_item_id`),
  KEY `reward_redemptions_used_by_foreign` (`used_by`),
  KEY `reward_redemptions_claimed_by_foreign` (`claimed_by`),
  KEY `reward_redemptions_paid_by_foreign` (`paid_by`),
  KEY `reward_redemptions_is_demo_payout_status_index` (`is_demo`,`payout_status`),
  KEY `rr_user_expires_idx` (`user_id`,`expires_at`),
  CONSTRAINT `reward_redemptions_claimed_by_foreign` FOREIGN KEY (`claimed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reward_redemptions_paid_by_foreign` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reward_redemptions_reward_item_id_foreign` FOREIGN KEY (`reward_item_id`) REFERENCES `reward_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reward_redemptions_used_by_foreign` FOREIGN KEY (`used_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reward_redemptions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rvm_machines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `machine_code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `location_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `status` enum('active','inactive','maintenance') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `aluminum_level` decimal(5,2) NOT NULL DEFAULT '0.00',
  `plastic_level` decimal(5,2) NOT NULL DEFAULT '0.00',
  `glass_level` decimal(5,2) NOT NULL DEFAULT '0.00',
  `paper_level` decimal(5,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `api_key_hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `fault_active` tinyint(1) NOT NULL DEFAULT '0',
  `fault_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fault_since` timestamp NULL DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '0',
  `display_order` int unsigned DEFAULT NULL,
  `machine_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'rvm',
  `location_id` bigint unsigned DEFAULT NULL,
  `activity_count` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `rvm_machines_machine_code_unique` (`machine_code`),
  UNIQUE KEY `rvm_machines_api_key_hash_unique` (`api_key_hash`),
  KEY `rvm_machines_location_id_foreign` (`location_id`),
  KEY `rvm_machines_machine_type_index` (`machine_type`),
  CONSTRAINT `rvm_machines_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `rvm_machines` (`id`, `machine_code`, `name`, `location_name`, `latitude`, `longitude`, `status`, `aluminum_level`, `plastic_level`, `glass_level`, `paper_level`, `created_at`, `updated_at`, `api_key_hash`, `last_seen_at`, `fault_active`, `fault_reason`, `fault_since`, `is_demo`, `display_order`, `machine_type`, `location_id`, `activity_count`) VALUES ('1', 'RVM-001', 'Local fixture RVM-001', 'FKOM', NULL, NULL, 'active', '0.00', '0.00', '0.00', '0.00', '2026-12-12 12:51:31', '2026-12-12 12:51:31', NULL, NULL, '0', NULL, NULL, '0', NULL, 'rvm', '1', '0');
INSERT INTO `rvm_machines` (`id`, `machine_code`, `name`, `location_name`, `latitude`, `longitude`, `status`, `aluminum_level`, `plastic_level`, `glass_level`, `paper_level`, `created_at`, `updated_at`, `api_key_hash`, `last_seen_at`, `fault_active`, `fault_reason`, `fault_since`, `is_demo`, `display_order`, `machine_type`, `location_id`, `activity_count`) VALUES ('2', 'RVM-002', 'Local fixture RVM-002', 'FTKEE', NULL, NULL, 'active', '0.00', '0.00', '0.00', '0.00', '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, NULL, '0', NULL, NULL, '0', NULL, 'rvm', '2', '0');
INSERT INTO `rvm_machines` (`id`, `machine_code`, `name`, `location_name`, `latitude`, `longitude`, `status`, `aluminum_level`, `plastic_level`, `glass_level`, `paper_level`, `created_at`, `updated_at`, `api_key_hash`, `last_seen_at`, `fault_active`, `fault_reason`, `fault_since`, `is_demo`, `display_order`, `machine_type`, `location_id`, `activity_count`) VALUES ('3', 'RVM-DSME', 'Local fixture RVM-DSME', 'DSME', NULL, NULL, 'active', '0.00', '0.00', '0.00', '0.00', '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, NULL, '0', NULL, NULL, '0', NULL, 'rvm', '3', '0');
INSERT INTO `rvm_machines` (`id`, `machine_code`, `name`, `location_name`, `latitude`, `longitude`, `status`, `aluminum_level`, `plastic_level`, `glass_level`, `paper_level`, `created_at`, `updated_at`, `api_key_hash`, `last_seen_at`, `fault_active`, `fault_reason`, `fault_since`, `is_demo`, `display_order`, `machine_type`, `location_id`, `activity_count`) VALUES ('4', 'DEMO-001', 'Local fixture DEMO-001', 'FKOM', NULL, NULL, 'active', '0.00', '0.00', '0.00', '0.00', '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, NULL, '0', NULL, NULL, '1', NULL, 'rvm', '1', '0');

CREATE TABLE `session_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `machine_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `material` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `confidence` decimal(5,4) DEFAULT NULL,
  `is_mock` tinyint(1) NOT NULL DEFAULT '0',
  `quoted_points` int DEFAULT NULL,
  `credited_points` int DEFAULT NULL,
  `simulated_points` int DEFAULT NULL,
  `deposit_job_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deposit_reserved_at` timestamp NULL DEFAULT NULL,
  `dropped_at` timestamp NULL DEFAULT NULL,
  `credited_at` timestamp NULL DEFAULT NULL,
  `reject_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `session_items_machine_id_foreign` (`machine_id`),
  KEY `session_items_user_id_foreign` (`user_id`),
  KEY `session_items_session_id_status_index` (`session_id`,`status`),
  CONSTRAINT `session_items_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`),
  CONSTRAINT `session_items_session_id_foreign` FOREIGN KEY (`session_id`) REFERENCES `recycling_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `session_items_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `machine_id` bigint unsigned NOT NULL,
  `material_selected` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ai_detected_type` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ai_confidence` decimal(5,4) DEFAULT NULL,
  `is_valid` tinyint(1) NOT NULL DEFAULT '0',
  `weight_grams` int NOT NULL DEFAULT '0',
  `points_earned` int NOT NULL DEFAULT '0',
  `points_deducted` int NOT NULL DEFAULT '0',
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `idempotency_key` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT '0',
  `item_id` bigint unsigned DEFAULT NULL,
  `demo_points_earned` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `transactions_session_idempotency_unique` (`session_id`,`idempotency_key`),
  UNIQUE KEY `transactions_item_id_unique` (`item_id`),
  KEY `transactions_user_id_foreign` (`user_id`),
  KEY `transactions_machine_id_foreign` (`machine_id`),
  KEY `transactions_is_demo_index` (`is_demo`),
  CONSTRAINT `transactions_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `session_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `transactions_machine_id_foreign` FOREIGN KEY (`machine_id`) REFERENCES `rvm_machines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `transactions_session_id_foreign` FOREIGN KEY (`session_id`) REFERENCES `recycling_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `transactions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `transactions` (`id`, `session_id`, `user_id`, `machine_id`, `material_selected`, `ai_detected_type`, `ai_confidence`, `is_valid`, `weight_grams`, `points_earned`, `points_deducted`, `image_path`, `created_at`, `updated_at`, `idempotency_key`, `is_demo`, `item_id`, `demo_points_earned`) VALUES ('1', '1', '2', '1', 'plastic', 'plastic', NULL, '1', '0', '10', '0', NULL, '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, '0', NULL, '0');
INSERT INTO `transactions` (`id`, `session_id`, `user_id`, `machine_id`, `material_selected`, `ai_detected_type`, `ai_confidence`, `is_valid`, `weight_grams`, `points_earned`, `points_deducted`, `image_path`, `created_at`, `updated_at`, `idempotency_key`, `is_demo`, `item_id`, `demo_points_earned`) VALUES ('2', '2', '4', '4', 'plastic', 'plastic', NULL, '1', '0', '0', '0', NULL, '2026-12-01 10:00:00', '2026-12-01 10:00:00', NULL, '1', NULL, '10');

CREATE TABLE `user_payout_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `destination_type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `provider` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bank_code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `is_demo` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payout_account_destination_unique` (`user_id`,`destination_type`,`provider`,`account`),
  CONSTRAINT `user_payout_accounts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `display_no` int unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `google_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar_icon` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_points` int unsigned NOT NULL DEFAULT '0',
  `role` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'user',
  `is_verified` tinyint NOT NULL DEFAULT '0',
  `otp_code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `otp_expires_at` timestamp NULL DEFAULT NULL,
  `preferred_language` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `theme_preference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `account_status` enum('active','suspended') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `last_login_at` timestamp NULL DEFAULT NULL,
  `account_role` varchar(16) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `demo_total_points` bigint unsigned NOT NULL DEFAULT '0',
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_phone_unique` (`phone`),
  UNIQUE KEY `users_google_id_unique` (`google_id`),
  UNIQUE KEY `users_display_no_unique` (`display_no`),
  KEY `users_account_role_index` (`account_role`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `users` (`id`, `display_no`, `name`, `email`, `phone`, `password_hash`, `google_id`, `avatar_url`, `avatar_icon`, `total_points`, `role`, `is_verified`, `otp_code`, `otp_expires_at`, `preferred_language`, `theme_preference`, `remember_token`, `created_at`, `updated_at`, `account_status`, `last_login_at`, `account_role`, `demo_total_points`, `must_change_password`) VALUES ('1', '1', 'Local fixture Admin', 'admin@example.test', NULL, '$2y$12$RUnoMYU8IDwN7qtvDwt/D.Fpm03zFLLgOePqDOQZNZyVnKk.6broC', NULL, NULL, NULL, '0', 'admin', '1', NULL, NULL, NULL, NULL, NULL, '2026-12-12 12:51:34', '2026-12-12 12:51:34', 'active', NULL, 'admin', '0', '0');
INSERT INTO `users` (`id`, `display_no`, `name`, `email`, `phone`, `password_hash`, `google_id`, `avatar_url`, `avatar_icon`, `total_points`, `role`, `is_verified`, `otp_code`, `otp_expires_at`, `preferred_language`, `theme_preference`, `remember_token`, `created_at`, `updated_at`, `account_status`, `last_login_at`, `account_role`, `demo_total_points`, `must_change_password`) VALUES ('2', '2', 'Local fixture User1', 'user1@example.test', NULL, '$2y$12$Rh6ta.9yMkda1kb5fhLv3e88NLbMw3auR7nHcY3x3sPSjskMfuuqi', NULL, NULL, NULL, '10', 'user', '1', NULL, NULL, NULL, NULL, NULL, '2026-12-12 12:51:35', '2026-12-12 12:51:35', 'active', NULL, 'user', '0', '0');
INSERT INTO `users` (`id`, `display_no`, `name`, `email`, `phone`, `password_hash`, `google_id`, `avatar_url`, `avatar_icon`, `total_points`, `role`, `is_verified`, `otp_code`, `otp_expires_at`, `preferred_language`, `theme_preference`, `remember_token`, `created_at`, `updated_at`, `account_status`, `last_login_at`, `account_role`, `demo_total_points`, `must_change_password`) VALUES ('3', '3', 'Local fixture User2', 'user2@example.test', NULL, '$2y$12$XEm9r0dKkrG5N86GdgNEEepFZWoAgJwMzaj5bQYKVNWuRQcOD8qcS', NULL, NULL, NULL, '0', 'user', '1', NULL, NULL, NULL, NULL, NULL, '2026-12-12 12:51:35', '2026-12-12 12:51:35', 'active', NULL, 'user', '0', '0');
INSERT INTO `users` (`id`, `display_no`, `name`, `email`, `phone`, `password_hash`, `google_id`, `avatar_url`, `avatar_icon`, `total_points`, `role`, `is_verified`, `otp_code`, `otp_expires_at`, `preferred_language`, `theme_preference`, `remember_token`, `created_at`, `updated_at`, `account_status`, `last_login_at`, `account_role`, `demo_total_points`, `must_change_password`) VALUES ('4', '4', 'Local fixture Demo', 'demo@example.test', NULL, '$2y$12$h/S9Mh67ve5KwWjAQygW9uVtsaT5uuXWW2YeE/dtwfZ0js8w3KotS', NULL, NULL, NULL, '0', 'user', '1', NULL, NULL, NULL, NULL, NULL, '2026-12-12 12:51:35', '2026-12-12 12:51:35', 'active', NULL, 'demo', '10', '0');

SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET SQL_MODE=@OLD_SQL_MODE;
