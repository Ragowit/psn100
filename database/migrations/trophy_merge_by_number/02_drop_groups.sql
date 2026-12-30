-- Run when the new code has been in use for a while. Until then, 99_rollback.sql is quicker without this.

ALTER TABLE `trophy_merge`
  DROP COLUMN `child_group_id`,
  DROP COLUMN `parent_group_id`,
  ALGORITHM=INSTANT;
