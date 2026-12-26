-- Players who opted out with "PSN100 OPTOUT" in their About Me, or through an admin.
-- Holds only what is needed to keep them from being added again.
-- Safe to run more than once. Run before deploying the code that uses it.

CREATE TABLE IF NOT EXISTS `player_opt_out` (
  `account_id` bigint UNSIGNED NOT NULL,
  `opted_out_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
