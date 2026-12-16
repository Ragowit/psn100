-- trophy_earned v2 migration, step 2: backfill procedure.
--
-- Copies trophy_earned into trophy_earned_v2 one trophy at a time, in trophy.id
-- order (append-only inserts into the v2 primary key), in account_id chunks.
-- Resumable: progress is kept in trophy_earned_v2_state, and a stopped run
-- continues with the trophy it was working on.
--
--   CALL trophy_earned_v2_backfill(<max seconds>, <rows per chunk>);
--   UPDATE trophy_earned_v2_state SET stop_requested = 1 WHERE id = 1;  -- stop after the current trophy
--
-- Correctness with live writes: INSERT ... SELECT under REPEATABLE READ takes
-- shared locks on the source rows, so a concurrent write to a row waits until
-- its chunk is committed and the mirror trigger then applies the newer state.
-- INSERT IGNORE never overwrites a row the mirror triggers already wrote.

DELIMITER $$

DROP PROCEDURE IF EXISTS `trophy_earned_v2_backfill`$$

CREATE PROCEDURE `trophy_earned_v2_backfill`(IN p_max_seconds int UNSIGNED, IN p_chunk_rows int UNSIGNED)
BEGIN
    DECLARE v_deadline datetime;
    DECLARE v_trophy_id bigint UNSIGNED;
    DECLARE v_np varchar(12);
    DECLARE v_order smallint UNSIGNED;
    DECLARE v_lo decimal(20, 0);
    DECLARE v_hi bigint UNSIGNED;
    DECLARE v_chunk_count int UNSIGNED;
    DECLARE v_last_chunk tinyint;
    DECLARE v_copied bigint UNSIGNED DEFAULT 0;
    DECLARE v_failed tinyint DEFAULT 0;
    DECLARE v_attempts int UNSIGNED;

    IF @@SESSION.transaction_isolation <> 'REPEATABLE-READ' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Run the backfill under REPEATABLE READ.';
    END IF;

    SET v_deadline = NOW() + INTERVAL p_max_seconds SECOND;
    UPDATE `trophy_earned_v2_state`
    SET `started_at` = IFNULL(`started_at`, NOW()), `stop_requested` = 0
    WHERE `id` = 1;

    trophy_loop: LOOP
        IF NOW() >= v_deadline
            OR (SELECT `stop_requested` FROM `trophy_earned_v2_state` WHERE `id` = 1) = 1 THEN
            LEAVE trophy_loop;
        END IF;

        SET v_trophy_id = (
            SELECT MIN(`id`) FROM `trophy`
            WHERE `id` > (SELECT `last_trophy_id` FROM `trophy_earned_v2_state` WHERE `id` = 1)
        );
        IF v_trophy_id IS NULL THEN
            UPDATE `trophy_earned_v2_state` SET `finished_at` = NOW(), `updated_at` = NOW() WHERE `id` = 1;
            LEAVE trophy_loop;
        END IF;
        IF v_trophy_id > 4294967295 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'trophy.id does not fit trophy_earned_v2.trophy_id.';
        END IF;

        SET v_np = (SELECT `np_communication_id` FROM `trophy` WHERE `id` = v_trophy_id);
        SET v_order = (SELECT `order_id` FROM `trophy` WHERE `id` = v_trophy_id);
        SET v_lo = -1;
        SET v_copied = 0;

        chunk_loop: LOOP
            SELECT MAX(c.`account_id`), COUNT(*) INTO v_hi, v_chunk_count FROM (
                SELECT `account_id` FROM `trophy_earned`
                WHERE `np_communication_id` = v_np AND `order_id` = v_order AND `account_id` > v_lo
                ORDER BY `account_id`
                LIMIT p_chunk_rows
            ) c;
            IF v_hi IS NULL THEN
                LEAVE chunk_loop;
            END IF;
            -- A short chunk is the last one; skip the extra probe for an empty chunk.
            SET v_last_chunk = v_chunk_count < p_chunk_rows;

            SET v_attempts = 0;
            retry_loop: LOOP
                BEGIN
                    -- Deadlock or lock wait timeout: roll back the chunk and retry it.
                    DECLARE EXIT HANDLER FOR 1205, 1213
                    BEGIN
                        ROLLBACK;
                        SET v_failed = 1;
                    END;

                    SET v_failed = 0;
                    START TRANSACTION;
                    INSERT IGNORE INTO `trophy_earned_v2`
                        (`trophy_id`, `account_id`, `earned_date`, `progress`, `earned`)
                    SELECT v_trophy_id, `account_id`, `earned_date`, `progress`, `earned`
                    FROM `trophy_earned`
                    WHERE `np_communication_id` = v_np
                      AND `order_id` = v_order
                      AND `account_id` > v_lo
                      AND `account_id` <= v_hi;
                    SET v_copied = v_copied + ROW_COUNT();
                    COMMIT;
                END;

                IF v_failed = 0 THEN
                    LEAVE retry_loop;
                END IF;
                SET v_attempts = v_attempts + 1;
                IF v_attempts >= 10 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Chunk failed 10 times on lock conflicts.';
                END IF;
                DO SLEEP(1);
            END LOOP;

            IF v_last_chunk THEN
                LEAVE chunk_loop;
            END IF;
            SET v_lo = v_hi;
        END LOOP;

        UPDATE `trophy_earned_v2_state`
        SET `last_trophy_id` = v_trophy_id, `rows_copied` = `rows_copied` + v_copied, `updated_at` = NOW()
        WHERE `id` = 1;
    END LOOP;

    SELECT `last_trophy_id`, `rows_copied`, `started_at`, `updated_at`, `finished_at`
    FROM `trophy_earned_v2_state` WHERE `id` = 1;
END$$

DELIMITER ;
