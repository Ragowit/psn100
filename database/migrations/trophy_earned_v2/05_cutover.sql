-- trophy_earned v2 migration, step 5: cutover.
--
-- Preconditions: backfill finished, account index built, verification clean,
-- and every writer stopped: site in maintenance, psn100 crontab emptied, php-fpm
-- stopped and no application connection left in MySQL (see README, Cutover). Deploy the
-- application code for the new schema right after this script.
--
-- After the swap, trophy_earned_old is kept in sync from the new table by
-- reverse mirror triggers, so 06_rollback.sql can switch back without losing
-- scans made after the cutover. 07_finalize.sql removes the old table.

-- Stop mirroring into v2 and retire the old trophy_count_npwr triggers.
DROP TRIGGER `te_v2_mirror_insert`;
DROP TRIGGER `te_v2_mirror_update`;
DROP TRIGGER `te_v2_mirror_delete`;
DROP TRIGGER `te_v2_trophy_delete`;
DROP TRIGGER `after_insert_trophy_earned`;
DROP TRIGGER `after_update_trophy_earned`;
DROP TRIGGER `after_delete_trophy_earned`;

RENAME TABLE
    `trophy_earned` TO `trophy_earned_old`,
    `trophy_earned_v2` TO `trophy_earned`;

DELIMITER $$

-- trophy_count_npwr triggers for the new schema (same rules, trophy looked up by id).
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

-- Reverse mirror: keep trophy_earned_old identical until 07_finalize.sql.
CREATE TRIGGER `te_old_mirror_insert` AFTER INSERT ON `trophy_earned`
FOR EACH ROW FOLLOWS `after_insert_trophy_earned`
BEGIN
    INSERT INTO `trophy_earned_old`
        (`np_communication_id`, `group_id`, `order_id`, `account_id`, `earned_date`, `progress`, `earned`)
    SELECT * FROM (
        SELECT t.`np_communication_id`, t.`group_id`, t.`order_id`, NEW.account_id AS account_id,
               NEW.earned_date AS earned_date, NEW.progress AS progress, NEW.earned AS earned
        FROM `trophy` t WHERE t.`id` = NEW.trophy_id
    ) AS n
    ON DUPLICATE KEY UPDATE `earned_date` = n.earned_date, `progress` = n.progress, `earned` = n.earned;
END$$

CREATE TRIGGER `te_old_mirror_update` AFTER UPDATE ON `trophy_earned`
FOR EACH ROW FOLLOWS `after_update_trophy_earned`
BEGIN
    IF NOT (OLD.trophy_id <=> NEW.trophy_id AND OLD.account_id <=> NEW.account_id) THEN
        DELETE o FROM `trophy_earned_old` o
        JOIN `trophy` t ON t.`np_communication_id` = o.`np_communication_id` AND t.`order_id` = o.`order_id`
        WHERE t.`id` = OLD.trophy_id AND o.`account_id` = OLD.account_id;
    END IF;
    INSERT INTO `trophy_earned_old`
        (`np_communication_id`, `group_id`, `order_id`, `account_id`, `earned_date`, `progress`, `earned`)
    SELECT * FROM (
        SELECT t.`np_communication_id`, t.`group_id`, t.`order_id`, NEW.account_id AS account_id,
               NEW.earned_date AS earned_date, NEW.progress AS progress, NEW.earned AS earned
        FROM `trophy` t WHERE t.`id` = NEW.trophy_id
    ) AS n
    ON DUPLICATE KEY UPDATE `earned_date` = n.earned_date, `progress` = n.progress, `earned` = n.earned;
END$$

CREATE TRIGGER `te_old_mirror_delete` AFTER DELETE ON `trophy_earned`
FOR EACH ROW FOLLOWS `after_delete_trophy_earned`
BEGIN
    DELETE o FROM `trophy_earned_old` o
    JOIN `trophy` t ON t.`np_communication_id` = o.`np_communication_id` AND t.`order_id` = o.`order_id`
    WHERE t.`id` = OLD.trophy_id AND o.`account_id` = OLD.account_id;
END$$

-- The new code deletes trophy_earned before trophy; this keeps the old table
-- clean if a trophy is deleted anyway.
CREATE TRIGGER `te_old_trophy_delete` BEFORE DELETE ON `trophy`
FOR EACH ROW
BEGIN
    DELETE FROM `trophy_earned_old`
    WHERE `np_communication_id` = OLD.np_communication_id AND `order_id` = OLD.order_id;
END$$

DELIMITER ;
