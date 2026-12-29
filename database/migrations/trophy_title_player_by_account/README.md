# trophy_title_player by account, without trophy_group_player

`trophy_title_player` was stored by game, while nearly every query reads one player's games. It is now
stored by player, and the few queries that read one game's players use the two secondary indexes.

Twelve rarity columns and the whole of `trophy_group_player` held numbers that follow from
`trophy_earned`. The pages that show them now count them when they are needed.

Order:

1. Upload the new code. It works with both the old and the new tables, and stops using
   `trophy_group_player` and the rarity columns. Note the time.
2. Stop the scan workers, and wait until no transaction is open and the history list is short.
   `01_rebuild.sql` only lets others read the table, but InnoDB can skip rows when purge merges pages
   during a rebuild (https://bugs.mysql.com/bug.php?id=117436).
3. Save the number of rows and a checksum:

   ```sql
   SELECT COUNT(*), BIT_XOR(CRC32(CONCAT_WS('|', np_communication_id, account_id, bronze, silver, gold,
       platinum, progress, last_updated_date, first_trophy_date, last_trophy_date)))
   FROM trophy_title_player;
   ```

4. `01_rebuild.sql`. Then compare with step 3, and start the scan workers again.
5. `02_retire_trophy_group_player.sql`.
6. After about a week: `03_finalize.sql`.

The way back, until step 6, with the site up all the time:

1. Stop the scan workers.
2. `99_rollback.sql`, and `99_rollback_groups.sql` with `@since` set to the time from step 1 above.
3. Upload the previous code, and start the scan workers again. It shows no rarity points for a
   player's games until the player has been scanned.
