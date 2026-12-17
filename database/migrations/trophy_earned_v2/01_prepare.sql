-- trophy_earned v2 migration, step 1: shadow table and mirror triggers.
--
-- Creates trophy_earned_v2 (keyed on trophy.id, not partitioned) and keeps it in
-- sync with every write to the current trophy_earned through AFTER triggers.
-- Safe to run while the site and the scanners are live. Undo with 90_abort.sql.
--
-- Run as a user with TRIGGER and CREATE ROUTINE privileges:
--   mysql psn100_database < 01_prepare.sql

-- The new table. The trophy index is created now because the backfill inserts
-- in trophy_id order; the account index is added after the backfill (step 3).
CREATE TABLE `trophy_earned_v2` (
  `trophy_id` int UNSIGNED NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `earned_date` datetime DEFAULT NULL,
  `progress` int UNSIGNED DEFAULT NULL,
  `earned` tinyint NOT NULL DEFAULT '1',
  PRIMARY KEY (`trophy_id`, `account_id`),
  KEY `idx_te_trophy_earned_date` (`trophy_id`, `earned`, `earned_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Backfill position, so the backfill can be stopped and resumed.
CREATE TABLE `trophy_earned_v2_state` (
  `id` tinyint UNSIGNED NOT NULL,
  `last_trophy_id` bigint UNSIGNED NOT NULL DEFAULT '0',
  `rows_copied` bigint UNSIGNED NOT NULL DEFAULT '0',
  `stop_requested` tinyint NOT NULL DEFAULT '0',
  `started_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `trophy_earned_v2_state` (`id`) VALUES (1);

-- Writes to trophy_earned whose trophy row does not exist. They cannot be
-- represented in v2; the list shows what would be lost (expected: empty).
CREATE TABLE `trophy_earned_v2_orphan` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `order_id` smallint UNSIGNED NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `seen_at` datetime NOT NULL,
  PRIMARY KEY (`np_communication_id`, `order_id`, `account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Next: 01_triggers.sql (mirror triggers).
