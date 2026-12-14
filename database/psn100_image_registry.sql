-- Image registry for PSN artwork (title/group/trophy/reward).
-- Safe to run more than once. Run before deploying the code that uses it.

CREATE TABLE IF NOT EXISTS `psn100_image` (
  `image_type` enum('title','group','trophy','reward') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `filename` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `width` smallint UNSIGNED NOT NULL,
  `height` smallint UNSIGNED NOT NULL,
  `dhash` char(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `encoding` enum('png','png8','webp','avif','jpeg','other') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `byte_size` int UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`image_type`,`filename`),
  KEY `idx_image_identity` (`image_type`,`width`,`height`,`dhash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `psn100_image_variant` (
  `image_type` enum('title','group','trophy','reward') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `pixel_md5` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `filename` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`image_type`,`pixel_md5`),
  KEY `idx_image_variant_filename` (`image_type`,`filename`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
