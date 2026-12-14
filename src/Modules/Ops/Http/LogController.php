<?php

namespace MNBT\Modules\Ops\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;

/**
 * 操作日志（R7：原 admin/api/log.php 迁入模块控制器）
 *
 * 响应统一走 MNBT\Http\Response 包络（R13/P2-2）。
 * 鉴权与 CSRF 由路由层统一处理，本控制器只做参数校验与数据访问。
 */
final class LogController
{
	/** GET /v1/admin/logs 列表（分页、排序、字段筛选） */
	public function index(array $params, array $ctx): Response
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
					return Response::fail(ErrorCode::VALIDATION_FAILED, '搜索条件不合法');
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
		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** DELETE /v1/admin/logs/{id} 删除单条 */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		$ok = $id > 0 && Db::execute('DELETE FROM MN_log WHERE id=? limit 1', [$id]);
		return $ok ? Response::ok(null, '删除成功') : Response::fail(ErrorCode::BUSINESS_REJECTED, '删除失败');
	}

	/** DELETE /v1/admin/logs?ids=1,2,3 批量删除 */
	public function destroyBatch(array $params, array $ctx): Response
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
		// 旧形状以删除成功条数作提示、顶层 codr 为失败条数；统一包络下收进 data
		return Response::ok(['deleted' => $deleted, 'codr' => $failed], (string)$deleted);
	}

	/** DELETE /v1/admin/logs/all 清空 */
	public function clear(array $params, array $ctx): Response
	{
		return Db::execute('DELETE FROM MN_log')
			? Response::ok(null, '清空成功')
			: Response::fail(ErrorCode::BUSINESS_REJECTED, '清空失败');
	}
}
