-- A trophy is known by its game and its number. Which group it is in can change, so trophy_merge will do without the
-- groups. Run before deploying the code that doesn't save them. The previous code works with these keys too.
-- Nothing can be merged for the seconds that this takes, but the table can be read. It is copied, because InnoDB can
-- skip rows when it rebuilds a table in place (MySQL bug 117436).

ALTER TABLE `trophy_merge`
  MODIFY `child_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT '',
  MODIFY `parent_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT '',
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (`child_np_communication_id`,`child_order_id`),
  DROP KEY `u_child_trophy`,
  DROP KEY `idx_tm_parent`,
  ADD KEY `idx_tm_parent` (`parent_np_communication_id`,`parent_order_id`),
  ALGORITHM=COPY, LOCK=SHARED;
