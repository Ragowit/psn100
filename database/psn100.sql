-- phpMyAdmin SQL Dump
-- version 6.0.0-dev
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Dec 13, 2026 at 11:56 PM
-- Server version: 9.7.4
-- PHP Version: 8.6.0

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;

--
-- Database: `psn100`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_login_throttle`
--
CREATE TABLE `admin_login_throttle` (
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `failure_count` smallint UNSIGNED NOT NULL DEFAULT '0',
  `locked_until` timestamp NULL DEFAULT NULL,
  `last_attempt_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admin_user`
--
CREATE TABLE `admin_user` (
  `username` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cheat_rule`
--
CREATE TABLE `cheat_rule` (
  `id` int UNSIGNED NOT NULL,
  `rule_type` enum('unobtainable','pair_timing','after_marker') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `mode` enum('review','auto') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT 'review',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `order_id` smallint UNSIGNED NOT NULL,
  `second_order_id` smallint UNSIGNED DEFAULT NULL,
  `earned_from` datetime DEFAULT NULL,
  `earned_before` datetime DEFAULT NULL,
  `absolute_difference` tinyint(1) NOT NULL DEFAULT '0',
  `min_seconds` int DEFAULT NULL,
  `max_seconds` int DEFAULT NULL,
  `min_count` smallint UNSIGNED DEFAULT NULL,
  `note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_entity`
--
CREATE TABLE `igdb_entity` (
  `type` tinyint UNSIGNED NOT NULL,
  `id` int UNSIGNED NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  CONSTRAINT `chk_igdb_entity_type` CHECK (`type` BETWEEN 1 AND 9)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_game`
--
CREATE TABLE `igdb_game` (
  `id` int UNSIGNED NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `url` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `playstation_store_url` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `first_release_date` date DEFAULT NULL,
  `igdb_updated_at` datetime NOT NULL,
  `fetched_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_game_entity`
--
CREATE TABLE `igdb_game_entity` (
  `igdb_game_id` int UNSIGNED NOT NULL,
  `relation` tinyint UNSIGNED NOT NULL,
  `entity_type` tinyint UNSIGNED NOT NULL,
  `entity_id` int UNSIGNED NOT NULL,
  `position` smallint UNSIGNED NOT NULL DEFAULT '0',
  CONSTRAINT `chk_igdb_game_entity_relation` CHECK (`relation` BETWEEN 1 AND 12)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_link`
--
CREATE TABLE `igdb_link` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `igdb_game_id` int UNSIGNED NOT NULL,
  `source` tinyint UNSIGNED NOT NULL,
  `linked_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `missing_at` datetime DEFAULT NULL,
  CONSTRAINT `chk_igdb_link_source` CHECK (`source` IN (1, 2, 3))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_match_attempt`
--
CREATE TABLE `igdb_match_attempt` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `result` tinyint UNSIGNED NOT NULL,
  `matching_games` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `attempted_at` datetime NOT NULL,
  CONSTRAINT `chk_igdb_match_attempt_result` CHECK (`result` IN (1, 2, 3, 4))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_release_date`
--
CREATE TABLE `igdb_release_date` (
  `igdb_game_id` int UNSIGNED NOT NULL,
  `platform_id` smallint UNSIGNED NOT NULL,
  `release_date` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_rejection`
--
CREATE TABLE `igdb_rejection` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `igdb_game_id` int UNSIGNED NOT NULL,
  `rejected_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_state`
--
CREATE TABLE `igdb_state` (
  `name` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `igdb_submission`
--
CREATE TABLE `igdb_submission` (
  `id` bigint UNSIGNED NOT NULL,
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `kind` tinyint UNSIGNED NOT NULL,
  `igdb_reference` varchar(210) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT '',
  `reported_igdb_id` int UNSIGNED DEFAULT NULL,
  `proposed_igdb_id` int UNSIGNED DEFAULT NULL,
  `igdb_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `igdb_url` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `igdb_platforms` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `lookup_status` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `chk_igdb_submission_kind` CHECK (`kind` IN (1, 2)),
  CONSTRAINT `chk_igdb_submission_lookup` CHECK (`lookup_status` IN (0, 1, 2, 3))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ip_rate_limit`
--
CREATE TABLE `ip_rate_limit` (
  `bucket_key` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `window_start` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `request_count` int UNSIGNED NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `log`
--
CREATE TABLE `log` (
  `id` bigint UNSIGNED NOT NULL,
  `time` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player`
--
CREATE TABLE `player` (
  `account_id` bigint UNSIGNED NOT NULL,
  `online_id` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `country` varchar(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `avatar_url` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `plus` tinyint(1) NOT NULL,
  `about_me` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `last_updated_date` datetime DEFAULT NULL,
  `bronze` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `silver` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `gold` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `platinum` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `level` smallint UNSIGNED NOT NULL DEFAULT '0',
  `progress` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `points` int UNSIGNED NOT NULL DEFAULT '0',
  `rarity_points` int UNSIGNED NOT NULL DEFAULT '0',
  `rank_last_week` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `rarity_rank_last_week` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `rank_country_last_week` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `rarity_rank_country_last_week` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `common` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `uncommon` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `rare` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `epic` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `legendary` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `status` tinyint UNSIGNED NOT NULL DEFAULT '99',
  `trophy_count_npwr` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `trophy_count_sony` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rarity_points` int UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rarity_rank_last_week` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rarity_rank_country_last_week` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_common` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_uncommon` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rare` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_epic` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_legendary` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `private_since` datetime DEFAULT NULL,
  CONSTRAINT `chk_player_status` CHECK (`status` IN (0, 1, 3, 4, 5, 99))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_cheat_finding`
--
CREATE TABLE `player_cheat_finding` (
  `account_id` bigint UNSIGNED NOT NULL,
  `rule_id` int UNSIGNED NOT NULL,
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `first_earned_date` datetime DEFAULT NULL,
  `second_earned_date` datetime DEFAULT NULL,
  `trophy_count` smallint UNSIGNED DEFAULT NULL,
  `detected_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_cheat_manual_flag`
--
CREATE TABLE `player_cheat_manual_flag` (
  `account_id` bigint UNSIGNED NOT NULL,
  `flagged_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `note` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_opt_out`
--
CREATE TABLE `player_opt_out` (
  `account_id` bigint UNSIGNED NOT NULL,
  `opted_out_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_queue`
--
CREATE TABLE `player_queue` (
  `online_id` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `request_time` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_ranking`
--
CREATE TABLE `player_ranking` (
  `account_id` bigint UNSIGNED NOT NULL,
  `ranking` mediumint UNSIGNED NOT NULL,
  `ranking_country` mediumint UNSIGNED NOT NULL,
  `rarity_ranking` mediumint UNSIGNED NOT NULL,
  `rarity_ranking_country` mediumint UNSIGNED NOT NULL,
  `in_game_rarity_ranking` mediumint UNSIGNED NOT NULL,
  `in_game_rarity_ranking_country` mediumint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_ranking_total`
--
CREATE TABLE `player_ranking_total` (
  `country` varchar(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `players` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `player_report`
--
CREATE TABLE `player_report` (
  `report_id` bigint UNSIGNED NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `explanation` varchar(256) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `psn100_avatars`
--
CREATE TABLE `psn100_avatars` (
  `avatar_id` bigint UNSIGNED NOT NULL,
  `size` varchar(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `avatar_url` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `md5_hash` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `extension` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `psn100_image`
--
CREATE TABLE `psn100_image` (
  `image_type` enum('title','group','trophy','reward') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `filename` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `width` smallint UNSIGNED NOT NULL,
  `height` smallint UNSIGNED NOT NULL,
  `dhash` char(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `encoding` enum('png','png8','webp','avif','jpeg','other') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `byte_size` int UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `psn100_image_variant`
--
CREATE TABLE `psn100_image_variant` (
  `image_type` enum('title','group','trophy','reward') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `pixel_md5` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `filename` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `psn100_change`
--
CREATE TABLE `psn100_change` (
  `id` bigint UNSIGNED NOT NULL,
  `time` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `change_type` enum('GAME_VERSION','GAME_CLONE','GAME_MERGE','GAME_UPDATE','GAME_DELISTED','GAME_OBSOLETE','GAME_DELISTED_AND_OBSOLETE','GAME_NORMAL','GAME_COPY','GAME_RESET','GAME_DELETE','GAME_RESCAN','GAME_UNOBTAINABLE','GAME_OBTAINABLE','GAME_HISTORY_SNAPSHOT') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `param_1` int NOT NULL,
  `param_2` int DEFAULT NULL,
  `extra` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `setting`
--
CREATE TABLE `setting` (
  `id` bigint UNSIGNED NOT NULL,
  `refresh_token` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `npsso` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `scanning` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `scan_start` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `scan_progress` json DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy`
--
CREATE TABLE `trophy` (
  `id` bigint UNSIGNED NOT NULL,
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `order_id` smallint UNSIGNED NOT NULL,
  `hidden` tinyint(1) NOT NULL,
  `type` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `detail` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `icon_url` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `progress_target_value` int UNSIGNED DEFAULT NULL,
  `reward_name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `reward_image_url` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  CONSTRAINT `chk_trophy_type` CHECK (`type` IN ('bronze', 'silver', 'gold', 'platinum'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_earned`
--
CREATE TABLE `trophy_earned` (
  `trophy_id` int UNSIGNED NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `earned_date` datetime DEFAULT NULL,
  `progress` int UNSIGNED DEFAULT NULL,
  `earned` tinyint NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Triggers `trophy_earned`
--
DELIMITER $$
CREATE TRIGGER `after_delete_trophy_earned` AFTER DELETE ON `trophy_earned` FOR EACH ROW BEGIN
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND OLD.earned = 1
        AND (SELECT `np_communication_id` FROM `trophy` WHERE `id` = OLD.trophy_id) LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr - 1 WHERE account_id = OLD.account_id;
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `after_insert_trophy_earned` AFTER INSERT ON `trophy_earned` FOR EACH ROW BEGIN
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND NEW.earned = 1
        AND (SELECT `np_communication_id` FROM `trophy` WHERE `id` = NEW.trophy_id) LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr + 1 WHERE account_id = NEW.account_id;
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `after_update_trophy_earned` AFTER UPDATE ON `trophy_earned` FOR EACH ROW BEGIN
    -- earned only transitions 0→1 (never 1→0); inserts handle the initial value.
    IF IFNULL(@psn100_skip_trophy_count, 0) = 0
        AND OLD.earned = 0
        AND NEW.earned = 1
        AND (SELECT `np_communication_id` FROM `trophy` WHERE `id` = NEW.trophy_id) LIKE 'NPWR%' THEN
        UPDATE player SET trophy_count_npwr = trophy_count_npwr + 1 WHERE account_id = NEW.account_id;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_group`
--
CREATE TABLE `trophy_group` (
  `id` bigint UNSIGNED NOT NULL,
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `detail` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `icon_url` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `bronze` smallint UNSIGNED NOT NULL DEFAULT '0',
  `silver` smallint UNSIGNED NOT NULL DEFAULT '0',
  `gold` smallint UNSIGNED NOT NULL DEFAULT '0',
  `platinum` smallint UNSIGNED NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_group_history`
--
CREATE TABLE `trophy_group_history` (
  `title_history_id` bigint UNSIGNED NOT NULL,
  `group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `detail` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `icon_url` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_group_player`
--
CREATE TABLE `trophy_group_player` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `bronze` smallint UNSIGNED NOT NULL,
  `silver` smallint UNSIGNED NOT NULL,
  `gold` smallint UNSIGNED NOT NULL,
  `platinum` smallint UNSIGNED NOT NULL,
  `progress` tinyint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_history`
--
CREATE TABLE `trophy_history` (
  `title_history_id` bigint UNSIGNED NOT NULL,
  `group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `order_id` smallint UNSIGNED NOT NULL,
  `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `detail` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `icon_url` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `progress_target_value` int UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_merge`
--
CREATE TABLE `trophy_merge` (
  `child_np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `child_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `child_order_id` smallint UNSIGNED NOT NULL,
  `parent_np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `parent_group_id` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `parent_order_id` smallint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_meta`
--
CREATE TABLE `trophy_meta` (
  `trophy_id` bigint UNSIGNED NOT NULL,
  `rarity_percent` decimal(5,2) UNSIGNED NOT NULL DEFAULT '0.00',
  `rarity_point` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `status` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `owners` int UNSIGNED NOT NULL DEFAULT '0',
  `rarity_name` enum('LEGENDARY','EPIC','RARE','UNCOMMON','COMMON','NONE') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `in_game_rarity_percent` decimal(5,2) UNSIGNED NOT NULL DEFAULT '0.00',
  `in_game_rarity_point` mediumint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rarity_name` enum('LEGENDARY','EPIC','RARE','UNCOMMON','COMMON','NONE') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT 'NONE',
  CONSTRAINT `chk_tm_status` CHECK (`status` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_title`
--
CREATE TABLE `trophy_title` (
  `id` bigint UNSIGNED NOT NULL,
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `detail` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `icon_url` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `platform` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `bronze` smallint UNSIGNED NOT NULL DEFAULT '0',
  `silver` smallint UNSIGNED NOT NULL DEFAULT '0',
  `gold` smallint UNSIGNED NOT NULL DEFAULT '0',
  `platinum` smallint UNSIGNED NOT NULL DEFAULT '0',
  `set_version` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_title_history`
--
CREATE TABLE `trophy_title_history` (
  `id` bigint UNSIGNED NOT NULL,
  `trophy_title_id` bigint UNSIGNED NOT NULL,
  `detail` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `icon_url` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `set_version` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  `discovered_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_title_meta`
--
CREATE TABLE `trophy_title_meta` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `owners` int UNSIGNED NOT NULL DEFAULT '0',
  `difficulty` decimal(5,2) UNSIGNED NOT NULL DEFAULT '0.00',
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `status` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `recent_players` int UNSIGNED NOT NULL DEFAULT '0',
  `owners_completed` int UNSIGNED NOT NULL DEFAULT '0',
  `psnprofiles_id` int UNSIGNED DEFAULT NULL,
  `parent_np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `region` varchar(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `obsolete_ids` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `obsolete_ids_json` json GENERATED ALWAYS AS (cast(concat(_utf8mb4'[',`obsolete_ids`,_utf8mb4']') as json)) STORED,
  `rarity_points` int UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rarity_points` int UNSIGNED NOT NULL DEFAULT '0',
  CONSTRAINT `chk_ttm_status` CHECK (`status` IN (0, 1, 2, 3, 4))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trophy_title_player`
--
CREATE TABLE `trophy_title_player` (
  `np_communication_id` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `bronze` smallint UNSIGNED NOT NULL,
  `silver` smallint UNSIGNED NOT NULL,
  `gold` smallint UNSIGNED NOT NULL,
  `platinum` smallint UNSIGNED NOT NULL,
  `progress` tinyint UNSIGNED NOT NULL,
  `last_updated_date` datetime NOT NULL,
  `rarity_points` int UNSIGNED NOT NULL DEFAULT '0',
  `common` smallint UNSIGNED NOT NULL DEFAULT '0',
  `uncommon` smallint UNSIGNED NOT NULL DEFAULT '0',
  `rare` smallint UNSIGNED NOT NULL DEFAULT '0',
  `epic` smallint UNSIGNED NOT NULL DEFAULT '0',
  `legendary` smallint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rarity_points` int UNSIGNED NOT NULL DEFAULT '0',
  `in_game_common` smallint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_uncommon` smallint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_rare` smallint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_epic` smallint UNSIGNED NOT NULL DEFAULT '0',
  `in_game_legendary` smallint UNSIGNED NOT NULL DEFAULT '0',
  `first_trophy_date` datetime DEFAULT NULL,
  `last_trophy_date` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_login_throttle`
--
ALTER TABLE `admin_login_throttle`
  ADD PRIMARY KEY (`ip_address`);

--
-- Indexes for table `admin_user`
--
ALTER TABLE `admin_user`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `cheat_rule`
--
ALTER TABLE `cheat_rule`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cheat_rule_active` (`is_active`,`np_communication_id`);

--
-- Indexes for table `igdb_entity`
--
ALTER TABLE `igdb_entity`
  ADD PRIMARY KEY (`type`,`id`);

--
-- Indexes for table `igdb_game`
--
ALTER TABLE `igdb_game`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `igdb_game_entity`
--
ALTER TABLE `igdb_game_entity`
  ADD PRIMARY KEY (`igdb_game_id`,`relation`,`entity_id`),
  ADD KEY `idx_igdb_game_entity_entity` (`entity_type`,`entity_id`);

--
-- Indexes for table `igdb_link`
--
ALTER TABLE `igdb_link`
  ADD PRIMARY KEY (`np_communication_id`),
  ADD KEY `idx_igdb_link_game` (`igdb_game_id`);

--
-- Indexes for table `igdb_match_attempt`
--
ALTER TABLE `igdb_match_attempt`
  ADD PRIMARY KEY (`np_communication_id`),
  ADD KEY `idx_igdb_match_attempt_attempted` (`attempted_at`);

--
-- Indexes for table `igdb_release_date`
--
ALTER TABLE `igdb_release_date`
  ADD PRIMARY KEY (`igdb_game_id`,`platform_id`);

--
-- Indexes for table `igdb_rejection`
--
ALTER TABLE `igdb_rejection`
  ADD PRIMARY KEY (`np_communication_id`,`igdb_game_id`);

--
-- Indexes for table `igdb_state`
--
ALTER TABLE `igdb_state`
  ADD PRIMARY KEY (`name`);

--
-- Indexes for table `igdb_submission`
--
ALTER TABLE `igdb_submission`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_igdb_submission_np_ip` (`np_communication_id`,`ip_address`),
  ADD KEY `idx_igdb_submission_lookup` (`lookup_status`,`id`);

--
-- Indexes for table `ip_rate_limit`
--
ALTER TABLE `ip_rate_limit`
  ADD PRIMARY KEY (`bucket_key`);

--
-- Indexes for table `log`
--
ALTER TABLE `log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_log_time` (`time` DESC);

--
-- Indexes for table `player`
--
ALTER TABLE `player`
  ADD PRIMARY KEY (`account_id`),
  ADD UNIQUE KEY `u_online_id` (`online_id`),
  ADD KEY `idx_avatar_url` (`avatar_url`),
  ADD KEY `idx_last_updated_date` (`last_updated_date`),
  ADD KEY `player_idx_status_last_date_online_id` (`status`,`last_updated_date`,`online_id`),
  ADD KEY `idx_player_ranking` (`status`,`points` DESC,`platinum` DESC,`gold` DESC,`silver` DESC),
  ADD KEY `player_idx_status_rank_last_week` (`status`,`rank_last_week`),
  ADD KEY `idx_player_status_avatar_account` (`status`,`avatar_url`,`account_id`),
  ADD KEY `idx_player_status_country_account` (`status`,`country`,`account_id`);

--
-- Indexes for table `player_cheat_finding`
--
ALTER TABLE `player_cheat_finding`
  ADD PRIMARY KEY (`account_id`,`rule_id`),
  ADD KEY `idx_player_cheat_finding_rule` (`rule_id`);

--
-- Indexes for table `player_cheat_manual_flag`
--
ALTER TABLE `player_cheat_manual_flag`
  ADD PRIMARY KEY (`account_id`);

--
-- Indexes for table `player_opt_out`
--
ALTER TABLE `player_opt_out`
  ADD PRIMARY KEY (`account_id`);

--
-- Indexes for table `player_queue`
--
ALTER TABLE `player_queue`
  ADD UNIQUE KEY `u_online_id` (`online_id`),
  ADD KEY `idx_time_oid` (`request_time`,`online_id`),
  ADD KEY `idx_ip_address` (`ip_address`);

--
-- Indexes for table `player_ranking`
--
ALTER TABLE `player_ranking`
  ADD PRIMARY KEY (`account_id`),
  ADD KEY `idx_pr_ranking_account` (`ranking`,`account_id`),
  ADD KEY `idx_pr_rarity_ranking_account` (`rarity_ranking`,`account_id`),
  ADD KEY `idx_pr_in_game_rarity_ranking_account` (`in_game_rarity_ranking`,`account_id`);

--
-- Indexes for table `player_ranking_total`
--
ALTER TABLE `player_ranking_total`
  ADD PRIMARY KEY (`country`);

--
-- Indexes for table `player_report`
--
ALTER TABLE `player_report`
  ADD PRIMARY KEY (`report_id`),
  ADD UNIQUE KEY `account_id` (`account_id`,`ip_address`);

--
-- Indexes for table `psn100_avatars`
--
ALTER TABLE `psn100_avatars`
  ADD PRIMARY KEY (`avatar_id`),
  ADD KEY `idx_avatar_url` (`avatar_url`(760)),
  ADD KEY `md5_hash` (`md5_hash`);

--
-- Indexes for table `psn100_image`
--
ALTER TABLE `psn100_image`
  ADD PRIMARY KEY (`image_type`,`filename`),
  ADD KEY `idx_image_identity` (`image_type`,`width`,`height`,`dhash`);

--
-- Indexes for table `psn100_image_variant`
--
ALTER TABLE `psn100_image_variant`
  ADD PRIMARY KEY (`image_type`,`pixel_md5`),
  ADD KEY `idx_image_variant_filename` (`image_type`,`filename`);

--
-- Indexes for table `psn100_change`
--
ALTER TABLE `psn100_change`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_change_type_time` (`change_type`,`time` DESC);

--
-- Indexes for table `setting`
--
ALTER TABLE `setting`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `scanning` (`scanning`);

--
-- Indexes for table `trophy`
--
ALTER TABLE `trophy`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_npcid_oid` (`np_communication_id`,`order_id`) USING BTREE,
  ADD KEY `idx_npcid_gid_oid` (`np_communication_id`,`group_id`,`order_id`,`type`,`id`) USING BTREE;

--
-- Indexes for table `trophy_earned`
--
ALTER TABLE `trophy_earned`
  ADD PRIMARY KEY (`trophy_id`,`account_id`),
  ADD KEY `idx_te_trophy_earned_date` (`trophy_id`,`earned`,`earned_date`),
  ADD KEY `idx_te_account_trophy` (`account_id`,`trophy_id`,`earned`,`earned_date`);

--
-- Indexes for table `trophy_group`
--
ALTER TABLE `trophy_group`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_npcid_gid` (`np_communication_id`,`group_id`);

--
-- Indexes for table `trophy_group_history`
--
ALTER TABLE `trophy_group_history`
  ADD PRIMARY KEY (`title_history_id`,`group_id`),
  ADD KEY `idx_trophy_group_history_group` (`group_id`);

--
-- Indexes for table `trophy_group_player`
--
ALTER TABLE `trophy_group_player`
  ADD PRIMARY KEY (`np_communication_id`,`group_id`,`account_id`) USING BTREE,
  ADD KEY `idx_tgp_account_np` (`account_id`,`np_communication_id`);

--
-- Indexes for table `trophy_history`
--
ALTER TABLE `trophy_history`
  ADD PRIMARY KEY (`title_history_id`,`group_id`,`order_id`);

--
-- Indexes for table `trophy_merge`
--
ALTER TABLE `trophy_merge`
  ADD PRIMARY KEY (`child_np_communication_id`,`child_group_id`,`child_order_id`,`parent_np_communication_id`,`parent_group_id`,`parent_order_id`) USING BTREE,
  ADD UNIQUE KEY `u_child_trophy` (`child_np_communication_id`,`child_group_id`,`child_order_id`),
  ADD KEY `idx_tm_parent` (`parent_np_communication_id`,`parent_group_id`,`child_np_communication_id`,`child_group_id`);

--
-- Indexes for table `trophy_meta`
--
ALTER TABLE `trophy_meta`
  ADD PRIMARY KEY (`trophy_id`),
  ADD KEY `idx_tm_status_rarity` (`status`,`rarity_percent`),
  ADD KEY `idx_tm_status_igrp` (`status`,`in_game_rarity_percent`);

--
-- Indexes for table `trophy_title`
--
ALTER TABLE `trophy_title`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_np_communication_id` (`np_communication_id`),
  ADD KEY `idx_trophy_title_name` (`name`(191));
ALTER TABLE `trophy_title` ADD FULLTEXT KEY `idx_name` (`name`);

--
-- Indexes for table `trophy_title_history`
--
ALTER TABLE `trophy_title_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_trophy_title_history_title` (`trophy_title_id`),
  ADD KEY `idx_trophy_title_history_discovered_at` (`discovered_at`);

--
-- Indexes for table `trophy_title_meta`
--
ALTER TABLE `trophy_title_meta`
  ADD PRIMARY KEY (`np_communication_id`),
  ADD KEY `idx_ttm_parent_np_communication_id` (`parent_np_communication_id`),
  ADD KEY `idx_ttm_psnprofiles_id` (`psnprofiles_id`),
  ADD KEY `idx_ttm_status_recent_players` (`status`,`recent_players` DESC),
  ADD KEY `idx_ttm_status_difficulty_owners` (`status`,`difficulty` DESC,`owners` DESC),
  ADD KEY `idx_ttm_status_owners` (`status`,`owners` DESC),
  ADD KEY `idx_ttm_status_rarity_owners` (`status`,`rarity_points` DESC,`owners` DESC),
  ADD KEY `idx_ttm_status_igrp_owners` (`status`,`in_game_rarity_points` DESC,`owners` DESC),
  ADD KEY `idx_ttm_obsolete_ids` ((cast(`obsolete_ids_json` as unsigned array)));

--
-- Indexes for table `trophy_title_player`
--
ALTER TABLE `trophy_title_player`
  ADD PRIMARY KEY (`np_communication_id`,`account_id`) USING BTREE,
  ADD KEY `idx_npcid_lupdate` (`np_communication_id`,`last_updated_date`),
  ADD KEY `idx_ttp_account_id_progress_updated` (`account_id`,`progress`,`last_updated_date`),
  ADD KEY `idx_ttp_leaderboard` (`np_communication_id`,`progress` DESC,`platinum` DESC,`gold` DESC,`silver` DESC,`bronze` DESC,`last_updated_date`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `cheat_rule`
--
ALTER TABLE `cheat_rule`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `igdb_submission`
--
ALTER TABLE `igdb_submission`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `log`
--
ALTER TABLE `log`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `player_report`
--
ALTER TABLE `player_report`
  MODIFY `report_id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `psn100_avatars`
--
ALTER TABLE `psn100_avatars`
  MODIFY `avatar_id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `psn100_change`
--
ALTER TABLE `psn100_change`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `setting`
--
ALTER TABLE `setting`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `trophy`
--
ALTER TABLE `trophy`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `trophy_group`
--
ALTER TABLE `trophy_group`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `trophy_title`
--
ALTER TABLE `trophy_title`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `trophy_title_history`
--
ALTER TABLE `trophy_title_history`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `igdb_game_entity`
--
ALTER TABLE `igdb_game_entity`
  ADD CONSTRAINT `fk_igdb_game_entity_game` FOREIGN KEY (`igdb_game_id`) REFERENCES `igdb_game` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `igdb_link`
--
ALTER TABLE `igdb_link`
  ADD CONSTRAINT `fk_igdb_link_np` FOREIGN KEY (`np_communication_id`) REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE;

--
-- Constraints for table `igdb_match_attempt`
--
ALTER TABLE `igdb_match_attempt`
  ADD CONSTRAINT `fk_igdb_match_attempt_np` FOREIGN KEY (`np_communication_id`) REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE;

--
-- Constraints for table `igdb_rejection`
--
ALTER TABLE `igdb_rejection`
  ADD CONSTRAINT `fk_igdb_rejection_np` FOREIGN KEY (`np_communication_id`) REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE;

--
-- Constraints for table `igdb_release_date`
--
ALTER TABLE `igdb_release_date`
  ADD CONSTRAINT `fk_igdb_release_date_game` FOREIGN KEY (`igdb_game_id`) REFERENCES `igdb_game` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `igdb_submission`
--
ALTER TABLE `igdb_submission`
  ADD CONSTRAINT `fk_igdb_submission_np` FOREIGN KEY (`np_communication_id`) REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE;

--
-- Constraints for table `player_cheat_finding`
--
ALTER TABLE `player_cheat_finding`
  ADD CONSTRAINT `fk_player_cheat_finding_rule` FOREIGN KEY (`rule_id`) REFERENCES `cheat_rule` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `trophy_group_history`
--
ALTER TABLE `trophy_group_history`
  ADD CONSTRAINT `trophy_group_history_title_history_fk` FOREIGN KEY (`title_history_id`) REFERENCES `trophy_title_history` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `trophy_history`
--
ALTER TABLE `trophy_history`
  ADD CONSTRAINT `trophy_history_title_history_fk` FOREIGN KEY (`title_history_id`) REFERENCES `trophy_title_history` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `trophy_meta`
--
ALTER TABLE `trophy_meta`
  ADD CONSTRAINT `fk_trophy_meta_trophy` FOREIGN KEY (`trophy_id`) REFERENCES `trophy` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `trophy_title_history`
--
ALTER TABLE `trophy_title_history`
  ADD CONSTRAINT `trophy_title_history_title_fk` FOREIGN KEY (`trophy_title_id`) REFERENCES `trophy_title` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `trophy_title_meta`
--
ALTER TABLE `trophy_title_meta`
  ADD CONSTRAINT `fk_trophy_title_meta_np` FOREIGN KEY (`np_communication_id`) REFERENCES `trophy_title` (`np_communication_id`) ON DELETE CASCADE;
COMMIT;
