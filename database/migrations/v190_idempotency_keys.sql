-- MNBT V1.90 增量 SQL（幂等键表 / open 密钥表 / 节点独立建站目录）
-- 用途：/v1 写接口按 (scope, method, path, request_id) 去重，重复提交回放首次响应
-- 兼容 MySQL 5.6~8.x：不用 JSON 类型/CTE/窗口函数；utf8mb4 下唯一索引总长度
-- scope(16*4) + method(10*4) + path_hash ascii(64) + request_id(128*4) = 680 字节 < 767，
-- 路径完整值存 path 列仅用于排障，唯一索引使用 path_hash 规避 5.6 长前缀限制。
-- 执行器按分号逐句跑且忽略单句报错，以下语句均可重复执行（表 IF NOT EXISTS，重复加列错误码被容忍）。
-- 回滚：DROP TABLE IF EXISTS `MN_idempotency_keys`; DROP TABLE IF EXISTS `MN_open_key`; ALTER TABLE `MN_bt` DROP COLUMN `wwwroot`;
CREATE TABLE IF NOT EXISTS `MN_idempotency_keys` (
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

-- open 通道密钥表（T1-2）：业务密钥绑定渠道与节点，secret 以 mnbt_secret_encrypt 密文存储
-- 回滚：DROP TABLE IF EXISTS `MN_open_key`;
CREATE TABLE IF NOT EXISTS `MN_open_key` (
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
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='open 通道密钥（T1-2）';

-- 宝塔节点独立建站目录：留空时回退旧全局 hxi/hxo 默认值
-- 回滚：ALTER TABLE `MN_bt` DROP COLUMN `wwwroot`;
ALTER TABLE `MN_bt` ADD `wwwroot` varchar(250) NOT NULL DEFAULT '';

-- 核心域名服务表（CNAME 泛解析 / DNSPod API 两种开通方式）
-- 回滚：DROP TABLE IF EXISTS `MN_dns_record`; DROP TABLE IF EXISTS `MN_dns_provider`; DROP TABLE IF EXISTS `MN_domain_product`;
CREATE TABLE IF NOT EXISTS `MN_domain_product` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '域名商品 ID',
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
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='域名商品';

CREATE TABLE IF NOT EXISTS `MN_dns_provider` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '服务商 ID',
  `slug` varchar(32) NOT NULL COMMENT 'dnspod',
  `name` varchar(64) NOT NULL COMMENT '显示名',
  `api_id` varchar(128) NOT NULL COMMENT 'API ID / SecretId',
  `api_secret` varchar(500) NOT NULL COMMENT 'API Secret 密文（mnbt_secret_encrypt）',
  `extra` text COMMENT '其他配置 JSON',
  `qk` varchar(20) NOT NULL DEFAULT 'true' COMMENT '启用状态',
  `created_at` varchar(50) NOT NULL DEFAULT '' COMMENT '创建时间',
  `updated_at` varchar(50) NOT NULL DEFAULT '' COMMENT '更新时间',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='DNS 服务商凭证';

CREATE TABLE IF NOT EXISTS `MN_dns_record` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '记录 ID',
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
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COMMENT='DNS 解析记录';
