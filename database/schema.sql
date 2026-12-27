DROP TABLE IF EXISTS `MN_config`;
CREATE TABLE `MN_config` (
  `id` int(1) NOT NULL AUTO_INCREMENT,   -- 数据库表ID
  `user` varchar(250) NOT NULL,  -- 账号
  `pwd` varchar(250) NOT NULL,  -- 密码
  `gg` mediumtext NOT NULL,    -- 网站公告
  `name` text NOT NULL,     -- 控制面板名称
  `yzm` text NOT NULL,   -- 后台验证码
  `yzme` text NOT NULL,   -- 控制面板验证码
  `wzqk` text NOT NULL,  -- 网站是否开启
  `auther` text NOT NULL,  -- 控制面板logo修改时间
  `kzmbqk` text NOT NULL,   -- 控制面板是否开启
  `apiqk` varchar(20) NOT NULL,  -- API接口是否开启
  `api` varchar(50) NOT NULL,     -- API统一1级密钥
  `qqh` varchar(50) NOT NULL,       -- 站长QQ号
  `date` varchar(50) NOT NULL,     -- 网站建成日期
  `hxw` varchar(250) NOT NULL,     -- FTP操作面板
  `hxe` varchar(250) NOT NULL,     -- 易支付地址
  `hxr` varchar(250) NOT NULL,     -- 易支付ID
  `hxt` varchar(250) NOT NULL,     -- 易支付key
  `hxy` varchar(50) NOT NULL,     -- 后续
  `hxu` text NOT NULL,     -- 开通网站后的默认PHP版本
  `hxi` text NOT NULL,     -- Linux建站的目录
  `hxo` text NOT NULL,     -- Windows建站的目录
  `hxp` text NOT NULL,     -- 控制面板显示版权
  `hxa` text NOT NULL,     -- 后续....
  `hxs` text NOT NULL,     -- 后续....
  `hxd` text NOT NULL,     -- 后续....
  `pay_methods` text NOT NULL,  -- V1.81 P3: 已启用的付款方式配置（JSON）
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;
INSERT INTO `MN_config`(`id`, `user`, `pwd`, `gg`, `name`, `yzm`,`yzme`,`wzqk`,`auther`,`kzmbqk`, `apiqk`,`api`,`qqh`,`date`,`hxw`, `hxe`, `hxr`, `hxt`, `hxy`, `hxu`,`hxi`,`hxo`,`hxp`,`hxa`, `hxs`,`hxd`, `pay_methods`) VALUES
('1', 'admin', '123456', '', '', 'true', 'false', '', '', 'true', '', '', '', '', 'mnftp', '', '', '', '', '56', '/www/wwwroot', 'D:/wwwroot', "<a href='./'>Copyright ©梦奈云 2023</a>", '', '', '', '');



DROP TABLE IF EXISTS `MN_log`;
CREATE TABLE `MN_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,		-- 数据库表ID，日志功能的停用不代表以后不会开启
  `czuser` varchar(250) NOT NULL,			-- 操作用户
  `date` varchar(250) NOT NULL,				-- 操作时间
  `lx` varchar(250) NOT NULL,				-- 操作类型
  `lr` varchar(50) NOT NULL,				-- 操作内容
  `ip` text NOT NULL,					    -- 客户端IP
  `qk` text NOT NULL,					   -- 操作情况
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_bt`;
CREATE TABLE `MN_bt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,		-- 数据库表ID
  `btip` varchar(250) NOT NULL,					-- 宝塔IP
  `btdk` varchar(250) NOT NULL,					-- 宝塔的端口
  `btmy` varchar(250) NOT NULL,					-- 宝塔的密钥
  `date` varchar(50) NOT NULL,					-- 添加时间
  `ktmy` text NOT NULL,							-- 调用时的密钥
  `qmk` text NOT NULL,							-- 二级验证
  `btdh` varchar(250) NOT NULL,					-- 宝塔开通代号
  `btos` INT(10) NOT NULL DEFAULT '1',			-- 宝塔的操作系统(1为Linux,2为Windows)
  `als` varchar(200) NOT NULL,					-- 自定义域名解析地址
  `ftpdz` varchar(50) NOT NULL,					-- 自定义FTP地址
  `ptl` varchar(50) NOT NULL,					-- 是否开启安全访问(true和false)
  `qk` varchar(50) NOT NULL,					-- 目前宝塔情况
  `mrbts_php` varchar(10) NOT NULL DEFAULT '',	-- 节点默认 PHP 版本
  `wwwroot` varchar(250) NOT NULL DEFAULT '',	-- 节点建站目录（留空回退全局默认）
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_zj`;
CREATE TABLE `MN_zj` (
  `id` int(11) NOT NULL AUTO_INCREMENT,				-- 数据库表ID
  `ssbt` varchar(250) NOT NULL,						-- 所属宝塔
  `user` varchar(250) NOT NULL,						-- 控制面板账号
  `pass` varchar(500) NOT NULL,					-- 控制面板密码（enc1: 密文，明文长度不再等于容量）
  `sqluser` text NOT NULL,								-- 数据库账号
  `sqlpass` text NOT NULL,								-- 数据密码
  `sqldz` varchar(50) NOT NULL,						-- 网站名
  `data` varchar(50) NOT NULL,						-- 开通时间
  `datae` varchar(50) NOT NULL,						-- 到期时间
  `qk` varchar(50) NOT NULL,						-- 目前状态
  `btid` varchar(50) NOT NULL,						-- 宝塔内网站id
  `ftpid` varchar(50) NOT NULL,						-- FTP的id
  `ymbds` varchar(50) NOT NULL,						-- 域名最大绑定数
  `hxa` varchar(50) NOT NULL,						-- 网页空间(max最大，dq当前)
  `hxb` varchar(50) NOT NULL,						-- 数据库空间(max最大，dq当前)
  `hxc` varchar(50) NOT NULL,						-- 产品类型（2为主机，保留字段）
  `hxd` varchar(50) NOT NULL,						-- SQLID
  `llmax` text NOT NULL,						-- 最大流量(max最大，dq当前)
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_bs`;			-- 一键部署的可用网站列表
CREATE TABLE `MN_bs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,				-- 数据库表ID
  `name` varchar(250) NOT NULL,						-- 程序名称
  `jc` varchar(250) NOT NULL,						-- 程序介绍
  `src` text NOT NULL,								-- 程序图标位置
  `date` text NOT NULL,								-- 添加时间
  `cxwz` text NOT NULL,								-- 程序位置
  `sxpz` varchar(500) NOT NULL,						-- 所需最低配置(存入数组 网页空间和SQL空间)
  `tj` text NOT NULL,						        -- 使用本程序的主机和总人数
  `jg` varchar(50) NOT NULL,						-- 程序价格
  `inp` text NOT NULL,								-- 用户部署时填写的表单(存储为json)
  `pz` text NOT NULL,								-- 搭建程序时的程序配置(存储为json)
  `alet` text NOT NULL,								-- 部署完成后的弹窗提示
  `qk` varchar(50) NOT NULL,						-- 状态(上架和下架)
  `hxa` varchar(50) NOT NULL,						-- 后续...
  `hxb` varchar(50) NOT NULL,						-- 后续...
  `hxc` varchar(50) NOT NULL,						-- 后续...
  `hxd` varchar(50) NOT NULL,						-- 后续...
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_dd`;               -- 支付订单
CREATE TABLE `MN_dd` (
  `id` int(11) NOT NULL AUTO_INCREMENT,		-- 数据库表ID
  `cs` varchar(1000) NOT NULL,				-- 传入参数(json)
  `date` varchar(250) NOT NULL,				-- 操作时间
  `zffs` varchar(250) NOT NULL,				-- 支付方式
  `je` varchar(250) NOT NULL,				-- 支付金额
  `ddh` varchar(250) NOT NULL,				-- 订单号
  `lx` varchar(250) NOT NULL,				-- 功能类型
  `qk` varchar(50) NOT NULL,				-- 支付情况
  `ip` text NOT NULL,					    -- 发起者的IP
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_monitor_task`;       -- 用户端URL监控任务
CREATE TABLE `MN_monitor_task` (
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

DROP TABLE IF EXISTS `MN_monitor_log`;        -- 用户端URL监控检测日志
CREATE TABLE `MN_monitor_log` (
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

DROP TABLE IF EXISTS `MN_notice_log`;         -- 用户端通知日志
CREATE TABLE `MN_notice_log` (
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

DROP TABLE IF EXISTS `MN_node`;              -- MNBT节点插件
CREATE TABLE `MN_node` (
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

DROP TABLE IF EXISTS `MN_node_task`;         -- MNBT节点任务
CREATE TABLE `MN_node_task` (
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

DROP TABLE IF EXISTS `MN_node_nonce`;        -- MNBT节点防重放
CREATE TABLE `MN_node_nonce` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `node_id` varchar(64) NOT NULL,
  `nonce` varchar(80) NOT NULL,
  `created_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_node_nonce` (`node_id`,`nonce`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- ======================== 主机安全（v1.91，域名维度）========================
-- 词库：开源词库快照导入 + 自建词条；一条一个归一化词，带分类与危险等级
DROP TABLE IF EXISTS `MN_hostsec_word`;
CREATE TABLE `MN_hostsec_word` (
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

-- 分级处置策略：默认只标记；自动动作需显式开启，dry_run=1 表示只预演不执行
DROP TABLE IF EXISTS `MN_hostsec_policy`;
CREATE TABLE `MN_hostsec_policy` (
  `level` tinyint(1) NOT NULL,
  `actions` varchar(500) NOT NULL DEFAULT '["record","flag"]',
  `dry_run` tinyint(1) NOT NULL DEFAULT 1,
  `cooldown_minutes` int(11) NOT NULL DEFAULT 60,
  `max_auto_per_run` int(11) NOT NULL DEFAULT 1,
  `notify_targets` varchar(500) NOT NULL DEFAULT '',
  `updated_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`level`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

INSERT INTO `MN_hostsec_policy` (`level`,`actions`,`dry_run`,`cooldown_minutes`,`max_auto_per_run`,`notify_targets`,`updated_at`) VALUES
  (1,'["record","flag"]',1,60,1,'',NOW()),
  (2,'["record","flag"]',1,60,1,'',NOW()),
  (3,'["record","flag"]',1,60,1,'',NOW()),
  (4,'["record","flag"]',1,60,1,'',NOW());

DROP TABLE IF EXISTS `MN_hostsec_check`;
CREATE TABLE `MN_hostsec_check` (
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

DROP TABLE IF EXISTS `MN_hostsec_match`;
CREATE TABLE `MN_hostsec_match` (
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

DROP TABLE IF EXISTS `MN_hostsec_action_log`;
CREATE TABLE `MN_hostsec_action_log` (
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

DROP TABLE IF EXISTS `MN_hostsec_whitelist`;
CREATE TABLE `MN_hostsec_whitelist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domain` varchar(250) NOT NULL DEFAULT '',
  `path_pattern` varchar(500) NOT NULL DEFAULT '',
  `note` varchar(255) NOT NULL DEFAULT '',
  `created_at` varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_domain_path` (`domain`,`path_pattern`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- ======================== Docker 集成（v1.83）========================

DROP TABLE IF EXISTS `MN_docker_node`;           -- Docker 节点（独立宝塔 Docker 面板实例）
CREATE TABLE `MN_docker_node` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(64) NOT NULL,                                  -- 节点名称（显示用）
  `btip` varchar(128) NOT NULL,                                 -- 宝塔面板地址（IP/域名）
  `btdk` varchar(10) NOT NULL DEFAULT '8888',                   -- 宝塔端口
  `ptl` varchar(10) NOT NULL DEFAULT 'false',                   -- 是否 HTTPS
  `btmy` varchar(255) NOT NULL,                                 -- 宝塔接口密钥
  `ktmy` varchar(255) NOT NULL,                                 -- 调用密钥（外部 API 鉴权用）
  `qmk` varchar(255) NOT NULL DEFAULT '',                       -- 二级验证密钥
  `qk` varchar(10) NOT NULL DEFAULT 'true',                     -- 启用/禁用
  `date` varchar(50) NOT NULL,                                  -- 添加时间
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_docker_user`;          -- Docker 用户（单容器模型）
CREATE TABLE `MN_docker_user` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(64) NOT NULL,                              -- 登录名（唯一），同时作为容器命名前缀
  `password_hash` varchar(255) NOT NULL,                        -- password_hash/bcrypt
  `email` varchar(128) DEFAULT NULL,                            -- 邮箱
  `ssbt` int(11) NOT NULL DEFAULT '0',                          -- 所属 Docker 节点 MN_docker_node.id
  `data` varchar(50) NOT NULL,                                  -- 开通时间
  `datae` varchar(50) NOT NULL,                                 -- 到期时间（0000-00-00=永久）
  `qk` varchar(20) NOT NULL DEFAULT 'active',                   -- 状态：active/expired/paused/pruned
  `plan_id` int(11) DEFAULT NULL,                               -- 套餐 MN_docker_plan.id
  `container_id` varchar(64) DEFAULT NULL,                      -- 已创建容器 ID（单容器）
  `service_name` varchar(64) DEFAULT NULL,                      -- create_app 的 service_name（唯一）
  `app_name` varchar(64) DEFAULT NULL,                          -- 应用名（源自 get_apps）
  `container_spec` text,                                        -- 用户选择的容器规格 JSON（镜像/版本/cpus/mem/appenv）
  `container_status` varchar(20) DEFAULT 'none',                -- none/creating/running/stopped/failed
  `disk_usage` bigint(20) NOT NULL DEFAULT '0',                 -- 最近磁盘用量（字节，由 get_path_size 采集）
  `disk_usage_at` varchar(50) DEFAULT NULL,                     -- 磁盘用量采集时间
  `expired_at` varchar(50) DEFAULT NULL,                        -- 软删开始时间（到期时间）
  `prune_due` varchar(50) DEFAULT NULL,                         -- 7 天物理删除到期时间（空=未排程）
  `extra` text,                                                 -- JSON 扩展（compose_dir 等）
  `created_at` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_ssbt` (`ssbt`),
  KEY `idx_qk` (`qk`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_docker_plan`;           -- Docker 套餐（单容器配额）
CREATE TABLE `MN_docker_plan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(64) NOT NULL,                                  -- 套餐名
  `jc` text,                                                    -- 介绍
  `cpu_max` varchar(20) NOT NULL DEFAULT '1',                   -- CPU 核上限（create_app.cpus）
  `mem_max` varchar(20) NOT NULL DEFAULT '512',                 -- 内存 MB 上限（create_app.memory_limit）
  `disk_max` varchar(20) NOT NULL DEFAULT '0',                  -- 磁盘配额 MB 上限（0=不限制，create_app.appenv 下发）
  `proxy_max` varchar(20) NOT NULL DEFAULT '0',                 -- 反向代理数量上限（0=不限制）
  `jg` varchar(50) NOT NULL,                                    -- 价格
  `qk` varchar(10) NOT NULL DEFAULT 'true',                     -- 上架/下架
  `date` varchar(50) NOT NULL,                                  -- 添加时间
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_docker_order`;          -- Docker 订单（预留，P0 只建表不接支付）
CREATE TABLE `MN_docker_order` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(64) NOT NULL,                              -- MN_docker_user.username
  `plan_id` int(11) NOT NULL,                                   -- 套餐 ID
  `rmb` varchar(50) NOT NULL,                                   -- 金额
  `qk` varchar(10) NOT NULL DEFAULT 'false',                    -- 支付状态
  `date` varchar(50) NOT NULL,                                  -- 下单时间
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

UPDATE MN_bt SET ftpdz= 'false';

ALTER TABLE `MN_config` ADD `mailhost` VARCHAR(50) NULL DEFAULT NULL COMMENT '邮箱服务器地址';
ALTER TABLE `MN_config` ADD `mailuser` VARCHAR(50) NULL DEFAULT NULL COMMENT '邮箱账号';
ALTER TABLE `MN_config` ADD `mailpassword` VARCHAR(500) NULL DEFAULT NULL COMMENT '邮箱密码（enc1: 密文）';
ALTER TABLE `MN_config` ADD `mailport` VARCHAR(20) NOT NULL DEFAULT '465' COMMENT '邮箱端口';
ALTER TABLE `MN_config` ADD `ymjkkg` VARCHAR(20) NOT NULL DEFAULT 'false' COMMENT '域名监控开关';
ALTER TABLE `MN_config` ADD `mtyxfskg` VARCHAR(20) NOT NULL DEFAULT 'false' COMMENT '每天邮箱发送开关';
ALTER TABLE `MN_config` ADD `ymjktsyz` VARCHAR(20) NOT NULL DEFAULT '7' COMMENT '域名监控天数阈值';
ALTER TABLE `MN_config` ADD `wjjkkg` VARCHAR(20) NOT NULL DEFAULT 'false' COMMENT '文件监控开关';
ALTER TABLE `MN_config` ADD `mtwjfskg` VARCHAR(50) NOT NULL DEFAULT 'false' COMMENT '每天文件发送邮箱开关';
ALTER TABLE `MN_config` ADD `wjjktsyz` VARCHAR(20) NOT NULL DEFAULT '7' COMMENT '文件监控天数阈值';
ALTER TABLE `MN_zj` ADD `backup` VARCHAR(50) NOT NULL DEFAULT '{\"max\":\"3\",\"dq\":0}' COMMENT '备份SQL个数';
ALTER TABLE `MN_zj` ADD `mailuser` VARCHAR(50) NULL DEFAULT NULL COMMENT '主机使用的用户邮箱';
ALTER TABLE `MN_config` ADD `optionzc` VARCHAR(20) NOT NULL DEFAULT 'stop' COMMENT '选择暂停主机还是删除主机';
ALTER TABLE `MN_config` ADD `zjyxbd` VARCHAR(20) NOT NULL DEFAULT 'true' COMMENT '主机邮箱绑定';

-- 旧违禁词扫描配置字段已随 V1.91 主机安全迁移移除，词库与策略见 MN_hostsec_* 表

-- V1.81 插件系统
DROP TABLE IF EXISTS `MN_plugin`;
CREATE TABLE `MN_plugin` (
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

DROP TABLE IF EXISTS `MN_plugin_option`;
CREATE TABLE `MN_plugin_option` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plugin_slug` varchar(64) NOT NULL,
  `k` varchar(120) NOT NULL,
  `v` mediumtext,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_plugin_k` (`plugin_slug`,`k`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- 迁移链版本游标（V1.85 起，在线更新按此表记录已应用的版本决定后续增量）
DROP TABLE IF EXISTS `MN_dbver`;
CREATE TABLE `MN_dbver` (
  `version` int(11) NOT NULL,                                   -- 已应用的版本整数（同 $WEBQB 体系，如 1850）
  `file` varchar(191) NOT NULL DEFAULT '',                      -- 应用的迁移文件名
  `applied_at` datetime NOT NULL,                               -- 应用时间
  PRIMARY KEY (`version`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- V1.90 写操作幂等键表（R13/P2-4；与 database/migrations/v190_idempotency_keys.sql、database/repair.sql 一致）
DROP TABLE IF EXISTS `MN_idempotency_keys`;
CREATE TABLE `MN_idempotency_keys` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `scope` varchar(16) NOT NULL DEFAULT '' COMMENT '作用域：admin/user/docker/open/...',
  `method` varchar(10) NOT NULL DEFAULT '' COMMENT 'HTTP 方法（大写）',
  `path` varchar(191) NOT NULL DEFAULT '' COMMENT '规范化请求路径（展示/排障用）',
  `path_hash` char(64) CHARACTER SET ascii NOT NULL DEFAULT '' COMMENT '路径 SHA-256（参与唯一索引，规避长索引）',
  `request_id` varchar(128) NOT NULL COMMENT '幂等键（X-Request-Id 或 request_id）',
  `request_hash` char(64) NOT NULL COMMENT '请求指纹 SHA-256（方法+路径+查询串+原始 body）',
  `status_code` smallint(5) unsigned NOT NULL DEFAULT '200' COMMENT '首次响应的 HTTP 状态码',
  `response_json` longtext NOT NULL COMMENT '首次响应完整 JSON（统一包络）',
  `created_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '写入时间（Unix 秒）',
  `expire_at` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '过期时间（Unix 秒）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_idem_lookup` (`scope`,`method`,`path_hash`,`request_id`),
  KEY `idx_expire` (`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='写操作幂等键（P2-4）';

-- open 通道密钥表（支持渠道 + 节点绑定；secret 密文存储）
DROP TABLE IF EXISTS `MN_open_key`;
CREATE TABLE `MN_open_key` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_id` varchar(64) NOT NULL COMMENT '公开密钥标识（X-MNBT-Key）',
  `secret_cipher` varchar(255) NOT NULL DEFAULT '' COMMENT '签名 secret 密文（mnbt_secret_encrypt）',
  `name` varchar(120) NOT NULL DEFAULT '' COMMENT '备注名',
  `channel` varchar(16) NOT NULL DEFAULT '' COMMENT '绑定渠道：host/docker',
  `node_ref` varchar(64) NOT NULL DEFAULT '' COMMENT '绑定节点：主机 btdh / Docker 节点 id',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 启用 / 0 禁用',
  `last_used_at` varchar(50) DEFAULT NULL COMMENT '最近使用时间',
  `created_at` varchar(50) NOT NULL DEFAULT '' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key_id` (`key_id`),
  KEY `idx_channel_node` (`channel`,`node_ref`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- V1.90 核心域名服务：域名商品（CNAME 泛解析 / DNSPod API）、DNS 服务商凭证、DNS 记录
DROP TABLE IF EXISTS `MN_domain_product`;
CREATE TABLE `MN_domain_product` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(128) NOT NULL COMMENT '主域名（如 example.com）',
  `btdh` varchar(250) NOT NULL COMMENT '所属宝塔节点 btdh',
  `js` varchar(255) NOT NULL COMMENT '域名说明',
  `qk` varchar(10) NOT NULL DEFAULT 'true' COMMENT '上架状态 true/false',
  `channel` varchar(16) NOT NULL DEFAULT 'cname' COMMENT '通道：cname=CNAME 泛解析 / dnspod=DNSPod API',
  `provider_id` int(11) NOT NULL DEFAULT '0' COMMENT 'DNS 服务商 ID（channel=dnspod 时关联 MN_dns_provider.id）',
  `created_at` varchar(50) NOT NULL DEFAULT '' COMMENT '添加时间',
  `updated_at` varchar(50) NOT NULL DEFAULT '' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_url` (`url`),
  KEY `idx_btdh` (`btdh`),
  KEY `idx_channel` (`channel`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_dns_provider`;
CREATE TABLE `MN_dns_provider` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(32) NOT NULL COMMENT 'dnspod',
  `name` varchar(64) NOT NULL COMMENT '显示名',
  `api_id` varchar(128) NOT NULL COMMENT 'API ID / SecretId',
  `api_secret` varchar(500) NOT NULL COMMENT 'API Secret 密文（mnbt_secret_encrypt）',
  `extra` text COMMENT '其他配置 JSON',
  `qk` varchar(20) NOT NULL DEFAULT 'true' COMMENT '启用状态',
  `created_at` varchar(50) NOT NULL DEFAULT '' COMMENT '创建时间',
  `updated_at` varchar(50) NOT NULL DEFAULT '' COMMENT '更新时间',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `MN_dns_record`;
CREATE TABLE `MN_dns_record` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user` varchar(64) NOT NULL COMMENT '所属用户（MN_zj.user）',
  `provider_id` int(11) NOT NULL COMMENT '关联 MN_dns_provider.id',
  `domain` varchar(128) NOT NULL COMMENT '主域名',
  `name` varchar(128) NOT NULL COMMENT '主机记录（如 www / @）',
  `type` varchar(20) NOT NULL COMMENT 'A / CNAME / TXT / MX / AAAA',
  `value` varchar(255) NOT NULL COMMENT '记录值',
  `ttl` int(11) NOT NULL DEFAULT '600' COMMENT 'TTL',
  `remote_id` varchar(64) NOT NULL DEFAULT '' COMMENT '服务商返回的记录 ID',
  `auto` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否系统自动创建（1=是 0=用户手动）',
  `qk` varchar(20) NOT NULL DEFAULT 'true' COMMENT '启用状态',
  `created_at` varchar(50) NOT NULL DEFAULT '' COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user`),
  KEY `idx_domain` (`domain`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;
