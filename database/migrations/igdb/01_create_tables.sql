-- IGDB data on the game pages (first step: tables only).
-- Creates new, empty tables; nothing existing is changed, so it is safe to run before
-- the code is deployed. Rollback: 99_rollback.sql.

CREATE TABLE `igdb_link` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `igdb_game_id` int UNSIGNED NOT NULL,
  `source` tinyint UNSIGNED NOT NULL,
  `linked_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `missing_at` datetime DEFAULT NULL,
  PRIMARY KEY (`np_communication_id`),
  KEY `idx_igdb_link_game` (`igdb_game_id`),
  CONSTRAINT `chk_igdb_link_source` CHECK (`source` IN (1, 2, 3)),
  CONSTRAINT `fk_igdb_link_np` FOREIGN KEY (`np_communication_id`)
    REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `igdb_game` (
  `id` int UNSIGNED NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `url` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `first_release_date` date DEFAULT NULL,
  `igdb_updated_at` datetime NOT NULL,
  `fetched_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `igdb_entity` (
  `type` tinyint UNSIGNED NOT NULL,
  `id` int UNSIGNED NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  PRIMARY KEY (`type`, `id`),
  CONSTRAINT `chk_igdb_entity_type` CHECK (`type` BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `igdb_game_entity` (
  `igdb_game_id` int UNSIGNED NOT NULL,
  `relation` tinyint UNSIGNED NOT NULL,
  `entity_type` tinyint UNSIGNED NOT NULL,
  `entity_id` int UNSIGNED NOT NULL,
  `position` smallint UNSIGNED NOT NULL DEFAULT '0',
  PRIMARY KEY (`igdb_game_id`, `relation`, `entity_id`),
  KEY `idx_igdb_game_entity_entity` (`entity_type`, `entity_id`),
  CONSTRAINT `chk_igdb_game_entity_relation` CHECK (`relation` BETWEEN 1 AND 8),
  CONSTRAINT `fk_igdb_game_entity_game` FOREIGN KEY (`igdb_game_id`)
    REFERENCES `igdb_game` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `igdb_release_date` (
  `igdb_game_id` int UNSIGNED NOT NULL,
  `platform_id` smallint UNSIGNED NOT NULL,
  `release_date` date NOT NULL,
  PRIMARY KEY (`igdb_game_id`, `platform_id`),
  CONSTRAINT `fk_igdb_release_date_game` FOREIGN KEY (`igdb_game_id`)
    REFERENCES `igdb_game` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `igdb_state` (
  `name` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
