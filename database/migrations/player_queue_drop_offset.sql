-- Drops player_queue.offset, which no code reads or writes.
-- Safe to run before or after deploying the code; it does not depend on the trophy_earned migration.
ALTER TABLE `player_queue` DROP COLUMN `offset`, ALGORITHM = INSTANT;
