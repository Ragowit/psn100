-- IGDB on the game pages, step 2: visitors' suggestions and wrong-link reports, and
-- IGDB games an admin has ruled out for a trophy list.
-- Creates new, empty tables; safe to run before the code is deployed. Rollback: 99_rollback.sql
-- (drops these two tables together with the ones from 01_create_tables.sql).

CREATE TABLE `igdb_submission` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `kind` tinyint UNSIGNED NOT NULL,
  `igdb_reference` varchar(210) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT '',
  `reported_igdb_id` int UNSIGNED DEFAULT NULL,
  `proposed_igdb_id` int UNSIGNED DEFAULT NULL,
  `igdb_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `igdb_url` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `igdb_platforms` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `lookup_status` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `u_igdb_submission_np_ip` (`np_communication_id`, `ip_address`),
  KEY `idx_igdb_submission_lookup` (`lookup_status`, `id`),
  CONSTRAINT `chk_igdb_submission_kind` CHECK (`kind` IN (1, 2)),
  CONSTRAINT `chk_igdb_submission_lookup` CHECK (`lookup_status` IN (0, 1, 2, 3)),
  CONSTRAINT `fk_igdb_submission_np` FOREIGN KEY (`np_communication_id`)
    REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `igdb_rejection` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `igdb_game_id` int UNSIGNED NOT NULL,
  `rejected_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`np_communication_id`, `igdb_game_id`),
  CONSTRAINT `fk_igdb_rejection_np` FOREIGN KEY (`np_communication_id`)
    REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
