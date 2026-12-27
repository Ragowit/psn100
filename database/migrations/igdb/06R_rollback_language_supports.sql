-- Undoes 06_language_supports.sql. Deploy the code without language supports first, then
-- remove the stored languages so the narrower CHECK constraints accept the remaining rows.

DELETE FROM `igdb_game_entity` WHERE `relation` IN (10, 11, 12);
DELETE FROM `igdb_entity` WHERE `type` = 9;
DELETE FROM `igdb_state` WHERE `name` IN ('filter_options:audio', 'filter_options:subtitles', 'filter_options:interface');

ALTER TABLE `igdb_game_entity`
  DROP CHECK `chk_igdb_game_entity_relation`,
  ADD CONSTRAINT `chk_igdb_game_entity_relation` CHECK (`relation` BETWEEN 1 AND 9);

ALTER TABLE `igdb_entity`
  DROP CHECK `chk_igdb_entity_type`,
  ADD CONSTRAINT `chk_igdb_entity_type` CHECK (`type` BETWEEN 1 AND 8);
