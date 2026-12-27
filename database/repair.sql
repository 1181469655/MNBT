-- MNBT 数据库修复脚本
-- 使用 CREATE TABLE IF NOT EXISTS 补齐缺失的表，不覆盖已有数据

CREATE TABLE IF NOT EXISTS `MN_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `czuser` varchar(250) NOT NULL,
  `date` varchar(250) NOT NULL,
  `lx` varchar(250) NOT NULL,
  `lr` varchar(50) NOT NULL,
  `ip` text NOT NULL,
  `qk` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_bt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `btip` varchar(250) NOT NULL,
  `btdk` varchar(250) NOT NULL,
  `btmy` varchar(250) NOT NULL,
  `date` varchar(50) NOT NULL,
  `ktmy` text NOT NULL,
  `qmk` text NOT NULL,
  `btdh` varchar(250) NOT NULL,
  `btos` INT(10) NOT NULL DEFAULT '1',
  `als` varchar(200) NOT NULL,
  `ftpdz` varchar(50) NOT NULL,
  `ptl` varchar(50) NOT NULL,
  `qk` varchar(50) NOT NULL,
  `mrbts_php` varchar(10) NOT NULL DEFAULT '',
  `wwwroot` varchar(250) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_zj` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ssbt` varchar(250) NOT NULL,
  `user` varchar(250) NOT NULL,
  `pass` varchar(500) NOT NULL,
  `sqluser` text NOT NULL,
  `sqlpass` text NOT NULL,
  `sqldz` varchar(50) NOT NULL,
  `data` varchar(50) NOT NULL,
  `datae` varchar(50) NOT NULL,
  `qk` varchar(50) NOT NULL,
  `btid` varchar(50) NOT NULL,
  `ftpid` varchar(50) NOT NULL,
  `ymbds` varchar(50) NOT NULL,
  `hxa` varchar(50) NOT NULL,
  `hxb` varchar(50) NOT NULL,
  `hxc` varchar(50) NOT NULL,
  `hxd` varchar(50) NOT NULL,
  `llmax` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_bs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(250) NOT NULL,
  `jc` varchar(250) NOT NULL,
  `src` text NOT NULL,
  `date` text NOT NULL,
  `cxwz` text NOT NULL,
  `sxpz` varchar(500) NOT NULL,
  `tj` text NOT NULL,
  `jg` varchar(50) NOT NULL,
  `inp` text NOT NULL,
  `pz` text NOT NULL,
  `alet` text NOT NULL,
  `qk` varchar(50) NOT NULL,
  `hxa` varchar(50) NOT NULL,
  `hxb` varchar(50) NOT NULL,
  `hxc` varchar(50) NOT NULL,
  `hxd` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_dd` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cs` varchar(1000) NOT NULL,
  `date` varchar(250) NOT NULL,
  `zffs` varchar(250) NOT NULL,
  `je` varchar(250) NOT NULL,
  `ddh` varchar(250) NOT NULL,
  `lx` varchar(250) NOT NULL,
  `qk` varchar(50) NOT NULL,
  `ip` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_monitor_task` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user` varchar(250) NOT NULL,
  `name` varchar(250) NOT NULL,
  `task_type` varchar(30) NOT NULL DEFAULT 'url',
  `url` varchar(1000) NOT NULL,
  `resource_type` varchar(30) NOT NULL DEFAULT '',
  `resource_threshold` int(11) NOT NULL DEFAULT 80,
  `method` varchar(10) NOT NULL DEFAULT 'GET',
  `interval_seconds` int(11) NOT NULL DEFAULT 60,
  `timeout_seconds` int(11) NOT NULL DEFAULT 10,
  `status_rule` varchar(30) NOT NULL DEFAULT 'eq',
  `status_value` varchar(100) NOT NULL DEFAULT '200',
  `content_rule` varchar(30) NOT NULL DEFAULT 'none',
  `content_value` text,
  `fail_threshold` int(11) NOT NULL DEFAULT 1,
  `notify_email` varchar(10) NOT NULL DEFAULT 'true',
  `enabled` varchar(10) NOT NULL DEFAULT 'true',
  `last_run` varchar(50) DEFAULT NULL,
  `next_run` varchar(50) DEFAULT NULL,
  `last_status` varchar(20) DEFAULT NULL,
  `last_code` int(11) DEFAULT NULL,
  `last_error` text,
  `fail_count` int(11) NOT NULL DEFAULT 0,
  `created_at` varchar(50) NOT NULL,
  `updated_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user`),
  KEY `idx_next_run` (`enabled`,`next_run`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_monitor_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL,
  `user` varchar(250) NOT NULL,
  `url` varchar(1000) NOT NULL,
  `http_code` int(11) DEFAULT NULL,
  `response_time` int(11) DEFAULT NULL,
  `check_status` varchar(20) NOT NULL,
  `error_message` text,
  `response_excerpt` text,
  `notified` varchar(10) NOT NULL DEFAULT 'false',
  `created_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_task` (`task_id`),
  KEY `idx_user` (`user`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_notice_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user` varchar(250) NOT NULL,
  `type` varchar(50) NOT NULL,
  `title` varchar(250) NOT NULL,
  `content` text NOT NULL,
  `level` varchar(20) NOT NULL DEFAULT 'info',
  `is_read` varchar(10) NOT NULL DEFAULT 'false',
  `created_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_read` (`user`,`is_read`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_node` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bt_id` int(11) NOT NULL DEFAULT 0,
  `node_id` varchar(64) NOT NULL,
  `node_name` varchar(100) NOT NULL DEFAULT '',
  `node_secret` varchar(128) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'offline',
  `enabled` varchar(10) NOT NULL DEFAULT 'true',
  `ip` varchar(64) NOT NULL DEFAULT '',
  `version` varchar(30) NOT NULL DEFAULT '',
  `capabilities` text,
  `last_heartbeat` varchar(50) DEFAULT NULL,
  `created_at` varchar(50) NOT NULL,
  `updated_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_node_id` (`node_id`),
  KEY `idx_bt_id` (`bt_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_node_task` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` varchar(64) NOT NULL,
  `node_id` varchar(64) NOT NULL,
  `action` varchar(50) NOT NULL,
  `payload` mediumtext,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `result` mediumtext,
  `error` text,
  `created_at` varchar(50) NOT NULL,
  `pulled_at` varchar(50) DEFAULT NULL,
  `finished_at` varchar(50) DEFAULT NULL,
  `updated_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_task_id` (`task_id`),
  KEY `idx_node_status` (`node_id`,`status`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_node_nonce` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `node_id` varchar(64) NOT NULL,
  `nonce` varchar(80) NOT NULL,
  `created_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_node_nonce` (`node_id`,`nonce`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- 主机安全（v1.91）：域名维度违禁词检查
CREATE TABLE IF NOT EXISTS `MN_hostsec_word` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `word_raw` varchar(250) NOT NULL,
  `word_norm` varchar(250) NOT NULL,
  `category` varchar(64) NOT NULL DEFAULT '',
  `level` tinyint(1) NOT NULL DEFAULT 1,
  `source` varchar(32) NOT NULL DEFAULT 'custom',
  `source_ref` varchar(255) NOT NULL DEFAULT '',
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_word_norm` (`word_norm`),
  KEY `idx_level` (`level`),
  KEY `idx_category` (`category`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_hostsec_policy` (
  `level` tinyint(1) NOT NULL,
  `actions` varchar(500) NOT NULL DEFAULT '["record","flag"]',
  `dry_run` tinyint(1) NOT NULL DEFAULT 1,
  `cooldown_minutes` int(11) NOT NULL DEFAULT 60,
  `max_auto_per_run` int(11) NOT NULL DEFAULT 1,
  `notify_targets` varchar(500) NOT NULL DEFAULT '',
  `updated_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`level`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_hostsec_check` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` varchar(64) NOT NULL,
  `domain` varchar(250) NOT NULL DEFAULT '',
  `node_id` varchar(64) NOT NULL DEFAULT '',
  `site_dir` varchar(500) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'success',
  `max_level` tinyint(1) NOT NULL DEFAULT 0,
  `scanned_files` int(11) NOT NULL DEFAULT 0,
  `scanned_rows` int(11) NOT NULL DEFAULT 0,
  `matches_count` int(11) NOT NULL DEFAULT 0,
  `action_summary` text,
  `summary` mediumtext,
  `created_at` varchar(50) NOT NULL DEFAULT '',
  `updated_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_task` (`task_id`),
  KEY `idx_domain` (`domain`),
  KEY `idx_created` (`created_at`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_hostsec_match` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` varchar(64) NOT NULL,
  `domain` varchar(250) NOT NULL DEFAULT '',
  `target` varchar(1000) NOT NULL DEFAULT '',
  `line_no` int(11) NOT NULL DEFAULT 0,
  `category` varchar(64) NOT NULL DEFAULT '',
  `level` tinyint(1) NOT NULL DEFAULT 1,
  `keyword` varchar(250) NOT NULL DEFAULT '',
  `excerpt` text,
  `action` varchar(40) NOT NULL DEFAULT '',
  `action_status` varchar(20) NOT NULL DEFAULT '',
  `review_status` varchar(20) NOT NULL DEFAULT 'pending',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_task` (`task_id`),
  KEY `idx_domain` (`domain`),
  KEY `idx_level` (`level`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_hostsec_action_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` varchar(64) NOT NULL DEFAULT '',
  `domain` varchar(250) NOT NULL DEFAULT '',
  `match_id` int(11) NOT NULL DEFAULT 0,
  `level` tinyint(1) NOT NULL DEFAULT 0,
  `action` varchar(40) NOT NULL DEFAULT '',
  `target` varchar(500) NOT NULL DEFAULT '',
  `before_status` varchar(50) NOT NULL DEFAULT '',
  `after_status` varchar(50) NOT NULL DEFAULT '',
  `dry_run` tinyint(1) NOT NULL DEFAULT 1,
  `operator` varchar(64) NOT NULL DEFAULT 'system',
  `reason` varchar(500) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT 'success',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_domain` (`domain`),
  KEY `idx_task` (`task_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_hostsec_whitelist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domain` varchar(250) NOT NULL DEFAULT '',
  `path_pattern` varchar(500) NOT NULL DEFAULT '',
  `note` varchar(255) NOT NULL DEFAULT '',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_domain_path` (`domain`,`path_pattern`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_plugin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(64) NOT NULL,
  `name` varchar(120) NOT NULL DEFAULT '',
  `version` varchar(32) NOT NULL DEFAULT '',
  `enabled` varchar(10) NOT NULL DEFAULT 'false',
  `config_json` mediumtext,
  `installed_at` varchar(50) NOT NULL DEFAULT '',
  `updated_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_plugin_option` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plugin_slug` varchar(64) NOT NULL,
  `k` varchar(120) NOT NULL,
  `v` mediumtext,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_plugin_k` (`plugin_slug`,`k`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- ======================== Docker 集成（V1.83）========================
-- MN_docker_node / MN_docker_user / MN_docker_plan / MN_docker_order
-- 与 update/update_v183_docker.sql 保持一致，仅在表不存在时创建
CREATE TABLE IF NOT EXISTS `MN_docker_node` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(64) NOT NULL,
  `btip` varchar(128) NOT NULL,
  `btdk` varchar(10) NOT NULL DEFAULT '8888',
  `ptl` varchar(10) NOT NULL DEFAULT 'false',
  `btmy` varchar(255) NOT NULL,
  `ktmy` varchar(255) NOT NULL,
  `qmk` varchar(255) NOT NULL DEFAULT '',
  `qk` varchar(10) NOT NULL DEFAULT 'true',
  `date` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_docker_user` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(64) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(128) DEFAULT NULL,
  `ssbt` int(11) NOT NULL DEFAULT '0',
  `data` varchar(50) NOT NULL,
  `datae` varchar(50) NOT NULL,
  `qk` varchar(20) NOT NULL DEFAULT 'active',
  `plan_id` int(11) DEFAULT NULL,
  `container_id` varchar(64) DEFAULT NULL,
  `service_name` varchar(64) DEFAULT NULL,
  `app_name` varchar(64) DEFAULT NULL,
  `container_spec` text,
  `container_status` varchar(20) DEFAULT 'none',
  `disk_usage` bigint(20) NOT NULL DEFAULT '0',
  `disk_usage_at` varchar(50) DEFAULT NULL,
  `expired_at` varchar(50) DEFAULT NULL,
  `prune_due` varchar(50) DEFAULT NULL,
  `extra` text,
  `created_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_ssbt` (`ssbt`),
  KEY `idx_qk` (`qk`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_docker_plan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(64) NOT NULL,
  `jc` text,
  `cpu_max` varchar(20) NOT NULL DEFAULT '1',
  `mem_max` varchar(20) NOT NULL DEFAULT '512',
  `disk_max` varchar(20) NOT NULL DEFAULT '0',
  `proxy_max` varchar(20) NOT NULL DEFAULT '0',
  `jg` varchar(50) NOT NULL,
  `qk` varchar(10) NOT NULL DEFAULT 'true',
  `date` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_docker_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(64) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `rmb` varchar(50) NOT NULL,
  `qk` varchar(10) NOT NULL DEFAULT 'false',
  `date` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- V1.85 迁移链版本游标表（在线更新据此判断已应用版本）
CREATE TABLE IF NOT EXISTS `MN_dbver` (
  `version` int(11) NOT NULL,
  `file` varchar(191) NOT NULL DEFAULT '',
  `applied_at` datetime NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- V1.90 写操作幂等键表（R13/P2-4；与 database/migrations/v190_idempotency_keys.sql 一致）
CREATE TABLE IF NOT EXISTS `MN_idempotency_keys` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `scope` varchar(16) NOT NULL DEFAULT '',
  `method` varchar(10) NOT NULL DEFAULT '',
  `path` varchar(191) NOT NULL DEFAULT '',
  `path_hash` char(64) CHARACTER SET ascii NOT NULL DEFAULT '',
  `request_id` varchar(128) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `status_code` smallint(5) unsigned NOT NULL DEFAULT '200',
  `response_json` longtext NOT NULL,
  `created_at` int(10) unsigned NOT NULL DEFAULT '0',
  `expire_at` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_idem_lookup` (`scope`,`method`,`path_hash`,`request_id`),
  KEY `idx_expire` (`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- open 通道密钥表（与 database/migrations/v190_idempotency_keys.sql、database/schema.sql 一致）
CREATE TABLE IF NOT EXISTS `MN_open_key` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_id` varchar(64) NOT NULL,
  `secret_cipher` varchar(255) NOT NULL DEFAULT '',
  `name` varchar(120) NOT NULL DEFAULT '',
  `channel` varchar(16) NOT NULL DEFAULT '',
  `node_ref` varchar(64) NOT NULL DEFAULT '',
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `last_used_at` varchar(50) DEFAULT NULL,
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key_id` (`key_id`),
  KEY `idx_channel_node` (`channel`,`node_ref`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- 核心域名服务（与 database/schema.sql、database/migrations/v190_idempotency_keys.sql 一致）
CREATE TABLE IF NOT EXISTS `MN_domain_product` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(128) NOT NULL,
  `btdh` varchar(250) NOT NULL,
  `js` varchar(255) NOT NULL,
  `qk` varchar(10) NOT NULL DEFAULT 'true',
  `channel` varchar(16) NOT NULL DEFAULT 'cname',
  `provider_id` int(11) NOT NULL DEFAULT '0',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  `updated_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_url` (`url`),
  KEY `idx_btdh` (`btdh`),
  KEY `idx_channel` (`channel`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_dns_provider` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(32) NOT NULL,
  `name` varchar(64) NOT NULL,
  `api_id` varchar(128) NOT NULL,
  `api_secret` varchar(500) NOT NULL,
  `extra` text,
  `qk` varchar(20) NOT NULL DEFAULT 'true',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  `updated_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `MN_dns_record` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user` varchar(64) NOT NULL,
  `provider_id` int(11) NOT NULL,
  `domain` varchar(128) NOT NULL,
  `name` varchar(128) NOT NULL,
  `type` varchar(20) NOT NULL,
  `value` varchar(255) NOT NULL,
  `ttl` int(11) NOT NULL DEFAULT '600',
  `remote_id` varchar(64) NOT NULL DEFAULT '',
  `auto` tinyint(1) NOT NULL DEFAULT '0',
  `qk` varchar(20) NOT NULL DEFAULT 'true',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user`),
  KEY `idx_domain` (`domain`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;
