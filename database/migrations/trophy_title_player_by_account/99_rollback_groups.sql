-- After 99_rollback.sql, with @since set to when the new code was uploaded (UTC): counts the groups
-- of every title that has been scanned since then. The previous code does not do it by itself until
-- the player earns another trophy in the title. Can be repeated.

SET SESSION transaction_isolation = 'READ-COMMITTED';

REPLACE INTO trophy_group_player
    (np_communication_id, group_id, account_id, bronze, silver, gold, platinum, progress)
WITH scanned AS (
    SELECT ttp.np_communication_id, ttp.account_id
    FROM player p
    JOIN trophy_title_player ttp ON ttp.account_id = p.account_id
    WHERE p.last_updated_date >= @since
        AND (
            ttp.last_updated_date >= @since - INTERVAL 1 DAY
            OR NOT EXISTS (
                SELECT 1
                FROM trophy_group_player tgp
                WHERE tgp.account_id = ttp.account_id
                    AND tgp.np_communication_id = ttp.np_communication_id
            )
        )
),
earned AS (
    -- idx_te_account_trophy holds a player's trophies next to each other, so this reads few pages.
    SELECT /*+ JOIN_INDEX(te idx_te_account_trophy) */
        s.np_communication_id,
        t.group_id,
        s.account_id,
        COUNT(CASE WHEN t.type = 'bronze' THEN te.trophy_id END) AS bronze,
        COUNT(CASE WHEN t.type = 'silver' THEN te.trophy_id END) AS silver,
        COUNT(CASE WHEN t.type = 'gold' THEN te.trophy_id END) AS gold,
        COUNT(CASE WHEN t.type = 'platinum' THEN te.trophy_id END) AS platinum
    FROM scanned s
    JOIN trophy t ON t.np_communication_id = s.np_communication_id
    JOIN trophy_meta tm ON tm.trophy_id = t.id
    LEFT JOIN trophy_earned te ON te.trophy_id = t.id
        AND te.account_id = s.account_id
        AND te.earned = 1
        AND tm.status = 0
    GROUP BY s.np_communication_id, t.group_id, s.account_id
),
points AS (
    SELECT
        e.*,
        tg.platinum AS title_platinum,
        tg.bronze * 15 + tg.silver * 30 + tg.gold * 90 AS total,
        e.bronze * 15 + e.silver * 30 + e.gold * 90 AS done
    FROM earned e
    JOIN trophy_group tg ON tg.np_communication_id = e.np_communication_id AND tg.group_id = e.group_id
)
SELECT
    np_communication_id,
    group_id,
    account_id,
    bronze,
    silver,
    gold,
    platinum,
    CASE
        WHEN total = 0 THEN 100
        WHEN done >= total THEN IF(platinum < title_platinum, 99, 100)
        WHEN done = 0 THEN 0
        WHEN done * 100 < total THEN 1
        ELSE FLOOR(done * 100 / total)
    END
FROM points;
