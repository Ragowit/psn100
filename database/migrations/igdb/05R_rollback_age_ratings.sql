-- Undoes 05_age_ratings.sql. Deploy the code without age ratings first, then remove the
-- stored age ratings so the narrower CHECK constraints accept the remaining rows.

DELETE FROM `igdb_game_entity` WHERE `relation` = 9;
DELETE FROM `igdb_entity` WHERE `type` = 8;
DELETE FROM `igdb_state` WHERE `name` = 'filter_options:age_rating';

ALTER TABLE `igdb_game_entity`
  DROP CHECK `chk_igdb_game_entity_relation`,
  ADD CONSTRAINT `chk_igdb_game_entity_relation` CHECK (`relation` BETWEEN 1 AND 8);

ALTER TABLE `igdb_entity`
  DROP CHECK `chk_igdb_entity_type`,
  ADD CONSTRAINT `chk_igdb_entity_type` CHECK (`type` BETWEEN 1 AND 7);
