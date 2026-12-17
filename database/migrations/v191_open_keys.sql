-- MNBT V1.91 open 通道密钥表增量 SQL（T1-2）
-- 用途：/v1/open 业务密钥绑定渠道与节点，secret 以 mnbt_secret_encrypt 密文存储
-- 兼容 MySQL 5.6~8.x：不用 JSON 类型/CTE/窗口函数；本表可重复执行（IF NOT EXISTS）。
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
