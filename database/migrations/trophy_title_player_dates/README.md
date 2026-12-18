# trophy_title_player first/last trophy date

Stores each player's first and last earned trophy date per title in `trophy_title_player`, so the
player timeline no longer aggregates `trophy_earned` (one `trophy` lookup per earned row).

Order:

1. `01_add_columns.sql` (INSTANT, metadata only).
2. `02_backfill.sql`, then `CALL trophy_title_player_dates_backfill(<seconds>, NULL)` until
   `finished_at` is set. Note `started_at`.
3. Deploy the code. Scans now keep the columns up to date (`TrophyCalculator::recalculateTrophyTitle`,
   and `TrophyMergePlayerProgressRecalculator::recalculateTitlePlayer` for merge parents).
4. `CALL trophy_title_player_dates_backfill(<seconds>, '<started_at from step 2>')` until
   `finished_at` is set, to refresh players scanned by the old code while step 2 ran. A call that
   runs out of time returns with `finished_at` still NULL; repeat it with the same `since` to resume.
5. `03_finalize.sql`, only once the step 4 pass has `finished_at` set. It drops the resume state, and
   later scans do not repair skipped players (unchanged titles are not recalculated).

The columns are derived data: rerunning step 2 at any time recomputes them.
