-- Схема БД monitor — как на skynet (только структура, без данных). 2026-09-30
CREATE TABLE IF NOT EXISTS `devices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `scan_id` int(11) DEFAULT NULL,
  `ip` varchar(64) NOT NULL,
  `hostname` varchar(255) DEFAULT NULL,
  `mac` varchar(64) DEFAULT NULL,
  `vendor` varchar(255) DEFAULT NULL,
  `os` varchar(255) DEFAULT NULL,
  `device_type` varchar(64) DEFAULT NULL,
  `latency_ms` float DEFAULT NULL,
  `risk_level` enum('low','medium','high') DEFAULT 'low',
  `status` varchar(32) DEFAULT 'online',
  `first_seen` timestamp NULL DEFAULT current_timestamp(),
  `last_seen` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ip` (`ip`),
  KEY `mac` (`mac`),
  KEY `scan_id` (`scan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `device_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(64) NOT NULL,
  `mac` varchar(64) DEFAULT NULL,
  `event_type` varchar(64) NOT NULL,
  `event_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`event_data`)),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ip` (`ip`),
  KEY `mac` (`mac`),
  KEY `event_type` (`event_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `device_ports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` bigint(20) unsigned NOT NULL,
  `port` int(11) NOT NULL,
  `protocol` varchar(16) DEFAULT 'tcp',
  `state` varchar(32) DEFAULT NULL,
  `service` varchar(128) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `device_id` (`device_id`),
  KEY `port` (`port`),
  CONSTRAINT `fk_ports_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `device_shares` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` bigint(20) unsigned NOT NULL,
  `share_name` varchar(255) NOT NULL,
  `share_type` varchar(64) DEFAULT NULL,
  `comment` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `device_id` (`device_id`),
  CONSTRAINT `fk_shares_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `device_warnings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` bigint(20) unsigned NOT NULL,
  `warning_text` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `device_id` (`device_id`),
  CONSTRAINT `fk_warnings_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `scans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `scan_mode` enum('fast','deep') NOT NULL,
  `subnet` varchar(64) NOT NULL,
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `duration_seconds` float DEFAULT NULL,
  `devices_total` int(11) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(128) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `login_time` datetime DEFAULT current_timestamp(),
  `logout_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `speedtests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `timestamp` datetime DEFAULT current_timestamp(),
  `server_name` varchar(255) DEFAULT NULL,
  `server_host` varchar(255) DEFAULT NULL,
  `ping_ms` decimal(8,2) DEFAULT NULL,
  `download_mbps` decimal(10,2) DEFAULT NULL,
  `upload_mbps` decimal(10,2) DEFAULT NULL,
  `jitter_ms` decimal(8,2) DEFAULT NULL,
  `packet_loss` decimal(5,2) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
