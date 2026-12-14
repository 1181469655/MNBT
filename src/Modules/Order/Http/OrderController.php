<?php

namespace MNBT\Modules\Order\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Security\CurrentUser;

/**
 * 订单管理（R7：原 admin/api/dd.php 迁入模块控制器）
 *
 * 响应统一为 MNBT\Http\Response 包络；鉴权与 CSRF 由路由层统一处理。
 */
final class OrderController
{
	/** GET /v1/admin/orders 订单列表（分页、排序） */
	public function index(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$sorting = strtoupper((string)$request->input('sortOrder', '')) === 'DESC' ? 'DESC' : 'ASC';
		$paixu = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$request->input('sort', 'id'));
		if ($paixu === '') {
			$paixu = 'id';
		}
		$pagesize = (int)$request->input('limit', 20);
		if ($pagesize <= 0) {
			$pagesize = 20;
		}
		$pageu = max(0, ((int)$request->input('page', 1) - 1) * $pagesize);

		$total = (int)Db::column('SELECT count(*) from MN_dd WHERE 1');
		$rows = Db::all(
			'SELECT * FROM MN_dd ORDER BY ' . $paixu . ' ' . $sorting . ' LIMIT ' . $pageu . ',' . $pagesize
		);
		foreach ($rows as &$row) {
			$row['spname'] = $this->productName($row);
		}
		unset($row);

		return Response::ok(['total' => $total, 'rows' => $rows]);
	}

	/** DELETE /v1/admin/orders/{id} 删除单条 */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (string)($params['id'] ?? '');
		if ($id === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '删除失败');
		}
		logjl(CurrentUser::username() ?? '', '删除订单', '删除了ID为' . $id . '的订单', '删除成功', Db::instance());
		if (!Db::execute('DELETE FROM MN_dd WHERE id=? limit 1', [$id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
		}
		return Response::ok(null, '删除成功');
	}

	/** DELETE /v1/admin/orders?idsz[]=1&idsz[]=2 批量删除 */
	public function destroyBatch(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$ids = $request->input('idsz', []);
		if (is_string($ids)) {
			$ids = explode(',', $ids);
		}
		$deleted = 0;
		$failed = 0;
		foreach ((array)$ids as $id) {
			$id = trim((string)$id);
			if ($id === '') {
				$failed++;
				continue;
			}
			logjl(CurrentUser::username() ?? '', '删除订单', 'ID为' . $id . '的订单被删除了', '删除成功', Db::instance());
			if (Db::execute('DELETE FROM MN_dd WHERE id=? limit 1', [$id])) {
				$deleted++;
			} else {
				$failed++;
			}
		}
		return Response::ok(['deleted' => $deleted, 'codr' => $failed]);
	}

	/** 支付商品名：一键部署显示模板名，其余为域名购置 */
	private function productName(array $row): string
	{
		if (($row['lx'] ?? '') !== 'yjbs') {
			return '域名购置';
		}
		$cs = json_decode((string)($row['cs'] ?? ''), true);
		$gmid = is_array($cs) ? (int)($cs['gmid'] ?? 0) : 0;
		$bs = Db::row('SELECT name FROM MN_bs WHERE id=? limit 1', [$gmid]);
		return '一键部署-' . (is_array($bs) ? (string)($bs['name'] ?? '') : '');
	}
}
