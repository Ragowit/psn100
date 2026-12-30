-- Restore the previous code first.

ALTER TABLE `trophy_title`
  DROP COLUMN `verified_at`,
  ALGORITHM=COPY, LOCK=SHARED;
