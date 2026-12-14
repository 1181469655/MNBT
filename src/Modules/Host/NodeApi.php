<?php

namespace MNBT\Modules\Host;

use MNBT\Database\Db;

/**
 * 宝塔节点 API 连接（原 admin/api/zj.php 里重复的 include + 协议拼接）
 *
 * 统一按节点行 / 节点编号构造 bt_api，密钥解密由 bt_api 构造函数内部完成。
 */
final class NodeApi
{
	/** 按节点数据行构造 API 客户端 */
	public static function fromRow(?array $cert): object
	{
		require_once dirname(__DIR__, 3) . '/src/Support/BtApi.php';
		$cert = $cert ?? [];
		$protocol = ($cert['ptl'] ?? '') === 'true' ? 'https' : 'http';
		return new \bt_api(
			$protocol . '://' . ($cert['btip'] ?? '') . ':' . ($cert['btdk'] ?? ''),
			(string)($cert['btmy'] ?? '')
		);
	}

	/** 按宝塔编号读取节点行后构造 API 客户端（节点不存在时返回空连接，与旧实现一致） */
	public static function byBtdh(string $btdh): object
	{
		$cert = Db::row('SELECT * FROM MN_bt WHERE btdh=? limit 1', [$btdh]);
		return self::fromRow(is_array($cert) ? $cert : null);
	}
}
