-- trophy_title_player first/last trophy date, step 3: remove the backfill helpers.

DROP PROCEDURE IF EXISTS `trophy_title_player_dates_backfill`;
DROP TABLE IF EXISTS `trophy_title_player_dates_state`;
