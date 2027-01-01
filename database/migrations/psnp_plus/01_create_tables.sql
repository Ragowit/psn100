-- The Unobtainable Trophies Master List of PSNP+, which has been a file on the server, and the games on it that the
-- admin has hidden because we don't have them. Safe to run more than once. Run before deploying the code that uses
-- the tables, and press "Refresh PSNP+ list" on the admin page afterwards.

CREATE TABLE IF NOT EXISTS `psnp_plus_game` (
  `psnprofiles_id` int UNSIGNED NOT NULL,
  `trophies` json NOT NULL,
  `note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `saved_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`psnprofiles_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `psnp_plus_hidden_game` (
  `psnprofiles_id` int UNSIGNED NOT NULL,
  PRIMARY KEY (`psnprofiles_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- The games that were never released, which the previous code had a list of.
INSERT INTO `psnp_plus_hidden_game` (`psnprofiles_id`) VALUES
  (2409), (2410), (2414), (2552), (4234), (4236), (4237), (4240), (4241), (5012), (5318), (5925), (6420), (7082),
  (7272), (8352), (8644), (8672), (10225), (10314), (10519), (10601), (10834), (11153), (13787), (13788), (14299),
  (16636), (16827), (16907), (16935), (17071), (17166), (17244), (17359), (17420), (17575), (17745), (18171),
  (18552), (18895), (19215), (19384), (19652), (20031), (21204), (21794), (25746), (25749), (26964), (27034),
  (27039), (27040), (27294), (27804), (27979), (28410), (29376), (29729), (29730), (30829), (32645), (33091),
  (33992), (35758), (40301)
  ON DUPLICATE KEY UPDATE `psnprofiles_id` = `psnp_plus_hidden_game`.`psnprofiles_id`;
