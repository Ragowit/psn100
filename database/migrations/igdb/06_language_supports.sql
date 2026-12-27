-- Supported languages from IGDB (audio, subtitles, interface), shown on the game page and
-- filterable on /game. Languages are stored in igdb_entity type 9 and linked through
-- igdb_game_entity relations 10 (audio), 11 (subtitles) and 12 (interface). Only the CHECK
-- constraints change; no rows are touched. Rollback: 06R_rollback_language_supports.sql.

ALTER TABLE `igdb_entity`
  DROP CHECK `chk_igdb_entity_type`,
  ADD CONSTRAINT `chk_igdb_entity_type` CHECK (`type` BETWEEN 1 AND 9);

ALTER TABLE `igdb_game_entity`
  DROP CHECK `chk_igdb_game_entity_relation`,
  ADD CONSTRAINT `chk_igdb_game_entity_relation` CHECK (`relation` BETWEEN 1 AND 12);
