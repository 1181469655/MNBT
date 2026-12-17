<?php

namespace MNBT\Modules\Domain\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Response;
use MNBT\Modules\Domain\DnsService;
use MNBT\Security\CurrentUser;

/**
 * 后台 DNS 记录总览（原 domain_shop 插件的 admin/dns_records.php）
 *
 * 只读列表 + 单个删除；记录本身归用户所有，管理员操作仅用于清理异常数据。
 */
final class AdminDnsRecordController
{
	/** GET /v1/admin/domain/dns-records 记录列表 */
	public function index(array $params, array $ctx): Response
	{
		$rows = DnsService::recordsAll(500);
		return Response::ok(['count' => count($rows), 'data' => $rows]);
	}

	/** DELETE /v1/admin/domain/dns-records/{id} 删除记录（本地 + 远程） */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		if ($id <= 0) {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '参数错误');
		}
		$r = DnsService::deleteRecord($id);
		if (!$r['ok']) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, $r['msg']);
		}
		mnbt_log(CurrentUser::username() ?? '', 'DNS记录', '管理员删除了记录 ID' . $id, '删除成功', Db::instance());
		return Response::ok(null, $r['msg']);
	}
}
