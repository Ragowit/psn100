-- trophy_earned v2 migration, step 7: finalize (when the new code has run
-- without problems and rollback is no longer wanted).
--
-- Removes the reverse mirror and the old table. This frees ~450 GB but cannot
-- be undone except by restoring from backup.

DROP TRIGGER `te_old_mirror_insert`;
DROP TRIGGER `te_old_mirror_update`;
DROP TRIGGER `te_old_mirror_delete`;
DROP TRIGGER `te_old_trophy_delete`;

DROP TABLE `trophy_earned_old`;

DROP PROCEDURE `trophy_earned_v2_backfill`;
DROP PROCEDURE `trophy_earned_v2_verify`;
DROP TABLE `trophy_earned_v2_state`;
DROP TABLE `trophy_earned_v2_orphan`;
DROP TABLE `trophy_earned_v2_check`;
