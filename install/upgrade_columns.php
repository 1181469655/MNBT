<?php
if (!defined('IN_CRONLITE')) exit();
/**
 * 各版本增量列定义（随发版追加，勿在此写死当前版本号）
 *
 * 返回闭包（实际表名由调用方传入，兼容大小写迁移场景），返回 表 => (列名 => ALTER 语句)。
 * 数据与逻辑分离：SchemaStep（src/Installer）只负责判重与执行，本文件只声明列清单。
 */
return function (string $config, string $zj, string $bt, string $dplan, string $duser): array {
	return [
		// V1.81 修复字段
		$config => [
			'mailhost' => "ALTER TABLE `{$config}` ADD `mailhost` VARCHAR(50) NULL DEFAULT NULL",
			'mailuser' => "ALTER TABLE `{$config}` ADD `mailuser` VARCHAR(50) NULL DEFAULT NULL",
			'mailpassword' => "ALTER TABLE `{$config}` ADD `mailpassword` VARCHAR(500) NULL DEFAULT NULL",
			'mailport' => "ALTER TABLE `{$config}` ADD `mailport` VARCHAR(20) NOT NULL DEFAULT '465'",
			'ymjkkg' => "ALTER TABLE `{$config}` ADD `ymjkkg` VARCHAR(20) NOT NULL DEFAULT 'false'",
			'mtyxfskg' => "ALTER TABLE `{$config}` ADD `mtyxfskg` VARCHAR(20) NOT NULL DEFAULT 'false'",
			'ymjktsyz' => "ALTER TABLE `{$config}` ADD `ymjktsyz` VARCHAR(20) NOT NULL DEFAULT '7'",
			'wjjkkg' => "ALTER TABLE `{$config}` ADD `wjjkkg` VARCHAR(20) NOT NULL DEFAULT 'false'",
			'mtwjfskg' => "ALTER TABLE `{$config}` ADD `mtwjfskg` VARCHAR(50) NOT NULL DEFAULT 'false'",
			'wjjktsyz' => "ALTER TABLE `{$config}` ADD `wjjktsyz` VARCHAR(20) NOT NULL DEFAULT '7'",
			'optionzc' => "ALTER TABLE `{$config}` ADD `optionzc` VARCHAR(20) NOT NULL DEFAULT 'stop'",
			'zjyxbd' => "ALTER TABLE `{$config}` ADD `zjyxbd` VARCHAR(20) NOT NULL DEFAULT 'true'",
			'wjsckg' => "ALTER TABLE `{$config}` ADD `wjsckg` VARCHAR(20) NOT NULL DEFAULT 'false'",
			'wjsccnr' => "ALTER TABLE `{$config}` ADD `wjsccnr` TEXT NULL DEFAULT NULL",
			'wjsckgqbfx' => "ALTER TABLE `{$config}` ADD `wjsckgqbfx` VARCHAR(10) NOT NULL DEFAULT 'true'",
			'wjscml' => "ALTER TABLE `{$config}` ADD `wjscml` VARCHAR(500) NOT NULL DEFAULT '/www/wwwroot'",
			'wjstqml' => "ALTER TABLE `{$config}` ADD `wjstqml` TEXT NULL DEFAULT NULL",
			'wjstqhz' => "ALTER TABLE `{$config}` ADD `wjstqhz` TEXT NULL DEFAULT NULL",
			'wjscdzmax' => "ALTER TABLE `{$config}` ADD `wjscdzmax` INT(11) NOT NULL DEFAULT 5242880",
			'wjscdhmax' => "ALTER TABLE `{$config}` ADD `wjscdhmax` INT(11) NOT NULL DEFAULT 1000",
			'wjscqzcs' => "ALTER TABLE `{$config}` ADD `wjscqzcs` VARCHAR(50) NOT NULL DEFAULT '0 3 * * *'",
			'wjscqzcskg' => "ALTER TABLE `{$config}` ADD `wjscqzcskg` VARCHAR(20) NOT NULL DEFAULT 'true'",
			'pay_methods' => "ALTER TABLE `{$config}` ADD `pay_methods` TEXT NOT NULL DEFAULT ''",
			// V1.85 对外 API 协议模式开关（0=1.83+ 严格，1=1.81 兼容）
			'api_compat' => "ALTER TABLE `{$config}` ADD `api_compat` varchar(10) NOT NULL DEFAULT '0'",
		],
		$zj => [
			'backup' => "ALTER TABLE `{$zj}` ADD `backup` VARCHAR(50) NOT NULL DEFAULT '{\"max\":\"3\",\"dq\":0}'",
			'mailuser' => "ALTER TABLE `{$zj}` ADD `mailuser` VARCHAR(50) NULL DEFAULT NULL",
		],
		$bt => [
			'ftpdz' => "ALTER TABLE `{$bt}` ADD `ftpdz` VARCHAR(50) NOT NULL DEFAULT 'false'",
			'mrbts_php' => "ALTER TABLE `{$bt}` ADD `mrbts_php` VARCHAR(10) NOT NULL DEFAULT ''",
		],
		// V1.83.1 Docker 磁盘配额字段（表已在 repair_tables.sql 中补齐）
		$dplan => [
			'disk_max' => "ALTER TABLE `{$dplan}` ADD `disk_max` varchar(20) NOT NULL DEFAULT '0' COMMENT '磁盘配额 MB 上限（0=不限制）'",
			'proxy_max' => "ALTER TABLE `{$dplan}` ADD `proxy_max` varchar(20) NOT NULL DEFAULT '0' COMMENT '反向代理数量上限（0=不限制）'",
		],
		$duser => [
			'disk_usage' => "ALTER TABLE `{$duser}` ADD `disk_usage` bigint(20) NOT NULL DEFAULT '0' COMMENT '最近磁盘用量（字节）'",
			'disk_usage_at' => "ALTER TABLE `{$duser}` ADD `disk_usage_at` varchar(50) DEFAULT NULL COMMENT '磁盘用量采集时间'",
		],
	];
};
