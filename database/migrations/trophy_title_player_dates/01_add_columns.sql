-- trophy_title_player first/last trophy date, step 1: add the columns (metadata only).
--
-- Run before deploying the code that writes them. NULL until the backfill (step 2) or the
-- player's next scan fills them.

ALTER TABLE `trophy_title_player`
    ADD COLUMN `first_trophy_date` datetime DEFAULT NULL,
    ADD COLUMN `last_trophy_date` datetime DEFAULT NULL,
    ALGORITHM = INSTANT;
