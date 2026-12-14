<?php

namespace MNBT\Modules\Docker;

use MNBT\Database\Db;

/**
 * Docker 节点连接（原 admin/api/docker.php 顶部的 docker_admin_node_instance）
 *
 * 节点独立于 MN_bt，存于 MN_docker_node；密钥解密由 bt_docker 构造函数内部完成。
 */
final class DockerNodeApi
{
	/**
	 * 按 MN_docker_node.id 构造客户端。
	 *
	 * @return array{0:?object,1:?array}
	 */
	public static function byId(int $nodeId): array
	{
		$node = Db::row('SELECT * FROM MN_docker_node WHERE id=? limit 1', [$nodeId]);
		if (!is_array($node)) {
			return [null, null];
		}
		require_once dirname(__DIR__, 3) . '/src/Support/BtDocker.php';
		$protocol = ($node['ptl'] ?? '') === 'true' ? 'https' : 'http';
		$url = $protocol . '://' . ($node['btip'] ?? '') . ':' . ($node['btdk'] ?? '');
		return [new \bt_docker($url, (string)($node['btmy'] ?? '')), $node];
	}
}
