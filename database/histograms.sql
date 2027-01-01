-- Optimizer histograms for PSN 100% (MySQL 9.7 LTS; AUTO UPDATE needs 8.4+).
-- Run after initial schema import and periodically after large data changes.
-- AUTO UPDATE keeps histograms current when ANALYZE TABLE runs or InnoDB
-- recalculates persistent statistics.
--
-- player_ranking is intentionally omitted: PlayerRankingCronJob changes most of
-- it every 5 minutes, and AUTO UPDATE would rebuild the histograms each time.
--
-- trophy_earned is intentionally omitted: the table is billions of rows and
-- hundreds of GiB. ANALYZE TABLE would run for hours and AUTO UPDATE would
-- rebuild histograms on every InnoDB stats refresh. Queries already filter by
-- trophy_id or account_id, which are the first columns of its two keys.

ANALYZE TABLE player
    UPDATE HISTOGRAM ON status, last_updated_date, country, points, rarity_points, in_game_rarity_points
    WITH 256 BUCKETS AUTO UPDATE;

ANALYZE TABLE player_queue
    UPDATE HISTOGRAM ON request_time
    WITH 64 BUCKETS AUTO UPDATE;

ANALYZE TABLE trophy_title_player
    UPDATE HISTOGRAM ON progress, last_updated_date
    WITH 256 BUCKETS AUTO UPDATE;

ANALYZE TABLE trophy_title_meta
    UPDATE HISTOGRAM ON status, recent_players, owners, difficulty, rarity_points, in_game_rarity_points
    WITH 256 BUCKETS AUTO UPDATE;

ANALYZE TABLE trophy_title
    UPDATE HISTOGRAM ON platform
    WITH 32 BUCKETS AUTO UPDATE;

ANALYZE TABLE trophy_meta
    UPDATE HISTOGRAM ON status
    WITH 8 BUCKETS AUTO UPDATE;

ANALYZE TABLE psn100_change
    UPDATE HISTOGRAM ON change_type, time
    WITH 64 BUCKETS AUTO UPDATE;

ANALYZE TABLE log
    UPDATE HISTOGRAM ON time
    WITH 64 BUCKETS AUTO UPDATE;
