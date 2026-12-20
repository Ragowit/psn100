-- Removes everything 01_create_tables.sql and 02_submissions.sql created, including all IGDB links
-- set by admins and all visitor submissions.
DROP TABLE IF EXISTS `igdb_rejection`, `igdb_submission`, `igdb_release_date`, `igdb_game_entity`, `igdb_entity`,
  `igdb_game`, `igdb_link`, `igdb_state`;
