<?php

namespace MNBT\Modules\Domain\Http;

use MNBT\Database\Db;
use MNBT\Http\ErrorCode;
use MNBT\Http\Request;
use MNBT\Http\Response;
use MNBT\Modules\Domain\DnsService;
use MNBT\Security\CurrentUser;

/**
 * 后台 DNS 服务商凭证管理（原 domain_shop 插件的 admin/dns_provider.php）
 *
 * api_secret 统一以 mnbt_secret_encrypt 密文存储，列表不回传任何密文/明文。
 */
final class AdminProviderController
{
	/** GET /v1/admin/domain/providers 列表 */
	public function index(array $params, array $ctx): Response
	{
		$rows = [];
		foreach (DnsService::providers(false) as $row) {
			$rows[] = [
				'id' => (int)$row['id'],
				'slug' => (string)$row['slug'],
				'name' => (string)$row['name'],
				'api_id' => (string)$row['api_id'],
				'has_secret' => (string)($row['api_secret'] ?? '') !== '',
				'qk' => (string)$row['qk'],
				'created_at' => (string)($row['created_at'] ?? ''),
			];
		}
		return Response::ok(['count' => count($rows), 'data' => $rows]);
	}

	/** POST /v1/admin/domain/providers 添加 */
	public function store(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$name = trim((string)$request->input('name', ''));
		$apiId = trim((string)$request->input('api_id', ''));
		$apiSecret = trim((string)$request->input('api_secret', ''));
		$qk = (string)$request->input('qk', 'true') === 'false' ? 'false' : 'true';
		if ($name === '' || $apiId === '' || $apiSecret === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '名称、SecretId、SecretKey 不能为空');
		}
		$now = (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s'));
		$ok = Db::execute(
			'INSERT INTO MN_dns_provider (slug,name,api_id,api_secret,extra,qk,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
			['dnspod', $name, $apiId, mnbt_secret_encrypt($apiSecret), '{}', $qk, $now, $now]
		);
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '保存失败');
		}
		mnbt_log($this->adminName(), 'DNS服务商', '添加了 DNS 服务商 ' . $name, '添加成功', Db::instance());
		return Response::ok(null, '保存成功');
	}

	/** PUT /v1/admin/domain/providers/{id} 编辑（secret 留空表示不修改） */
	public function update(array $params, array $ctx): Response
	{
		$request = $ctx['request'] ?? Request::current();
		$id = (int)($params['id'] ?? 0);
		$current = DnsService::provider($id);
		if ($current === null) {
			return Response::fail(ErrorCode::NOT_FOUND, 'DNS 服务商不存在');
		}
		$name = trim((string)$request->input('name', ''));
		$apiId = trim((string)$request->input('api_id', ''));
		$apiSecret = trim((string)$request->input('api_secret', ''));
		$qk = (string)$request->input('qk', 'true') === 'false' ? 'false' : 'true';
		if ($name === '' || $apiId === '') {
			return Response::fail(ErrorCode::VALIDATION_FAILED, '名称、SecretId 不能为空');
		}

		if ($apiSecret === '') {
			$ok = Db::execute(
				'UPDATE MN_dns_provider SET name=?,api_id=?,qk=?,updated_at=? WHERE id=?',
				[$name, $apiId, $qk, (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')), $id]
			);
		} else {
			$ok = Db::execute(
				'UPDATE MN_dns_provider SET name=?,api_id=?,api_secret=?,qk=?,updated_at=? WHERE id=?',
				[$name, $apiId, mnbt_secret_encrypt($apiSecret), $qk, (string)($GLOBALS['date'] ?? date('Y-m-d H:i:s')), $id]
			);
		}
		if (!$ok) {
			return Response::fail(ErrorCode::SERVER_ERROR, '保存失败');
		}
		mnbt_log($this->adminName(), 'DNS服务商', '编辑了 DNS 服务商 ' . $name, '编辑成功', Db::instance());
		return Response::ok(null, '保存成功');
	}

	/** DELETE /v1/admin/domain/providers/{id} 删除（同时清理本地记录镜像） */
	public function destroy(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		$current = DnsService::provider($id);
		if ($current === null) {
			return Response::fail(ErrorCode::NOT_FOUND, 'DNS 服务商不存在');
		}
		$used = Db::row('SELECT id FROM MN_domain_product WHERE provider_id=? LIMIT 1', [$id]);
		if ($used) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '该服务商仍被域名商品使用，请先调整商品通道');
		}
		Db::execute('DELETE FROM MN_dns_record WHERE provider_id=?', [$id]);
		if (!Db::execute('DELETE FROM MN_dns_provider WHERE id=? LIMIT 1', [$id])) {
			return Response::fail(ErrorCode::SERVER_ERROR, '删除失败');
		}
		mnbt_log($this->adminName(), 'DNS服务商', '删除了 DNS 服务商 ' . $current['name'], '删除成功', Db::instance());
		return Response::ok(null, '删除成功');
	}

	/** POST /v1/admin/domain/providers/{id}/test 测试连接（拉取账号域名数） */
	public function test(array $params, array $ctx): Response
	{
		$id = (int)($params['id'] ?? 0);
		$provider = DnsService::provider($id);
		if ($provider === null) {
			return Response::fail(ErrorCode::NOT_FOUND, 'DNS 服务商不存在');
		}
		$adapter = DnsService::adapter($provider);
		if ($adapter === null) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '不支持的服务商类型');
		}
		$domains = $adapter->listDomains();
		if (!$domains) {
			return Response::fail(ErrorCode::BUSINESS_REJECTED, '测试失败：' . ($adapter->lastError() ?: '未获取到域名'));
		}
		return Response::ok(['count' => count($domains)], '测试成功，共 ' . count($domains) . ' 个域名');
	}

	private function adminName(): string
	{
		return CurrentUser::username() ?? '';
	}
}
