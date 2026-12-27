-- V1.91 主机安全：域名维度违禁词检查（开源词库 + 危险等级 + 分级处置）
-- 旧违禁词扫描（MN_forbidden_scan / MN_forbidden_match / MN_config.wjsc*）在本迁移中彻底删除。

-- 词库：一条一个归一化词，带上游分类与危险等级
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

-- 分级处置策略：每级一组动作，默认只标记；自动动作需显式开启，dry_run=1 只预演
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

INSERT IGNORE INTO `MN_hostsec_policy` (`level`,`actions`,`dry_run`,`cooldown_minutes`,`max_auto_per_run`,`notify_targets`,`updated_at`) VALUES
  (1,'["record","flag"]',1,60,1,'',NOW()),
  (2,'["record","flag"]',1,60,1,'',NOW()),
  (3,'["record","flag"]',1,60,1,'',NOW()),
  (4,'["record","flag"]',1,60,1,'',NOW());

-- 检查记录（域名维度）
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

-- 命中明细（带分类/等级/处置结果）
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

-- 处置审计：谁/何时/对哪个域名做了什么，支持回滚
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

-- 白名单：域名或站点内路径前缀，命中后不再处置
CREATE TABLE IF NOT EXISTS `MN_hostsec_whitelist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domain` varchar(250) NOT NULL DEFAULT '',
  `path_pattern` varchar(500) NOT NULL DEFAULT '',
  `note` varchar(255) NOT NULL DEFAULT '',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_domain_path` (`domain`,`path_pattern`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- 旧违禁词扫描彻底删除
DELETE FROM `MN_node_task` WHERE `action`='forbidden_scan';
DROP TABLE IF EXISTS `MN_forbidden_scan`;
DROP TABLE IF EXISTS `MN_forbidden_match`;
ALTER TABLE `MN_config` DROP COLUMN `wjsckg`;
ALTER TABLE `MN_config` DROP COLUMN `wjsccnr`;
ALTER TABLE `MN_config` DROP COLUMN `wjsckgqbfx`;
ALTER TABLE `MN_config` DROP COLUMN `wjscml`;
ALTER TABLE `MN_config` DROP COLUMN `wjstqml`;
ALTER TABLE `MN_config` DROP COLUMN `wjstqhz`;
ALTER TABLE `MN_config` DROP COLUMN `wjscdzmax`;
ALTER TABLE `MN_config` DROP COLUMN `wjscdhmax`;
ALTER TABLE `MN_config` DROP COLUMN `wjscqzcs`;
ALTER TABLE `MN_config` DROP COLUMN `wjscqzcskg`;
