-- IGDB on the game pages, step 3: automatic matching. Remembers when each trophy list was last
-- tried and how it went, so lists without a safe match are only retried every 30 days.
-- Creates a new, empty table; safe to run before the code is deployed. Rollback: 99_rollback.sql
-- (drops this table together with the ones from 01 and 02), or just this table:
--   DROP TABLE `igdb_match_attempt`;

CREATE TABLE `igdb_match_attempt` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `result` tinyint UNSIGNED NOT NULL,
  `matching_games` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `attempted_at` datetime NOT NULL,
  PRIMARY KEY (`np_communication_id`),
  KEY `idx_igdb_match_attempt_attempted` (`attempted_at`),
  CONSTRAINT `chk_igdb_match_attempt_result` CHECK (`result` IN (1, 2, 3, 4)),
  CONSTRAINT `fk_igdb_match_attempt_np` FOREIGN KEY (`np_communication_id`)
    REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
