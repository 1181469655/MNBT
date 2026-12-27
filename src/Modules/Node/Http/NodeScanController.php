<?php

namespace MNBT\Modules\Node\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Node\NodeRepository;

/**
 * 节点任务列表（原违禁词扫描相关动作已随 V1.91 删除，ping / domain_scan 共用本列表）
 */
final class NodeScanController
{
	/** GET /v1/admin/nodes/tasks 节点任务列表 */
	public function tasks(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$limit = max(1, min(100, (int)$request->input('limit', 10)));
		$offset = (max(1, (int)$request->input('page', 1)) - 1) * $limit;
		$sort = NodeRepository::sortKey($request->input('sort', 'id'), [
			'id' => 'id', 'task_id' => 'task_id', 'node_id' => 'node_id', 'action' => 'action',
			'status' => 'status', 'created_at' => 'created_at', 'updated_at' => 'updated_at',
			'finished_at' => 'finished_at',
		], 'id');
		$order = NodeRepository::order($request->input('sortOrder', 'DESC'));

		$where = 'WHERE 1';
		$bindings = $this->nodeFilter($request, $where);
		$status = trim((string)$request->input('status', ''));
		if (in_array($status, ['pending', 'running', 'success', 'failed'], true)) {
			$where .= ' AND `status`=?';
			$bindings[] = $status;
		}
		$action = trim((string)$request->input('action', ''));
		if (in_array($action, ['ping', 'domain_scan'], true)) {
			$where .= ' AND `action`=?';
			$bindings[] = $action;
		}

		$total = (int)Db::column('SELECT count(*) FROM `MN_node_task` ' . $where, $bindings);
		$rows = Db::all(
			'SELECT * FROM `MN_node_task` ' . $where . ' ORDER BY ' . $sort . ' ' . $order
				. ' LIMIT ' . $offset . ',' . $limit,
			$bindings
		);
		foreach ($rows as &$row) {
			$row['payload_text'] = NodeRepository::jsonText($row['payload'] ?? '');
			$row['result_text'] = NodeRepository::jsonText($row['result'] ?? '');
		}
		unset($row);
		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** 节点筛选：新前端传 node_id（MN_node.id），旧接口用 node_pk，两者都接受。 */
	private function nodeFilter(Request $request, string &$where): array
	{
		$id = (int)$request->input('node_pk', $request->input('node_id', 0));
		if ($id <= 0) return [];
		$node = NodeRepository::byId($id);
		if ($node === null) return [];
		$where .= ' AND `node_id`=?';
		return [(string)$node['node_id']];
	}
}
