<?php

namespace MNBT\Modules\Node\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Node\NodeRepository;

/**
 * 节点基础管理（R7：原 admin/api/node.php 的 listnode / addnode / delnode /
 * setnodestatus / nodeconfig / nodeping）
 *
 * 响应统一为 MNBT\Http\Response 包络。
 */
final class NodeController
{
	/** GET /v1/admin/nodes 节点列表（分页、排序、关键字与状态筛选） */
	public function index(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$limit = max(1, min(100, (int)$request->input('limit', 10)));
		$offset = (max(1, (int)$request->input('page', 1)) - 1) * $limit;
		$sort = NodeRepository::sortKey($request->input('sort', 'id'), [
			'id' => 'n.id',
			'node_id' => 'n.node_id',
			'node_name' => 'n.node_name',
			'bt_id' => 'n.bt_id',
			'status' => 'n.status',
			'enabled' => 'n.enabled',
			'ip' => 'n.ip',
			'version' => 'n.version',
			'last_heartbeat' => 'n.last_heartbeat',
			'created_at' => 'n.created_at',
			'updated_at' => 'n.updated_at',
		], 'id');
		$order = NodeRepository::order($request->input('sortOrder', 'DESC'));

		$where = 'WHERE 1';
		$bindings = [];
		$keyword = trim((string)$request->input('keyword', ''));
		if ($keyword !== '') {
			$where .= ' AND (n.node_id LIKE ? OR n.node_name LIKE ? OR n.ip LIKE ? OR b.btdh LIKE ? OR b.btip LIKE ?)';
			$like = '%' . $keyword . '%';
			array_push($bindings, $like, $like, $like, $like, $like);
		}
		$status = trim((string)$request->input('status', ''));
		if ($status === 'enabled') {
			$where .= " AND n.enabled='true'";
		} elseif ($status === 'disabled') {
			$where .= " AND n.enabled='false'";
		}

		$from = ' FROM `MN_node` n LEFT JOIN `MN_bt` b ON n.bt_id=b.id ' . $where;
		$total = (int)Db::column('SELECT count(*)' . $from, $bindings);
		$rows = Db::all(
			'SELECT n.*, b.btdh, b.btip' . $from . ' ORDER BY ' . $sort . ' ' . $order
				. ' LIMIT ' . $offset . ',' . $limit,
			$bindings
		);
		foreach ($rows as &$row) {
			$row['display_status'] = mnbt_node_effective_status($row);
			$row['capabilities_text'] = implode(', ', mnbt_node_normalize_json($row['capabilities'] ?? '[]'));
		}
		unset($row);

		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** POST /v1/admin/nodes 新增节点（绑定宝塔，返回下发给节点的通信配置） */
	public function store(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$btId = (int)$request->input('bt_id', 0);
		if ($btId <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '请选择要绑定的宝塔服务器');
		}
		$bt = Db::row('SELECT * FROM `MN_bt` WHERE `id`=? LIMIT 1', [$btId]);
		if (!is_array($bt)) {
			return Response::fail(ErrorCode::NOT_FOUND, '宝塔服务器不存在');
		}

		$nodeName = trim((string)$request->input('node_name', ''));
		if ($nodeName === '') {
			$nodeName = (string)($bt['btdh'] ?? ('node-' . $btId));
		}
		$nodeId = trim((string)$request->input('node_id', ''));
		if ($nodeId !== '' && !preg_match('/^[a-zA-Z0-9_.:-]{1,64}$/', $nodeId)) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '节点ID只能包含字母、数字、点、横线、下划线和冒号，最长64位');
		}
		if ($nodeId !== '' && Db::row('SELECT id FROM `MN_node` WHERE node_id=? LIMIT 1', [$nodeId])) {
			return Response::fail(ErrorCode::CONFLICT, '节点ID已存在，请更换或直接复制原节点配置');
		}

		$registered = mnbt_node_register(Db::instance(), $btId, $nodeName, $nodeId);
		$node = NodeRepository::byNodeId((string)$registered['node_id']);
		$config = mnbt_node_admin_config(
			(array)($GLOBALS['conf'] ?? []),
			$node ?? [],
			NodeRepository::siteUrl($request->input('mnbt_url')),
			(int)$request->input('interval_seconds', 10)
		);
		NodeRepository::log('节点管理', '新增节点 ' . $registered['node_id']);
		return Response::ok([
			'id' => (int)($node['id'] ?? 0),
			'node_id' => $registered['node_id'],
			'config' => $config,
			'config_json' => json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
		], '新增节点成功');
	}

	/** DELETE /v1/admin/nodes/{id} 删除节点及其任务/告警数据 */
	public function destroy(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$id = (int)($params['id'] ?? 0);
		$node = NodeRepository::byId($id);
		if ($node === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '节点不存在');
		}
		$nodeId = (string)$node['node_id'];
		foreach (['MN_node_task', 'MN_node_nonce', 'MN_forbidden_scan', 'MN_forbidden_match'] as $table) {
			Db::execute('DELETE FROM `' . $table . '` WHERE `node_id`=?', [$nodeId]);
		}
		$ok = Db::execute('DELETE FROM `MN_node` WHERE `id`=? LIMIT 1', [$id]);
		if ($ok && Db::instance()->affected() > 0) {
			NodeRepository::log('节点管理', '删除节点 ' . $nodeId);
			return Response::ok(null, '删除成功');
		}
		return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
	}

	/** POST /v1/admin/nodes/{id}/status 启用 / 停用节点 */
	public function status(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		$node = NodeRepository::byId($id);
		if ($node === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '节点不存在');
		}
		$enabled = (string)$request->input('enabled', 'true') === 'true' ? 'true' : 'false';
		$status = $enabled === 'true' ? 'offline' : 'disabled';
		$ok = Db::execute(
			'UPDATE `MN_node` SET `enabled`=?, `status`=?, `updated_at`=? WHERE `id`=?',
			[$enabled, $status, date('Y-m-d H:i:s'), $id]
		);
		if ($ok && Db::instance()->affected() > 0) {
			NodeRepository::log('节点管理', ($enabled === 'true' ? '启用节点 ' : '停用节点 ') . $node['node_id']);
			return Response::ok(null, $enabled === 'true' ? '启用成功' : '停用成功');
		}
		return Response::fail(ErrorCode::BUSINESS_REJECTED, '操作失败');
	}

	/** GET /v1/admin/nodes/{id}/config 节点通信配置（下发/复制用） */
	public function config(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$request = $ctx['request'] ?? Request::current();
		$node = NodeRepository::byId((int)($params['id'] ?? 0));
		if ($node === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '节点不存在');
		}
		$config = mnbt_node_admin_config(
			(array)($GLOBALS['conf'] ?? []),
			$node,
			NodeRepository::siteUrl($request->input('mnbt_url')),
			(int)$request->input('interval_seconds', 10)
		);
		return Response::ok([
			'config' => $config,
			'config_json' => json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
		], '获取成功');
	}

	/** POST /v1/admin/nodes/{id}/ping 下发 Ping 任务 */
	public function ping(array $params, array $ctx): Response
	{
		NodeRepository::boot();
		$node = NodeRepository::byId((int)($params['id'] ?? 0));
		if ($node === null) {
			return Response::fail(ErrorCode::NOT_FOUND, '节点不存在');
		}
		if (($node['enabled'] ?? 'true') !== 'true') {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '节点已停用，不能下发任务');
		}
		$taskId = mnbt_node_create_task(Db::instance(), (string)$node['node_id'], 'ping', [
			'created_by' => 'admin',
			'created_at' => date('Y-m-d H:i:s'),
		]);
		NodeRepository::log('节点管理', '下发Ping任务 ' . $taskId);
		return Response::ok(['task_id' => $taskId], 'Ping任务已下发');
	}
}
