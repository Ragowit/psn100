-- Cheat detection step 2: stored findings and manual flags.
--
-- player_cheat_finding      One row per player and rule that matched, with the
--                           trophy dates that triggered it. Tells which games a
--                           player was flagged for and lets a rule be reverted.
-- player_cheat_manual_flag  Players flagged by hand (admin/cheater.php, or flagged
--                           before automation without a matching rule). Reverting
--                           a rule never unflags these.
--
-- Creating the tables changes no player. Run once, then run
--   php wwwroot/cron/cheat_detection_backfill.php
-- to store findings for every player and mark the remaining flagged players
-- as manual.

CREATE TABLE IF NOT EXISTS `player_cheat_finding` (
  `account_id` bigint UNSIGNED NOT NULL,
  `rule_id` int UNSIGNED NOT NULL,
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `first_earned_date` datetime DEFAULT NULL,
  `second_earned_date` datetime DEFAULT NULL,
  `trophy_count` smallint UNSIGNED DEFAULT NULL,
  `detected_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`account_id`, `rule_id`),
  KEY `idx_player_cheat_finding_rule` (`rule_id`),
  CONSTRAINT `fk_player_cheat_finding_rule` FOREIGN KEY (`rule_id`) REFERENCES `cheat_rule` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `player_cheat_manual_flag` (
  `account_id` bigint UNSIGNED NOT NULL,
  `flagged_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `note` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
