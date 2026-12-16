-- Cached leaderboard totals.
--
-- player_ranking_total  Number of ranked players per country, written by
--                       PlayerRankingUpdater (cron/5th_minute.php) right after
--                       each player_ranking rebuild. The leaderboards read their
--                       total from here instead of counting every ranked player
--                       on each page view. The overall total is SUM(players).
--
-- Creating the table changes no data. Until the next ranking run fills it, the
-- leaderboards fall back to counting live, so the order of deploying this file
-- and the code does not matter. To fill it at once, run
--   php wwwroot/cron/5th_minute.php
-- Rollback: DROP TABLE player_ranking_total; (the leaderboards count live again).

CREATE TABLE IF NOT EXISTS `player_ranking_total` (
  `country` varchar(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `players` int UNSIGNED NOT NULL,
  PRIMARY KEY (`country`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
