<?php

namespace MNBT\Modules\Node\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;
use MNBT\Modules\Node\NodeRepository;

/**
 * 节点违禁词扫描与任务（R7：原 admin/api/node.php 的 nodeforbiddenscan / listnodetask /
 * listforbiddenscan / listforbiddenmatch / clearoldscans）
 *
 * 阶段 1 保留旧响应形状：列表为裸 {total,rows}，其余为 {success,code,msg,...}。
 */
final class NodeScanController
{
	/** POST /v1/admin/nodes/{id}/scan 给节点下发违禁词扫描任务 */
	public function forbiddenScan(array $params, array $ctx): bool
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$node = NodeRepository::byId((int)($params['id'] ?? 0));
		if ($node === null) {
			NodeRepository::finish(false, '节点不存在');
		}
		if (($node['enabled'] ?? 'true') !== 'true') {
			NodeRepository::finish(false, '节点已停用，不能下发任务');
		}
		$root = trim((string)$request->input('root', ''));
		if ($root === '') {
			NodeRepository::finish(false, '请填写扫描目录');
		}
		$keywords = NodeRepository::keywords($request->input('keywords', ''));
		if (!$keywords) {
			NodeRepository::finish(false, '请填写违禁词');
		}
		$taskId = mnbt_node_create_task(Db::instance(), (string)$node['node_id'], 'forbidden_scan', [
			'site' => trim((string)$request->input('site', '')),
			'root' => $root,
			'keywords' => $keywords,
			'max_file_size' => max(1, min(50, (int)$request->input('max_file_size_mb', 5))) * 1024 * 1024,
			'max_matches' => max(1, min(5000, (int)$request->input('max_matches', 1000))),
			'scan_changed_only' => false,
			'scan_mode' => 'full',
		]);
		NodeRepository::log('节点管理', '下发违禁词扫描任务 ' . $taskId);
		NodeRepository::finish(true, '违禁词扫描任务已下发', ['task_id' => $taskId]);
		return true;
	}

	/** GET /v1/admin/nodes/tasks 节点任务列表 */
	public function tasks(array $params, array $ctx): bool
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		[$limit, $offset] = $this->paging($request);
		$sort = NodeRepository::sortKey($request->input('sort', 'id'), [
			'id' => 'id',
			'task_id' => 'task_id',
			'node_id' => 'node_id',
			'action' => 'action',
			'status' => 'status',
			'created_at' => 'created_at',
			'updated_at' => 'updated_at',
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
		if ($action === 'ping' || $action === 'forbidden_scan') {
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

		$this->json(['total' => $total, 'rows' => $rows]);
		return true;
	}

	/** GET /v1/admin/nodes/scans 违禁词扫描记录 */
	public function scans(array $params, array $ctx): bool
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		[$limit, $offset] = $this->paging($request);
		$sort = NodeRepository::sortKey($request->input('sort', 'id'), [
			'id' => 'id',
			'task_id' => 'task_id',
			'node_id' => 'node_id',
			'site' => 'site',
			'status' => 'status',
			'matches_count' => 'matches_count',
			'created_at' => 'created_at',
			'updated_at' => 'updated_at',
		], 'id');
		$order = NodeRepository::order($request->input('sortOrder', 'DESC'));

		$where = 'WHERE 1';
		$bindings = $this->nodeFilter($request, $where);
		$bindings = $this->timeFilter($request, $where, $bindings);

		$status = trim((string)$request->input('status_filter', $request->input('status', '')));
		if ($status === 'success' || $status === 'failed') {
			$where .= ' AND `status`=?';
			$bindings[] = $status;
		} elseif ($status === 'has_matches') {
			$where .= ' AND matches_count > 0';
		}

		$total = (int)Db::column('SELECT count(*) FROM `MN_forbidden_scan` ' . $where, $bindings);
		$rows = Db::all(
			'SELECT * FROM `MN_forbidden_scan` ' . $where . ' ORDER BY ' . $sort . ' ' . $order
				. ' LIMIT ' . $offset . ',' . $limit,
			$bindings
		);
		$this->json(['total' => $total, 'rows' => $rows]);
		return true;
	}

	/** GET /v1/admin/nodes/scan-matches 扫描命中明细 */
	public function matches(array $params, array $ctx): bool
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		[$limit, $offset] = $this->paging($request);
		$where = 'WHERE 1';
		$bindings = [];
		$taskId = trim((string)$request->input('task_id', ''));
		if ($taskId !== '') {
			$where .= ' AND `task_id`=?';
			$bindings[] = $taskId;
		}
		$total = (int)Db::column('SELECT count(*) FROM `MN_forbidden_match` ' . $where, $bindings);
		$rows = Db::all(
			'SELECT * FROM `MN_forbidden_match` ' . $where . ' ORDER BY id DESC LIMIT ' . $offset . ',' . $limit,
			$bindings
		);
		$this->json(['total' => $total, 'rows' => $rows]);
		return true;
	}

	/** DELETE /v1/admin/nodes/scans?days=7 清理 N 天前的扫描记录 */
	public function clearOld(array $params, array $ctx): bool
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$days = (int)$request->input('days', 7);
		if ($days < 1) {
			$days = 7;
		}
		if ($days > 365) {
			$days = 365;
		}
		// 先查 task_id 再删，避免不同 MySQL 版本对子查询删除支持不一致
		$oldScans = Db::all(
			'SELECT task_id FROM `MN_forbidden_scan` WHERE `created_at` < ?',
			[date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))]
		);
		if (!$oldScans) {
			NodeRepository::finish(true, $days . '天前没有可清理的扫描记录', [
				'deleted_scans' => 0, 'deleted_matches' => 0, 'deleted_tasks' => 0,
			]);
		}

		$deletedScans = 0;
		$deletedMatches = 0;
		$deletedTasks = 0;
		foreach ($oldScans as $scan) {
			$taskId = (string)($scan['task_id'] ?? '');
			if ($taskId === '') {
				continue;
			}
			$deletedMatches += (int)Db::column('SELECT COUNT(*) FROM `MN_forbidden_match` WHERE `task_id`=?', [$taskId]);
			Db::execute('DELETE FROM `MN_forbidden_match` WHERE `task_id`=?', [$taskId]);
			Db::execute('DELETE FROM `MN_forbidden_scan` WHERE `task_id`=?', [$taskId]);
			$deletedScans++;
			// 同步清理对应的节点任务日志，避免任务列表里还显示旧扫描任务
			$deletedTasks += (int)Db::column(
				"SELECT COUNT(*) FROM `MN_node_task` WHERE `task_id`=? AND `action`='forbidden_scan'",
				[$taskId]
			);
			Db::execute("DELETE FROM `MN_node_task` WHERE `task_id`=? AND `action`='forbidden_scan'", [$taskId]);
		}

		NodeRepository::finish(
			true,
			'清理完成：扫描记录 ' . $deletedScans . ' 条，命中记录 ' . $deletedMatches . ' 条，任务记录 ' . $deletedTasks . ' 条',
			['deleted_scans' => $deletedScans, 'deleted_matches' => $deletedMatches, 'deleted_tasks' => $deletedTasks]
		);
		return true;
	}

	/** @return array{0:int,1:int} */
	private function paging(Request $request): array
	{
		$limit = max(1, min(100, (int)$request->input('limit', 10)));
		return [$limit, (max(1, (int)$request->input('page', 1)) - 1) * $limit];
	}

	/**
	 * 节点筛选：新前端传 node_id（MN_node.id），旧接口用 node_pk，两者都接受。
	 */
	private function nodeFilter(Request $request, string &$where): array
	{
		$id = (int)$request->input('node_pk', $request->input('node_id', 0));
		if ($id <= 0) {
			return [];
		}
		$node = NodeRepository::byId($id);
		if ($node === null) {
			return [];
		}
		$where .= ' AND `node_id`=?';
		return [(string)$node['node_id']];
	}

	/** 时间筛选：days（1=今天/2=昨天/N 天内）优先，兼容旧的 time_filter */
	private function timeFilter(Request $request, string &$where, array $bindings): array
	{
		$days = (int)$request->input('days', 0);
		$filter = trim((string)$request->input('time_filter', ''));
		if ($days === 1 || $filter === 'today') {
			$where .= ' AND DATE(created_at)=?';
			$bindings[] = date('Y-m-d');
		} elseif ($days === 2 || $filter === 'yesterday') {
			$where .= ' AND DATE(created_at)=?';
			$bindings[] = date('Y-m-d', strtotime('-1 day'));
		} elseif ($days > 2) {
			$where .= ' AND created_at >= ?';
			$bindings[] = date('Y-m-d', strtotime('-' . $days . ' days'));
		} elseif ($filter === 'week') {
			$where .= ' AND created_at >= ?';
			$bindings[] = date('Y-m-d', strtotime('-7 days'));
		} elseif ($filter === 'month') {
			$where .= ' AND created_at >= ?';
			$bindings[] = date('Y-m-d', strtotime('-30 days'));
		}
		return $bindings;
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
