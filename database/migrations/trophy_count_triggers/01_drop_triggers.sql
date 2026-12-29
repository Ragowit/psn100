-- A scan now counts all of the player's trophies when it is done, so the triggers that counted them one
-- by one can go. They made every saved trophy slower, and a wrong count stayed wrong.
-- Upload the new code first, and wait until every scan worker has started again with it.

-- Dropping a trigger waits for the statements that use the table, and new ones wait in line behind it.
-- Better to give up soon and try again. The statements can be repeated.
SET SESSION lock_wait_timeout = 5;

DROP TRIGGER IF EXISTS `after_insert_trophy_earned`;
DROP TRIGGER IF EXISTS `after_update_trophy_earned`;
DROP TRIGGER IF EXISTS `after_delete_trophy_earned`;
