-- trophy_earned v2 migration: abort before the cutover (step 5).
--
-- Removes everything steps 1-4 created. trophy_earned itself is untouched.

DROP TRIGGER IF EXISTS `te_v2_mirror_insert`;
DROP TRIGGER IF EXISTS `te_v2_mirror_update`;
DROP TRIGGER IF EXISTS `te_v2_mirror_delete`;
DROP TRIGGER IF EXISTS `te_v2_trophy_delete`;
DROP PROCEDURE IF EXISTS `trophy_earned_v2_backfill`;
DROP PROCEDURE IF EXISTS `trophy_earned_v2_verify`;
DROP TABLE IF EXISTS `trophy_earned_v2_check`;
DROP TABLE IF EXISTS `trophy_earned_v2_orphan`;
DROP TABLE IF EXISTS `trophy_earned_v2_state`;
DROP TABLE IF EXISTS `trophy_earned_v2`;
