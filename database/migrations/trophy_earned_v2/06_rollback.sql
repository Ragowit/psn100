-- trophy_earned v2 migration: rollback after the cutover (step 5).
--
-- Stop every writer first (maintenance, crontab, php-fpm; see README) and deploy the previous application code right
-- after this script. trophy_earned_old has been kept identical by the reverse
-- mirror triggers, so no scans are lost. The new table becomes
-- trophy_earned_v2 again and stays mirrored, so the cutover can be retried.

DROP TRIGGER `te_old_mirror_insert`;
DROP TRIGGER `te_old_mirror_update`;
DROP TRIGGER `te_old_mirror_delete`;
DROP TRIGGER `te_old_trophy_delete`;
DROP TRIGGER `after_insert_trophy_earned`;
DROP TRIGGER `after_update_trophy_earned`;
DROP TRIGGER `after_delete_trophy_earned`;

RENAME TABLE
    `trophy_earned` TO `trophy_earned_v2`,
    `trophy_earned_old` TO `trophy_earned`;

DELIMITER $$

-- Original trophy_count_npwr triggers (as in database/psn100.sql before the migration).
CREATE TRIGGER `after_delete_trophy_earned` AFTER DELETE ON `trophy_earned` FOR EACH ROW BEGIN
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND OLD.earned = 1
        AND OLD.np_communication_id LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr - 1 WHERE account_id = OLD.account_id;
    END IF;
END$$

CREATE TRIGGER `after_insert_trophy_earned` AFTER INSERT ON `trophy_earned` FOR EACH ROW BEGIN
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND NEW.earned = 1
        AND NEW.np_communication_id LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr + 1 WHERE account_id = NEW.account_id;
    END IF;
END$$

CREATE TRIGGER `after_update_trophy_earned` AFTER UPDATE ON `trophy_earned` FOR EACH ROW BEGIN
    -- earned only transitions 0→1 (never 1→0); inserts handle the initial value.
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND OLD.earned = 0
        AND NEW.earned = 1
        AND NEW.np_communication_id LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr + 1 WHERE account_id = NEW.account_id;
    END IF;
END$$

DELIMITER ;

-- Next: run 01_triggers.sql again to re-create the v2 mirror triggers.
