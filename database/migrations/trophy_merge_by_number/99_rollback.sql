-- Run before restoring the previous code, and don't merge anything in between. If 02_drop_groups.sql has been run,
-- begin with this:
--
-- ALTER TABLE `trophy_merge`
--   ADD COLUMN `child_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT ''
--     AFTER `child_np_communication_id`,
--   ADD COLUMN `parent_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT ''
--     AFTER `parent_np_communication_id`;

UPDATE `trophy_merge` tm
JOIN `trophy` child
  ON child.`np_communication_id` = tm.`child_np_communication_id` AND child.`order_id` = tm.`child_order_id`
JOIN `trophy` parent
  ON parent.`np_communication_id` = tm.`parent_np_communication_id` AND parent.`order_id` = tm.`parent_order_id`
SET tm.`child_group_id` = child.`group_id`, tm.`parent_group_id` = parent.`group_id`;

ALTER TABLE `trophy_merge`
  MODIFY `child_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  MODIFY `parent_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (`child_np_communication_id`,`child_group_id`,`child_order_id`,`parent_np_communication_id`,`parent_group_id`,`parent_order_id`) USING BTREE,
  ADD UNIQUE KEY `u_child_trophy` (`child_np_communication_id`,`child_group_id`,`child_order_id`),
  DROP KEY `idx_tm_parent`,
  ADD KEY `idx_tm_parent` (`parent_np_communication_id`,`parent_group_id`,`child_np_communication_id`,`child_group_id`),
  ALGORITHM=COPY, LOCK=SHARED;
