-- Restore the previous code first.

ALTER TABLE `player`
  DROP COLUMN `private_since`,
  ALGORITHM=INSTANT;
