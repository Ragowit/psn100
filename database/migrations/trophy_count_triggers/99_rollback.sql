-- Run this first, and then restore the previous code. The new code works with the triggers too.

SET SESSION lock_wait_timeout = 5;

DELIMITER $$

CREATE TRIGGER `after_delete_trophy_earned` AFTER DELETE ON `trophy_earned` FOR EACH ROW BEGIN
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND OLD.earned = 1
        AND (SELECT `np_communication_id` FROM `trophy` WHERE `id` = OLD.trophy_id) LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr - 1 WHERE account_id = OLD.account_id;
    END IF;
END$$

CREATE TRIGGER `after_insert_trophy_earned` AFTER INSERT ON `trophy_earned` FOR EACH ROW BEGIN
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND NEW.earned = 1
        AND (SELECT `np_communication_id` FROM `trophy` WHERE `id` = NEW.trophy_id) LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr + 1 WHERE account_id = NEW.account_id;
    END IF;
END$$

CREATE TRIGGER `after_update_trophy_earned` AFTER UPDATE ON `trophy_earned` FOR EACH ROW BEGIN
    -- earned only transitions 0→1 (never 1→0); inserts handle the initial value.
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND OLD.earned = 0
        AND NEW.earned = 1
        AND (SELECT `np_communication_id` FROM `trophy` WHERE `id` = NEW.trophy_id) LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr + 1 WHERE account_id = NEW.account_id;
    END IF;
END$$

DELIMITER ;
