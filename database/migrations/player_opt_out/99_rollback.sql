-- Take the code that uses the table offline first. This forgets who opted out: export the
-- table before running it if anyone has.

DROP TABLE IF EXISTS `player_opt_out`;
