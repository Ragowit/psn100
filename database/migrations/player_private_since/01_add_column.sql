-- When a player's PSN profile was first found private, without having been public since.
-- Only meaningful while the player's status is private. Players who already are private get
-- their date at their next monthly check. Run before deploying the code that uses it.

ALTER TABLE `player`
  ADD COLUMN `private_since` datetime DEFAULT NULL,
  ALGORITHM=INSTANT;
