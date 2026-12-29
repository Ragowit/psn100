-- Nothing reads or writes the table any more. The new name proves it, and makes the way back quick.

SET SESSION lock_wait_timeout = 15;

RENAME TABLE `trophy_group_player` TO `trophy_group_player_old`;
