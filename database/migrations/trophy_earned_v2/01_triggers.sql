-- trophy_earned v2 migration: mirror triggers from trophy_earned into trophy_earned_v2.
-- Run after 01_prepare.sql, and again after 06_rollback.sql.

DELIMITER $$

-- Mirror triggers copy the final row state into v2. They run after the
-- existing trophy_count_npwr triggers and never touch player.
CREATE TRIGGER `te_v2_mirror_insert` AFTER INSERT ON `trophy_earned`
FOR EACH ROW FOLLOWS `after_insert_trophy_earned`
BEGIN
    DECLARE v_trophy_id bigint UNSIGNED;
    SET v_trophy_id = (
        SELECT `id` FROM `trophy`
        WHERE `np_communication_id` = NEW.np_communication_id AND `order_id` = NEW.order_id
    );
    IF v_trophy_id IS NULL THEN
        INSERT INTO `trophy_earned_v2_orphan` VALUES
            (NEW.np_communication_id, NEW.group_id, NEW.order_id, NEW.account_id, NOW()) AS o
        ON DUPLICATE KEY UPDATE `seen_at` = o.seen_at;
    ELSE
        INSERT INTO `trophy_earned_v2` (`trophy_id`, `account_id`, `earned_date`, `progress`, `earned`)
        VALUES (v_trophy_id, NEW.account_id, NEW.earned_date, NEW.progress, NEW.earned) AS n
        ON DUPLICATE KEY UPDATE `earned_date` = n.earned_date, `progress` = n.progress, `earned` = n.earned;
    END IF;
END$$

CREATE TRIGGER `te_v2_mirror_update` AFTER UPDATE ON `trophy_earned`
FOR EACH ROW FOLLOWS `after_update_trophy_earned`
BEGIN
    DECLARE v_trophy_id bigint UNSIGNED;
    IF NOT (OLD.np_communication_id <=> NEW.np_communication_id
            AND OLD.order_id <=> NEW.order_id
            AND OLD.account_id <=> NEW.account_id) THEN
        DELETE FROM `trophy_earned_v2`
        WHERE `account_id` = OLD.account_id
          AND `trophy_id` = (
              SELECT `id` FROM `trophy`
              WHERE `np_communication_id` = OLD.np_communication_id AND `order_id` = OLD.order_id
          );
    END IF;
    SET v_trophy_id = (
        SELECT `id` FROM `trophy`
        WHERE `np_communication_id` = NEW.np_communication_id AND `order_id` = NEW.order_id
    );
    IF v_trophy_id IS NULL THEN
        INSERT INTO `trophy_earned_v2_orphan` VALUES
            (NEW.np_communication_id, NEW.group_id, NEW.order_id, NEW.account_id, NOW()) AS o
        ON DUPLICATE KEY UPDATE `seen_at` = o.seen_at;
    ELSE
        INSERT INTO `trophy_earned_v2` (`trophy_id`, `account_id`, `earned_date`, `progress`, `earned`)
        VALUES (v_trophy_id, NEW.account_id, NEW.earned_date, NEW.progress, NEW.earned) AS n
        ON DUPLICATE KEY UPDATE `earned_date` = n.earned_date, `progress` = n.progress, `earned` = n.earned;
    END IF;
END$$

CREATE TRIGGER `te_v2_mirror_delete` AFTER DELETE ON `trophy_earned`
FOR EACH ROW FOLLOWS `after_delete_trophy_earned`
BEGIN
    -- When the trophy row is already gone (title deleted), te_v2_trophy_delete
    -- below has removed the v2 rows; the lookup is NULL and this is a no-op.
    DELETE FROM `trophy_earned_v2`
    WHERE `account_id` = OLD.account_id
      AND `trophy_id` = (
          SELECT `id` FROM `trophy`
          WHERE `np_communication_id` = OLD.np_communication_id AND `order_id` = OLD.order_id
      );
END$$

-- Deleting a trophy (GameResetService::delete) removes its v2 rows while the
-- trophy row still exists, because the old code deletes trophy before trophy_earned.
CREATE TRIGGER `te_v2_trophy_delete` BEFORE DELETE ON `trophy`
FOR EACH ROW
BEGIN
    DELETE FROM `trophy_earned_v2` WHERE `trophy_id` = OLD.id;
END$$

DELIMITER ;
