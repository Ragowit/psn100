-- trophy_earned v2 migration, step 4: account index (after the backfill).
--
-- Online index build; the mirror triggers keep writing meanwhile. Concurrent
-- writes are buffered in the online alter log, so raise its limit for the
-- build and restore it afterwards (the default 128M can overflow on a
-- multi-hour build and abort the ALTER).
--
-- Check that @@innodb_tmpdir (or @@tmpdir) is on disk, not tmpfs, with room for
-- the sort files (roughly the size of the index) before running this.

SET @te_v2_old_alter_log_size = @@GLOBAL.innodb_online_alter_log_max_size;
SET GLOBAL innodb_online_alter_log_max_size = 8589934592;

ALTER TABLE `trophy_earned_v2`
    ADD KEY `idx_te_account_trophy` (`account_id`, `trophy_id`, `earned`, `earned_date`),
    ALGORITHM = INPLACE, LOCK = NONE;

SET GLOBAL innodb_online_alter_log_max_size = @te_v2_old_alter_log_size;
