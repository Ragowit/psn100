-- PlayStation Store link from IGDB, shown on the game page.
-- Adds one nullable column to igdb_game; existing rows get NULL until the next full IGDB
-- refresh fills them. Rollback: 04R_rollback_playstation_store_url.sql.

ALTER TABLE `igdb_game`
  ADD COLUMN `playstation_store_url` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL
  AFTER `url`;
