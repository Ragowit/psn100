-- Drops what only the finished image migration read: the size and the difference hash of the
-- pictures, and two indexes.
-- Run it after uploading the code that no longer writes the columns. That code works before and
-- after this script.
ALTER TABLE `psn100_image` DROP KEY `idx_image_identity`, ALGORITHM = INPLACE, LOCK = NONE;
ALTER TABLE `psn100_image` DROP COLUMN `width`, DROP COLUMN `height`, DROP COLUMN `dhash`, ALGORITHM = INSTANT;
ALTER TABLE `psn100_image_variant` DROP KEY `idx_image_variant_filename`, ALGORITHM = INPLACE, LOCK = NONE;
