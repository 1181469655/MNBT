<?php

namespace MNBT\Modules\Ops\Http;

use MNBT\Database\Db;
use MNBT\Http\Request;

/**
 * 操作日志（R7：原 admin/api/log.php 迁入模块控制器）
 *
 * 阶段 1 保留旧响应形状（视图仍按 code/msg 解析），统一包络在阶段 2 切换。
 * 鉴权与 CSRF 由路由层统一处理，本控制器只做参数校验与数据访问。
 */
final class LogController
{
	/** GET /v1/admin/logs 列表（分页、排序、字段筛选） */
	public function index(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$page = max(1, (int)$request->input('page', 1));
		$limit = (int)$request->input('limit', 20);
		if ($limit <= 0 || $limit > 200) {
			$limit = 20;
		}
		$offset = ($page - 1) * $limit;
		$sort = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$request->input('sort', 'id'));
		if ($sort === '') {
			$sort = 'id';
		}
		$order = strtoupper((string)$request->input('sortOrder', '')) === 'DESC' ? 'DESC' : 'ASC';

		$whereSql = '';
		$bindings = [];
		$where = json_decode((string)$request->input('where', ''), true);
		if (is_array($where)) {
			$name = (string)($where['name'] ?? '');
			$type = (string)($where['type'] ?? '');
			$value = $where['value'] ?? '';
			if ($name !== '' && $type !== '' && $value !== '' && $value !== false) {
				if (!in_array($type, ['1', '2'], true) || !in_array($name, ['czuser', 'lx', 'lr', 'qk'], true)) {
					return $this->legacyError('搜索条件不合法');
				}
				$whereSql = ' AND ' . $name . ($type === '1' ? '=?' : ' LIKE ?');
				$bindings[] = $type === '1' ? $value : '%' . $value . '%';
			}
		}

		$total = (int)Db::column('SELECT count(*) from MN_log WHERE 1' . $whereSql, $bindings);
		$rows = Db::all(
			'SELECT * FROM MN_log WHERE 1' . $whereSql
				. ' ORDER BY ' . $sort . ' ' . $order . ' LIMIT ' . $offset . ',' . $limit,
			$bindings
		);
		$this->json(['total' => $total, 'rows' => $rows]);
		return true;
	}

	/** DELETE /v1/admin/logs/{id} 删除单条 */
	public function destroy(array $params, array $ctx): bool
	{
		$id = (int)($params['id'] ?? 0);
		$ok = $id > 0 && Db::execute('DELETE FROM MN_log WHERE id=? limit 1', [$id]);
		\json_exit($ok ? '删除成功' : '删除失败');
		return true;
	}

	/** DELETE /v1/admin/logs?ids=1,2,3 批量删除 */
	public function destroyBatch(array $params, array $ctx): bool
	{
		$request = $ctx['request'] ?? Request::current();
		$ids = array_filter(array_map('intval', explode(',', (string)$request->input('ids', ''))), static fn ($id) => $id > 0);
		$deleted = 0;
		$failed = 0;
		foreach ($ids as $id) {
			if (Db::execute('DELETE FROM MN_log WHERE id=? limit 1', [$id])) {
				$deleted++;
			} else {
				$failed++;
			}
		}
		\json_exit($deleted, ['codr' => $failed]);
		return true;
	}

	/** DELETE /v1/admin/logs/all 清空 */
	public function clear(array $params, array $ctx): bool
	{
		\json_exit(Db::execute('DELETE FROM MN_log') ? '清空成功' : '清空失败');
		return true;
	}

	private function legacyError(string $message): bool
	{
		$this->json(['code' => 4, 'msg' => $message]);
		return true;
	}

	private function json(array $payload): void
	{
		if (!headers_sent()) {
			header('Content-Type: application/json; charset=UTF-8');
		}
		echo json_encode($payload, JSON_UNESCAPED_UNICODE);
	}
}
