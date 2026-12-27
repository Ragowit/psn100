-- Age ratings from IGDB, shown on the game page and filterable on /game.
-- They are stored like genres: igdb_entity type 8 (age rating category, e.g. "PEGI 18") and
-- igdb_game_entity relation 9. Only the CHECK constraints change; no rows are touched.
-- Rollback: 05R_rollback_age_ratings.sql.

ALTER TABLE `igdb_entity`
  DROP CHECK `chk_igdb_entity_type`,
  ADD CONSTRAINT `chk_igdb_entity_type` CHECK (`type` BETWEEN 1 AND 8);

ALTER TABLE `igdb_game_entity`
  DROP CHECK `chk_igdb_game_entity_relation`,
  ADD CONSTRAINT `chk_igdb_game_entity_relation` CHECK (`relation` BETWEEN 1 AND 9);
