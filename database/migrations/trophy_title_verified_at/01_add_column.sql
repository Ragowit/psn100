-- When a title was last compared with Sony. The scans don't ask about it again for a day after that.
-- Run before deploying the code that uses it. MySQL has to copy the table, because it has a FULLTEXT
-- index. That takes a second or two, and nothing can be saved in the table meanwhile.

ALTER TABLE `trophy_title`
  ADD COLUMN `verified_at` datetime DEFAULT NULL,
  ALGORITHM=COPY, LOCK=SHARED;
