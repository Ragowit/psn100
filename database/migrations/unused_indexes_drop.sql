-- Drops three indexes that no query reads.
-- Safe to run before or after uploading the code.
ALTER TABLE `player` DROP KEY `idx_player_ranking`, ALGORITHM = INPLACE, LOCK = NONE;
ALTER TABLE `trophy_group_history` DROP KEY `idx_trophy_group_history_group`, ALGORITHM = INPLACE, LOCK = NONE;
ALTER TABLE `trophy_title_history` DROP KEY `idx_trophy_title_history_discovered_at`, ALGORITHM = INPLACE, LOCK = NONE;
