-- MNBT V1.90 写操作幂等键表增量 SQL（R13/P2-4）
-- 用途：/v1 写接口按 (scope, method, path, request_id) 去重，重复提交回放首次响应
-- 兼容 MySQL 5.6~8.x：不用 JSON 类型/CTE/窗口函数；utf8mb4 下唯一索引总长度
-- scope(16*4) + method(10*4) + path_hash ascii(64) + request_id(128*4) = 680 字节 < 767，
-- 路径完整值存 path 列仅用于排障，唯一索引使用 path_hash 规避 5.6 长前缀限制。
-- 执行器按分号逐句跑且忽略单句报错，本表可重复执行（IF NOT EXISTS）。
-- 回滚：DROP TABLE IF EXISTS `MN_idempotency_keys`;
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
