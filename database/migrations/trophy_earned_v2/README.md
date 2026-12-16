# trophy_earned v2 migration

Rebuilds `trophy_earned` as a non-partitioned table keyed on `trophy.id`:

| | Before | After |
|---|---|---|
| Key | `(np_communication_id, order_id, account_id)` | `(trophy_id, account_id)` |
| Columns | `np_communication_id`, `group_id`, `order_id`, `account_id`, `earned_date`, `progress`, `earned` | `trophy_id`, `account_id`, `earned_date`, `progress`, `earned` |
| Partitioning | `HASH(account_id)`, 256 partitions | none |
| Secondary keys | `(np, order, earned, earned_date)`, `(account, np, order, earned, earned_date)` | `(trophy_id, earned, earned_date)`, `(account_id, trophy_id, earned, earned_date)` |

`np_communication_id`, `group_id` and `order_id` come from `trophy` instead. Title-keyed
lookups no longer probe 256 partitions, and the table and its indexes shrink by about a third.

The application code for the new schema ships separately and is deployed at the cutover.

## Steps

Run each file with the `mysql` client from this directory, against the production schema.
Steps 1–4 run while the site and scanners are live.

| Step | File | What it does | Undo |
|---|---|---|---|
| 1 | `01_prepare.sql` | Creates `trophy_earned_v2` and the state, orphan tables | `90_abort.sql` |
| 1 | `01_triggers.sql` | Mirror triggers: every write to `trophy_earned` is copied to v2 in the same transaction | `90_abort.sql` |
| 2 | `02_backfill.sql` | Creates `trophy_earned_v2_backfill()`; run it until `finished_at` is set | `90_abort.sql` |
| 3 | `03_verify.sql` | Creates `trophy_earned_v2_verify()`; compares every title in one consistent snapshot | `90_abort.sql` |
| 4 | `04_account_index.sql` | Builds the account index online | `90_abort.sql` |
| 5 | `05_cutover.sql` | Swaps the tables (cron stopped), new count triggers, reverse mirror into `trophy_earned_old` | `06_rollback.sql`, then `01_triggers.sql` |
| 7 | `07_finalize.sql` | Drops the reverse mirror, `trophy_earned_old` and the migration helpers | restore from backup |

### Backfill

```sql
CALL trophy_earned_v2_backfill(21600, 10000);  -- run for up to 6 hours, 10,000 rows per chunk
SELECT * FROM trophy_earned_v2_state;           -- progress
UPDATE trophy_earned_v2_state SET stop_requested = 1 WHERE id = 1;  -- stop after the current trophy
```

The procedure copies one trophy at a time in `trophy.id` order and commits each chunk.
A new call resumes where the last one stopped. The session must use `REPEATABLE READ`
(the default): `INSERT ... SELECT` then takes shared locks on the copied rows, so a
concurrent write waits for the chunk and its mirror trigger applies the newer row.

Running the backfill session with `SET sql_log_bin = 0` keeps several hundred GB of row
events out of the binlog. The copied rows are then missing from point-in-time recovery
until the next full backup, so take a full backup right after the backfill.

### Verification

```sql
CALL trophy_earned_v2_verify(21600, 0);  -- check every title not yet checked
CALL trophy_earned_v2_verify(3600, 1);   -- re-check titles that did not match
SELECT * FROM trophy_earned_v2_check WHERE matches = 0 OR orphan_rows > 0 OR group_mismatch_rows > 0;
SELECT * FROM trophy_earned_v2_orphan;
```

`orphan_rows` are old rows without a `trophy` row; they cannot be migrated. A title that
mismatches with no orphans needs investigation before the cutover.

### Cutover

Every writer must be stopped between dropping the mirror triggers and deploying the new
code, including admin pages (for example `admin/delete-player.php` deletes from
`trophy_earned`). A write that lands in that window would be lost or resurrected by the swap.

1. Put the site in maintenance (Cloudflare maintenance route, or close 443 at the origin).
2. Save and empty the psn100 crontab.
3. Stop php-fpm, which drains in-flight requests, and wait until no psn100 PHP process is
   running (`pgrep -u psn100 -a php` is empty).
4. Check that no application connection is left in MySQL (`SHOW PROCESSLIST` shows only
   your own session and system threads).
5. Run `05_cutover.sql`.
6. Deploy the application code for the new schema.
7. Start php-fpm, restore the crontab, lift maintenance and watch the logs.

Rollback (`06_rollback.sql`, then `01_triggers.sql` and the previous code) needs the same
steps 1–4 first.

`trophy_earned_old` stays identical through the reverse mirror until `07_finalize.sql`, so
`06_rollback.sql` (followed by `01_triggers.sql` and the previous code) loses no scans.
