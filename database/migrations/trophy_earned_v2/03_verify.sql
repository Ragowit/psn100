-- trophy_earned v2 migration, step 3: per-title verification.
--
-- Compares every title in trophy_earned with trophy_earned_v2 inside one
-- consistent snapshot, so live writes (mirrored in the same transaction) cannot
-- cause false mismatches. Results go to trophy_earned_v2_check; resumable.
--
--   CALL trophy_earned_v2_verify(<max seconds>, 0);  -- check titles not yet checked
--   CALL trophy_earned_v2_verify(<max seconds>, 1);  -- re-check titles that mismatched
--
-- A title matches when row counts and the XOR of per-row CRC32 checksums agree.
-- orphan_rows: old rows without a trophy row (cannot be migrated).
-- group_mismatch_rows: old rows whose group_id differs from trophy.group_id.

CREATE TABLE IF NOT EXISTS `trophy_earned_v2_check` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `old_rows` bigint UNSIGNED NOT NULL,
  `new_rows` bigint UNSIGNED NOT NULL,
  `orphan_rows` bigint UNSIGNED NOT NULL,
  `group_mismatch_rows` bigint UNSIGNED NOT NULL,
  `old_checksum` bigint UNSIGNED NOT NULL,
  `new_checksum` bigint UNSIGNED NOT NULL,
  `matches` tinyint NOT NULL,
  `checked_at` datetime NOT NULL,
  PRIMARY KEY (`np_communication_id`),
  KEY `idx_te_v2_check_matches` (`matches`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DELIMITER $$

DROP PROCEDURE IF EXISTS `trophy_earned_v2_verify`$$

CREATE PROCEDURE `trophy_earned_v2_verify`(IN p_max_seconds int UNSIGNED, IN p_recheck_mismatches tinyint)
BEGIN
    DECLARE v_deadline datetime;
    DECLARE v_np varchar(12);
    DECLARE v_last varchar(12) DEFAULT '';
    DECLARE v_old_rows, v_new_rows, v_orphans, v_group_mismatch bigint UNSIGNED;
    DECLARE v_old_sum, v_new_sum bigint UNSIGNED;

    SET v_deadline = NOW() + INTERVAL p_max_seconds SECOND;

    title_loop: LOOP
        IF NOW() >= v_deadline THEN
            LEAVE title_loop;
        END IF;

        IF p_recheck_mismatches = 1 THEN
            SET v_np = (
                SELECT MIN(`np_communication_id`) FROM `trophy_earned_v2_check`
                WHERE `matches` = 0 AND `np_communication_id` > v_last
            );
        ELSE
            SET v_np = (
                SELECT MIN(tt.`np_communication_id`) FROM `trophy_title` tt
                WHERE tt.`np_communication_id` > v_last
                  AND NOT EXISTS (
                      SELECT 1 FROM `trophy_earned_v2_check` c
                      WHERE c.`np_communication_id` = tt.`np_communication_id`
                  )
            );
        END IF;
        IF v_np IS NULL THEN
            LEAVE title_loop;
        END IF;
        SET v_last = v_np;

        START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;

        SELECT
            COUNT(*),
            IFNULL(SUM(t.`id` IS NULL), 0),
            IFNULL(SUM(t.`group_id` <> te.`group_id`), 0),
            BIT_XOR(CRC32(CONCAT_WS('|', te.`order_id`, te.`account_id`,
                IFNULL(te.`earned_date`, '-'), IFNULL(te.`progress`, '-'), te.`earned`)))
        INTO v_old_rows, v_orphans, v_group_mismatch, v_old_sum
        FROM `trophy_earned` te
        LEFT JOIN `trophy` t
            ON t.`np_communication_id` = te.`np_communication_id` AND t.`order_id` = te.`order_id`
        WHERE te.`np_communication_id` = v_np;

        SELECT
            COUNT(*),
            BIT_XOR(CRC32(CONCAT_WS('|', t.`order_id`, te.`account_id`,
                IFNULL(te.`earned_date`, '-'), IFNULL(te.`progress`, '-'), te.`earned`)))
        INTO v_new_rows, v_new_sum
        FROM `trophy` t
        JOIN `trophy_earned_v2` te ON te.`trophy_id` = t.`id`
        WHERE t.`np_communication_id` = v_np;

        COMMIT;

        INSERT INTO `trophy_earned_v2_check` VALUES (
            v_np, v_old_rows, v_new_rows, v_orphans, v_group_mismatch, v_old_sum, v_new_sum,
            v_old_rows = v_new_rows AND v_old_sum = v_new_sum, NOW()
        ) AS r
        ON DUPLICATE KEY UPDATE
            `old_rows` = r.old_rows, `new_rows` = r.new_rows, `orphan_rows` = r.orphan_rows,
            `group_mismatch_rows` = r.group_mismatch_rows, `old_checksum` = r.old_checksum,
            `new_checksum` = r.new_checksum, `matches` = r.matches, `checked_at` = r.checked_at;
    END LOOP;

    SELECT
        COUNT(*) AS titles_checked,
        IFNULL(SUM(`matches` = 0), 0) AS titles_mismatched,
        IFNULL(SUM(`old_rows`), 0) AS old_rows,
        IFNULL(SUM(`new_rows`), 0) AS new_rows,
        IFNULL(SUM(`orphan_rows`), 0) AS orphan_rows,
        IFNULL(SUM(`group_mismatch_rows`), 0) AS group_mismatch_rows
    FROM `trophy_earned_v2_check`;
END$$

DELIMITER ;
