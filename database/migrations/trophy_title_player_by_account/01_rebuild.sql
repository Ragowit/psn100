-- Store trophy_title_player by player, and without the rarity columns that nothing reads any more.
-- Upload the new code first, and stop the scan workers: the table can be read but not written while
-- it is rebuilt. See README.md.

-- Give up instead of making the site wait behind a long-running query.
SET SESSION lock_wait_timeout = 15;

ALTER TABLE `trophy_title_player`
  DROP COLUMN `rarity_points`,
  DROP COLUMN `common`,
  DROP COLUMN `uncommon`,
  DROP COLUMN `rare`,
  DROP COLUMN `epic`,
  DROP COLUMN `legendary`,
  DROP COLUMN `in_game_rarity_points`,
  DROP COLUMN `in_game_common`,
  DROP COLUMN `in_game_uncommon`,
  DROP COLUMN `in_game_rare`,
  DROP COLUMN `in_game_epic`,
  DROP COLUMN `in_game_legendary`,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (`account_id`,`np_communication_id`) USING BTREE,
  DROP KEY `idx_ttp_account_id_progress_updated`,
  DROP KEY `idx_ttp_leaderboard`,
  ADD KEY `idx_ttp_leaderboard` (`np_communication_id`,`progress` DESC,`platinum` DESC,`gold` DESC,`silver` DESC,`bronze` DESC,`last_updated_date`,`first_trophy_date`,`last_trophy_date`),
  ALGORITHM=INPLACE, LOCK=SHARED;
