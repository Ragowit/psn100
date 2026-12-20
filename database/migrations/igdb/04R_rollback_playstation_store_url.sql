-- Undoes 04_playstation_store_url.sql. Deploy the code without the column first.
ALTER TABLE `igdb_game` DROP COLUMN `playstation_store_url`;
