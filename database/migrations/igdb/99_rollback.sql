-- Removes everything 01_create_tables.sql, 02_submissions.sql and 03_match_attempts.sql
-- created, including all IGDB links (set by admins or automatically) and all visitor submissions.
DROP TABLE IF EXISTS `igdb_match_attempt`, `igdb_rejection`, `igdb_submission`, `igdb_release_date`,
  `igdb_game_entity`, `igdb_entity`, `igdb_game`, `igdb_link`, `igdb_state`;
