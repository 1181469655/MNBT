<?php

namespace MNBT\Modules\Node\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Node\NodeRepository;

/**
 * 节点总览（旧违禁词扫描配置动作已随 V1.91 删除，词库与策略迁到「主机安全」模块）
 */
final class NodeScanConfigController
{
	/** GET /v1/admin/nodes/stats 节点与检查总览 */
	public function stats(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$nodes = Db::all('SELECT * FROM `MN_node`');
		$online = 0;
		foreach ($nodes as $node) {
			if (mnbt_node_effective_status($node) === 'online') $online++;
		}
		$hostsecTables = Db::row("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='MN_hostsec_check'");
		$todayMatches = is_array($hostsecTables)
			? (int)(Db::column('SELECT COUNT(*) FROM `MN_hostsec_match` WHERE DATE(`created_at`)=?', [date('Y-m-d')]) ?: 0)
			: 0;
		return Response::ok([
			'total_nodes' => count($nodes),
			'online' => $online,
			'offline' => count($nodes) - $online,
			'today_matches' => $todayMatches,
			'pending_tasks' => (int)Db::column("SELECT COUNT(*) FROM `MN_node_task` WHERE `status`='pending'"),
		]);
	}
}
