-- trophy_title_player first/last trophy date, step 2: resumable backfill.
--
-- Walks players in account_id order and stores MIN/MAX(earned_date) of each player's earned
-- trophies per title, read through idx_te_account_trophy (one statement per player).
--
--   CALL trophy_title_player_dates_backfill(<max seconds>, NULL);
--       first pass over every player; call again to continue where it stopped.
--   CALL trophy_title_player_dates_backfill(<max seconds>, '<started_at of the first pass>');
--       after the new code is deployed: only players scanned since the first pass started
--       (their rows may have been written by the old code in the meantime).
--
-- Stop early: UPDATE trophy_title_player_dates_state SET stop_requested = 1;

CREATE TABLE IF NOT EXISTS `trophy_title_player_dates_state` (
  `id` tinyint UNSIGNED NOT NULL,
  `since` datetime DEFAULT NULL,
  `last_account_id` bigint UNSIGNED NOT NULL DEFAULT '0',
  `players_done` bigint UNSIGNED NOT NULL DEFAULT '0',
  `stop_requested` tinyint NOT NULL DEFAULT '0',
  `started_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DELIMITER $$

DROP PROCEDURE IF EXISTS `trophy_title_player_dates_backfill`$$

CREATE PROCEDURE `trophy_title_player_dates_backfill`(IN p_max_seconds int UNSIGNED, IN p_since datetime)
BEGIN
    DECLARE v_deadline datetime;
    DECLARE v_last bigint UNSIGNED;
    DECLARE v_account bigint UNSIGNED;
    DECLARE v_done bigint UNSIGNED;
    DECLARE v_attempt int DEFAULT 0;
    DECLARE v_retry tinyint DEFAULT 0;

    SET v_deadline = NOW() + INTERVAL p_max_seconds SECOND;

    INSERT IGNORE INTO `trophy_title_player_dates_state` (`id`, `since`, `started_at`, `updated_at`)
    VALUES (1, p_since, NOW(), NOW());
    -- A new mode (first pass or catch-up since another time) starts from the first player again.
    UPDATE `trophy_title_player_dates_state`
    SET `since` = p_since, `last_account_id` = 0, `players_done` = 0,
        `started_at` = NOW(), `updated_at` = NOW(), `finished_at` = NULL
    WHERE `id` = 1 AND NOT (`since` <=> p_since);
    UPDATE `trophy_title_player_dates_state` SET `stop_requested` = 0 WHERE `id` = 1;

    SELECT `last_account_id`, `players_done` INTO v_last, v_done
    FROM `trophy_title_player_dates_state` WHERE `id` = 1;

    player_loop: LOOP
        IF NOW() >= v_deadline
            OR (SELECT `stop_requested` FROM `trophy_title_player_dates_state` WHERE `id` = 1) = 1 THEN
            LEAVE player_loop;
        END IF;

        SET v_account = (
            SELECT MIN(`account_id`) FROM `player`
            WHERE `account_id` > v_last AND (p_since IS NULL OR `last_updated_date` >= p_since)
        );
        IF v_account IS NULL THEN
            UPDATE `trophy_title_player_dates_state` SET `finished_at` = NOW(), `updated_at` = NOW() WHERE `id` = 1;
            LEAVE player_loop;
        END IF;

        SET v_attempt = 0;
        retry_loop: LOOP
            SET v_retry = 0;
            BEGIN
                DECLARE EXIT HANDLER FOR 1205, 1213 BEGIN
                    SET v_retry = 1;
                END;
                UPDATE `trophy_title_player` ttp
                JOIN (
                    SELECT t.`np_communication_id`,
                        MIN(te.`earned_date`) AS first_trophy_date,
                        MAX(te.`earned_date`) AS last_trophy_date
                    FROM `trophy_earned` te FORCE INDEX (`idx_te_account_trophy`)
                    JOIN `trophy` t ON t.`id` = te.`trophy_id`
                    WHERE te.`account_id` = v_account AND te.`earned` = 1
                    GROUP BY t.`np_communication_id`
                ) d ON ttp.`np_communication_id` = d.`np_communication_id` AND ttp.`account_id` = v_account
                SET ttp.`first_trophy_date` = d.first_trophy_date,
                    ttp.`last_trophy_date` = d.last_trophy_date;
            END;
            IF v_retry = 0 THEN
                LEAVE retry_loop;
            END IF;
            SET v_attempt = v_attempt + 1;
            IF v_attempt >= 10 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'trophy_title_player dates: too many lock retries';
            END IF;
            DO SLEEP(0.2 * v_attempt);
        END LOOP;

        SET v_last = v_account;
        SET v_done = v_done + 1;
        UPDATE `trophy_title_player_dates_state`
        SET `last_account_id` = v_last, `players_done` = v_done, `updated_at` = NOW()
        WHERE `id` = 1;
    END LOOP;

    SELECT `since`, `last_account_id`, `players_done`, `started_at`, `updated_at`, `finished_at`
    FROM `trophy_title_player_dates_state` WHERE `id` = 1;
END$$

DELIMITER ;
