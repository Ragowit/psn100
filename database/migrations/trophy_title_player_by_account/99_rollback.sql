-- Back to the old tables, before the previous code is uploaded. Stop the scan workers first, and run
-- 99_rollback_groups.sql afterwards. See README.md.

SET SESSION lock_wait_timeout = 15;

-- The previous code fills in the rarity columns when it scans a player.
ALTER TABLE `trophy_title_player`
  ADD COLUMN `rarity_points` int UNSIGNED NOT NULL DEFAULT '0' AFTER `last_updated_date`,
  ADD COLUMN `common` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `rarity_points`,
  ADD COLUMN `uncommon` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `common`,
  ADD COLUMN `rare` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `uncommon`,
  ADD COLUMN `epic` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `rare`,
  ADD COLUMN `legendary` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `epic`,
  ADD COLUMN `in_game_rarity_points` int UNSIGNED NOT NULL DEFAULT '0' AFTER `legendary`,
  ADD COLUMN `in_game_common` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `in_game_rarity_points`,
  ADD COLUMN `in_game_uncommon` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `in_game_common`,
  ADD COLUMN `in_game_rare` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `in_game_uncommon`,
  ADD COLUMN `in_game_epic` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `in_game_rare`,
  ADD COLUMN `in_game_legendary` smallint UNSIGNED NOT NULL DEFAULT '0' AFTER `in_game_epic`,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (`np_communication_id`,`account_id`) USING BTREE,
  ADD KEY `idx_ttp_account_id_progress_updated` (`account_id`,`progress`,`last_updated_date`),
  DROP KEY `idx_ttp_leaderboard`,
  ADD KEY `idx_ttp_leaderboard` (`np_communication_id`,`progress` DESC,`platinum` DESC,`gold` DESC,`silver` DESC,`bronze` DESC,`last_updated_date`),
  ALGORITHM=INPLACE, LOCK=SHARED;

RENAME TABLE `trophy_group_player_old` TO `trophy_group_player`;
